using System.Globalization;
using System.IO.Compression;
using System.Xml;
using SkyTV.Data;
using SkyTV.Models;

namespace SkyTV.Services;

public sealed class EpgService
{
    private readonly HttpClient _http;
    private readonly DatabaseService _db;
    private readonly FileLogger _logger;
    private readonly object _indexLock = new();
    private Dictionary<string, List<EpgProgram>> _ramSchedule = new(StringComparer.OrdinalIgnoreCase);

    public EpgService(HttpClient http, DatabaseService db, FileLogger logger)
    {
        _http = http;
        _db = db;
        _logger = logger;
    }

    public async Task ImportXmltvAsync(string epgUrlOrPath, IProgress<string>? progress, CancellationToken ct)
    {
        if (string.IsNullOrWhiteSpace(epgUrlOrPath)) return;

        var activeTvgIds = await _db.GetActiveTvgIdsAsync();
        if (activeTvgIds.Count == 0)
        {
            progress?.Report("No tvg-id mappings found in active channels.");
            return;
        }

        progress?.Report("Downloading & streaming XMLTV guide...");
        Stream baseStream;
        if (File.Exists(epgUrlOrPath))
        {
            baseStream = File.OpenRead(epgUrlOrPath);
        }
        else
        {
            var resp = await _http.GetAsync(epgUrlOrPath, HttpCompletionOption.ResponseHeadersRead, ct);
            resp.EnsureSuccessStatusCode();
            baseStream = await resp.Content.ReadAsStreamAsync(ct);
        }

        await using var _ = baseStream;
        await using var buffered = new BufferedStream(baseStream, 65536);

        var header = new byte[2];
        var read = await buffered.ReadAsync(header.AsMemory(0, 2), ct);
        Stream xmlStream;
        if (read == 2 && header[0] == 0x1F && header[1] == 0x8B)
        {
            var prepend = new ConcatenatedStream(new MemoryStream(header, 0, 2), buffered);
            xmlStream = new GZipStream(prepend, CompressionMode.Decompress);
        }
        else
        {
            xmlStream = new ConcatenatedStream(new MemoryStream(header, 0, read), buffered);
        }

        await using var __ = xmlStream;
        var settings = new XmlReaderSettings
        {
            Async = true,
            IgnoreWhitespace = true,
            IgnoreComments = true,
            DtdProcessing = DtdProcessing.Ignore
        };

        using var reader = XmlReader.Create(xmlStream, settings);
        var minCutoffUnix = DateTimeOffset.UtcNow.AddHours(-2).ToUnixTimeSeconds();
        var maxCutoffUnix = DateTimeOffset.UtcNow.AddHours(36).ToUnixTimeSeconds();
        var matchedPrograms = new List<EpgProgram>(32000);

        while (await reader.ReadAsync())
        {
            ct.ThrowIfCancellationRequested();
            if (reader.NodeType == XmlNodeType.Element && reader.Name == "programme")
            {
                var channelId = reader.GetAttribute("channel");
                if (string.IsNullOrWhiteSpace(channelId) || !activeTvgIds.Contains(channelId))
                {
                    await reader.SkipAsync();
                    continue;
                }

                var startRaw = reader.GetAttribute("start");
                var stopRaw = reader.GetAttribute("stop");
                if (!TryParseXmltvTimestamp(startRaw, out var startDto) ||
                    !TryParseXmltvTimestamp(stopRaw, out var stopDto))
                {
                    await reader.SkipAsync();
                    continue;
                }

                var startUnix = startDto.ToUnixTimeSeconds();
                var stopUnix = stopDto.ToUnixTimeSeconds();
                if (stopUnix < minCutoffUnix || startUnix > maxCutoffUnix)
                {
                    await reader.SkipAsync();
                    continue;
                }

                string title = string.Empty;
                string desc = string.Empty;

                using var subtree = reader.ReadSubtree();
                while (await subtree.ReadAsync())
                {
                    if (subtree.NodeType == XmlNodeType.Element)
                    {
                        if (subtree.Name == "title" && string.IsNullOrEmpty(title))
                            title = await subtree.ReadElementContentAsStringAsync();
                        else if (subtree.Name == "desc" && string.IsNullOrEmpty(desc))
                            desc = await subtree.ReadElementContentAsStringAsync();
                    }
                }

                if (!string.IsNullOrWhiteSpace(title))
                {
                    matchedPrograms.Add(new EpgProgram
                    {
                        ChannelTvgId = channelId,
                        Title = title.Trim(),
                        Description = desc.Trim(),
                        StartUtcUnix = startUnix,
                        StopUtcUnix = stopUnix
                    });
                }

                if (matchedPrograms.Count % 5000 == 0 && matchedPrograms.Count > 0)
                    progress?.Report($"Indexed {matchedPrograms.Count:N0} EPG programs...");
            }
        }

        progress?.Report($"Committing {matchedPrograms.Count:N0} EPG entries...");
        await _db.ReplaceEpgProgramsAsync(matchedPrograms);
        await RebuildRamIndexAsync();
        _logger.Info($"EPG import complete: {matchedPrograms.Count} filtered programs.");
    }

    public async Task RebuildRamIndexAsync()
    {
        var nowUnix = DateTimeOffset.UtcNow.ToUnixTimeSeconds();
        var programs = await _db.GetUpcomingEpgWindowAsync(nowUnix - 3600, nowUnix + 21600);

        var nextMap = new Dictionary<string, List<EpgProgram>>(StringComparer.OrdinalIgnoreCase);
        foreach (var p in programs)
        {
            if (!nextMap.TryGetValue(p.ChannelTvgId, out var list))
            {
                list = new List<EpgProgram>(4);
                nextMap[p.ChannelTvgId] = list;
            }
            list.Add(p);
        }

        lock (_indexLock)
        {
            _ramSchedule = nextMap;
        }
    }

    public (EpgProgram? Current, double ProgressPercent) GetCurrentProgram(string? tvgId)
    {
        if (string.IsNullOrWhiteSpace(tvgId)) return (null, 0);

        List<EpgProgram>? programs;
        lock (_indexLock)
        {
            if (!_ramSchedule.TryGetValue(tvgId, out programs))
                return (null, 0);
        }

        var nowUnix = DateTimeOffset.UtcNow.ToUnixTimeSeconds();
        foreach (var p in programs)
        {
            if (nowUnix >= p.StartUtcUnix && nowUnix <= p.StopUtcUnix)
            {
                var span = Math.Max(1, p.StopUtcUnix - p.StartUtcUnix);
                var elapsed = Math.Clamp(nowUnix - p.StartUtcUnix, 0, span);
                return (p, (elapsed / (double)span) * 100.0);
            }
        }

        return (null, 0);
    }

    private static bool TryParseXmltvTimestamp(string? raw, out DateTimeOffset result)
    {
        result = default;
        if (string.IsNullOrWhiteSpace(raw)) return false;

        var trimmed = raw.Trim();
        if (DateTimeOffset.TryParseExact(
            trimmed,
            new[] { "yyyyMMddHHmmss zzz", "yyyyMMddHHmmss zz", "yyyyMMddHHmmss" },
            CultureInfo.InvariantCulture,
            DateTimeStyles.AssumeUniversal,
            out result))
        {
            return true;
        }

        return false;
    }

    private sealed class ConcatenatedStream : Stream
    {
        private readonly Stream _first;
        private readonly Stream _second;
        private bool _firstExhausted;

        public ConcatenatedStream(Stream first, Stream second)
        {
            _first = first;
            _second = second;
        }

        public override bool CanRead => true;
        public override bool CanSeek => false;
        public override bool CanWrite => false;
        public override long Length => throw new NotSupportedException();
        public override long Position { get => throw new NotSupportedException(); set => throw new NotSupportedException(); }
        public override void Flush() { }

        public override int Read(byte[] buffer, int offset, int count)
        {
            if (!_firstExhausted)
            {
                var n = _first.Read(buffer, offset, count);
                if (n > 0) return n;
                _firstExhausted = true;
            }
            return _second.Read(buffer, offset, count);
        }

        public override async ValueTask<int> ReadAsync(Memory<byte> buffer, CancellationToken cancellationToken = default)
        {
            if (!_firstExhausted)
            {
                var n = await _first.ReadAsync(buffer, cancellationToken);
                if (n > 0) return n;
                _firstExhausted = true;
            }
            return await _second.ReadAsync(buffer, cancellationToken);
        }

        public override long Seek(long offset, SeekOrigin origin) => throw new NotSupportedException();
        public override void SetLength(long value) => throw new NotSupportedException();
        public override void Write(byte[] buffer, int offset, int count) => throw new NotSupportedException();

        protected override void Dispose(bool disposing)
        {
            if (disposing)
            {
                _first.Dispose();
                _second.Dispose();
            }
            base.Dispose(disposing);
        }
    }
}

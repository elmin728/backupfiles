using SkyTV.Data;
using SkyTV.Models;

namespace SkyTV.Services;

public sealed class M3uParserService
{
    private readonly HttpClient _http;
    private readonly DatabaseService _db;
    private readonly FileLogger _logger;

    public M3uParserService(HttpClient http, DatabaseService db, FileLogger logger)
    {
        _http = http;
        _db = db;
        _logger = logger;
    }

    public async Task<string?> ImportM3uAsync(
        long playlistId,
        string sourceUrlOrPath,
        IProgress<string>? statusProgress,
        CancellationToken ct)
    {
        statusProgress?.Report("Connecting to M3U source...");
        Stream rawStream;

        if (File.Exists(sourceUrlOrPath))
        {
            rawStream = File.OpenRead(sourceUrlOrPath);
        }
        else
        {
            var resp = await _http.GetAsync(sourceUrlOrPath, HttpCompletionOption.ResponseHeadersRead, ct);
            resp.EnsureSuccessStatusCode();
            rawStream = await resp.Content.ReadAsStreamAsync(ct);
        }

        await using var _ = rawStream;
        using var reader = new StreamReader(rawStream);

        var channels = new List<Channel>(20000);
        var categoryCounts = new Dictionary<string, int>(StringComparer.OrdinalIgnoreCase);
        string? detectedEpgUrl = null;

        string? pendingName = null;
        string pendingTvgId = string.Empty;
        string pendingLogo = string.Empty;
        string pendingGroup = "General";

        string? line;
        int lineCounter = 0;

        while ((line = await reader.ReadLineAsync(ct)) != null)
        {
            lineCounter++;
            if (lineCounter % 4000 == 0)
            {
                ct.ThrowIfCancellationRequested();
                statusProgress?.Report($"Parsed {channels.Count:N0} channels...");
            }

            var span = line.AsSpan().Trim();
            if (span.IsEmpty) continue;

            if (span.StartsWith("#EXTM3U", StringComparison.OrdinalIgnoreCase))
            {
                var epgAttr = ExtractAttribute(span, "url-tvg");
                if (epgAttr.IsEmpty) epgAttr = ExtractAttribute(span, "x-tvg-url");
                if (!epgAttr.IsEmpty) detectedEpgUrl = epgAttr.ToString();
                continue;
            }

            if (span.StartsWith("#EXTINF:", StringComparison.OrdinalIgnoreCase))
            {
                pendingTvgId = ExtractAttribute(span, "tvg-id").ToString();
                pendingLogo = ExtractAttribute(span, "tvg-logo").ToString();
                var grp = ExtractAttribute(span, "group-title");
                pendingGroup = grp.IsEmpty ? "General" : grp.ToString();

                var commaIdx = span.LastIndexOf(',');
                pendingName = commaIdx >= 0 && commaIdx + 1 < span.Length
                    ? span[(commaIdx + 1)..].Trim().ToString()
                    : "Unnamed Channel";
                continue;
            }

            if (span[0] == '#') continue;

            if (pendingName != null)
            {
                var streamUrl = span.ToString();
                var isAdult = DatabaseService.IsAdultLabel(pendingGroup) || DatabaseService.IsAdultLabel(pendingName);

                channels.Add(new Channel
                {
                    PlaylistId = playlistId,
                    CategoryExternalId = pendingGroup,
                    CategoryName = pendingGroup,
                    StreamKey = DatabaseService.BuildDeterministicStreamKey(pendingTvgId, streamUrl),
                    Name = pendingName,
                    StreamUrl = streamUrl,
                    LogoUrl = pendingLogo,
                    TvgId = pendingTvgId,
                    IsAdult = isAdult
                });

                categoryCounts[pendingGroup] = categoryCounts.GetValueOrDefault(pendingGroup) + 1;

                pendingName = null;
                pendingTvgId = string.Empty;
                pendingLogo = string.Empty;
                pendingGroup = "General";
            }
        }

        statusProgress?.Report($"Saving {channels.Count:N0} channels to SQLite...");

        var categories = new List<Category>(categoryCounts.Count + 1)
        {
            new()
            {
                PlaylistId = playlistId,
                ContentType = MediaContentType.Live,
                ExternalId = "__ALL__",
                Name = "All Channels",
                ItemCount = channels.Count
            }
        };

        foreach (var kv in categoryCounts)
        {
            categories.Add(new Category
            {
                PlaylistId = playlistId,
                ContentType = MediaContentType.Live,
                ExternalId = kv.Key,
                Name = kv.Key,
                IsAdult = DatabaseService.IsAdultLabel(kv.Key),
                ItemCount = kv.Value
            });
        }

        await _db.ReplacePlaylistCatalogAsync(playlistId, categories, channels);
        _logger.Info($"M3U import finished: {channels.Count} channels.");
        return detectedEpgUrl;
    }

    private static ReadOnlySpan<char> ExtractAttribute(ReadOnlySpan<char> line, string attrName)
    {
        var idx = line.IndexOf(attrName.AsSpan(), StringComparison.OrdinalIgnoreCase);
        if (idx < 0) return ReadOnlySpan<char>.Empty;

        var afterName = line[(idx + attrName.Length)..];
        var eqIdx = afterName.IndexOf('=');
        if (eqIdx < 0) return ReadOnlySpan<char>.Empty;

        var valPart = afterName[(eqIdx + 1)..].TrimStart();
        if (valPart.IsEmpty) return ReadOnlySpan<char>.Empty;

        if (valPart[0] == '"')
        {
            var rest = valPart[1..];
            var endQuote = rest.IndexOf('"');
            return endQuote >= 0 ? rest[..endQuote] : rest;
        }

        var spaceIdx = valPart.IndexOf(' ');
        return spaceIdx >= 0 ? valPart[..spaceIdx] : valPart;
    }
}

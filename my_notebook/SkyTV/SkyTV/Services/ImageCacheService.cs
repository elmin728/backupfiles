using System.Collections.Concurrent;
using System.Security.Cryptography;
using System.Text;
using Avalonia.Media.Imaging;

namespace SkyTV.Services;

public sealed class ImageCacheService
{
    private readonly HttpClient _http;
    private readonly string _cacheDir;
    private readonly SemaphoreSlim _downloadSlots = new(6, 6);
    private readonly ConcurrentDictionary<string, Task<Bitmap?>> _inflight = new(StringComparer.Ordinal);

    public ImageCacheService(HttpClient http)
    {
        _http = http;
        _cacheDir = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "SkyTV",
            "imgcache");
        Directory.CreateDirectory(_cacheDir);
    }

    public Task<Bitmap?> GetBitmapAsync(string? url, int decodeWidth = 96)
    {
        if (string.IsNullOrWhiteSpace(url) || !Uri.TryCreate(url, UriKind.Absolute, out _))
            return Task.FromResult<Bitmap?>(null);

        var cacheKey = $"{decodeWidth}:{url}";
        return _inflight.GetOrAdd(cacheKey, _ => LoadInternalAsync(url, decodeWidth));
    }

    private async Task<Bitmap?> LoadInternalAsync(string url, int decodeWidth)
    {
        try
        {
            var hash = Convert.ToHexString(SHA256.HashData(Encoding.UTF8.GetBytes(url)));
            var filePath = Path.Combine(_cacheDir, $"{hash}.img");

            if (!File.Exists(filePath))
            {
                await _downloadSlots.WaitAsync().ConfigureAwait(false);
                try
                {
                    if (!File.Exists(filePath))
                    {
                        using var cts = new CancellationTokenSource(TimeSpan.FromSeconds(10));
                        var bytes = await _http.GetByteArrayAsync(url, cts.Token).ConfigureAwait(false);
                        if (bytes.Length > 0)
                            await File.WriteAllBytesAsync(filePath, bytes, cts.Token).ConfigureAwait(false);
                    }
                }
                finally
                {
                    _downloadSlots.Release();
                }
            }

            if (!File.Exists(filePath))
                return null;

            await using var fs = File.OpenRead(filePath);
            return Bitmap.DecodeToWidth(fs, decodeWidth, BitmapInterpolationMode.MediumQuality);
        }
        catch
        {
            return null;
        }
    }
}

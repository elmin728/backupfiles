using LibVLCSharp.Shared;
using SkyTV.Models;

namespace SkyTV.Services;

public sealed class PlayerEngineService : IDisposable
{
    private readonly FileLogger _logger;
    private readonly LibVLC _libVlc;
    private Media? _currentMedia;

    public MediaPlayer MediaPlayer { get; }
    public bool IsRecording { get; private set; }
    public string? ActiveRecordingPath { get; private set; }

    public event Action<bool>? PlayingStateChanged;
    public event Action<string>? BufferingChanged;
    public event Action? TracksUpdated;
    public event Action<string>? PlaybackError;

    public PlayerEngineService(FileLogger logger)
    {
        _logger = logger;
        Core.Initialize();
        _libVlc = new LibVLC("--no-video-title-show", "--network-caching=1500");
        MediaPlayer = new MediaPlayer(_libVlc);

        MediaPlayer.Playing += (_, _) =>
        {
            PlayingStateChanged?.Invoke(true);
            TracksUpdated?.Invoke();
        };
        MediaPlayer.Paused += (_, _) => PlayingStateChanged?.Invoke(false);
        MediaPlayer.Stopped += (_, _) => PlayingStateChanged?.Invoke(false);
        MediaPlayer.Buffering += (_, e) =>
            BufferingChanged?.Invoke(e.Cache >= 99.5f ? string.Empty : $"Buffering {e.Cache:0}%");
        MediaPlayer.EncounteredError += (_, _) =>
            PlaybackError?.Invoke("Stream connection failed or format unsupported.");
    }

    public Task PlayAsync(
        string streamUrl,
        string title,
        int networkCachingMs,
        string userAgent,
        string? recordDirectory = null)
    {
        return Task.Run(() =>
        {
            try
            {
                MediaPlayer.Stop();
                _currentMedia?.Dispose();

                var media = new Media(_libVlc, new Uri(streamUrl));
                media.AddOption($":network-caching={Math.Clamp(networkCachingMs, 200, 15000)}");
                if (!string.IsNullOrWhiteSpace(userAgent))
                    media.AddOption($":http-user-agent={userAgent}");

                if (!string.IsNullOrWhiteSpace(recordDirectory))
                {
                    Directory.CreateDirectory(recordDirectory);
                    var safeName = SanitizeFileName(title);
                    var filePath = Path.Combine(recordDirectory, $"{safeName}_{DateTime.Now:yyyyMMdd_HHmmss}.ts");
                    var escapedPath = filePath.Replace("\\", "\\\\").Replace("\"", "\\\"");
                    media.AddOption($":sout=#duplicate{{dst=display,dst=std{{access=file,mux=ts,dst=\"{escapedPath}\"}}}}");
                    media.AddOption(":sout-keep");
                    IsRecording = true;
                    ActiveRecordingPath = filePath;
                }
                else
                {
                    IsRecording = false;
                    ActiveRecordingPath = null;
                }

                _currentMedia = media;
                MediaPlayer.Play(media);
            }
            catch (Exception ex)
            {
                _logger.Error($"PlayAsync error for {streamUrl}", ex);
                PlaybackError?.Invoke(ex.Message);
            }
        });
    }

    public Task StopAsync()
    {
        return Task.Run(() =>
        {
            IsRecording = false;
            ActiveRecordingPath = null;
            MediaPlayer.Stop();
        });
    }

    public void TogglePause()
    {
        if (MediaPlayer.IsPlaying)
            MediaPlayer.Pause();
        else
            MediaPlayer.Play();
    }

    public void SetVolume(int volume) => MediaPlayer.Volume = Math.Clamp(volume, 0, 100);
    public void SetMute(bool mute) => MediaPlayer.Mute = mute;

    public void ApplyAspectMode(string mode)
    {
        switch (mode)
        {
            case "16:9":
                MediaPlayer.Scale = 0;
                MediaPlayer.AspectRatio = "16:9";
                break;
            case "4:3":
                MediaPlayer.Scale = 0;
                MediaPlayer.AspectRatio = "4:3";
                break;
            case "21:9":
                MediaPlayer.Scale = 0;
                MediaPlayer.AspectRatio = "21:9";
                break;
            case "Fill":
                MediaPlayer.AspectRatio = null;
                MediaPlayer.Scale = 0;
                MediaPlayer.CropGeometry = "16:9";
                return;
            default:
                MediaPlayer.CropGeometry = null;
                MediaPlayer.AspectRatio = null;
                MediaPlayer.Scale = 0;
                break;
        }
        MediaPlayer.CropGeometry = null;
    }

    public List<TrackOption> GetAudioTracks()
    {
        var tracks = MediaPlayer.AudioTrackDescription;
        if (tracks == null) return new List<TrackOption>();
        return tracks.Select(t => new TrackOption(t.Id, t.Name ?? $"Track {t.Id}")).ToList();
    }

    public void SetAudioTrack(int id) => MediaPlayer.SetAudioTrack(id);

    public List<TrackOption> GetSubtitleTracks()
    {
        var tracks = MediaPlayer.SpuDescription;
        if (tracks == null) return new List<TrackOption>();
        return tracks.Select(t => new TrackOption(t.Id, t.Name ?? $"Sub {t.Id}")).ToList();
    }

    public void SetSubtitleTrack(int id) => MediaPlayer.SetSpu(id);

    public static string SanitizeFileName(string raw)
    {
        var invalid = Path.GetInvalidFileNameChars();
        var cleaned = new string(raw.Select(c => invalid.Contains(c) ? '_' : c).ToArray()).Trim();
        return string.IsNullOrWhiteSpace(cleaned) ? "SkyTV_Recording" : cleaned;
    }

    public void Dispose()
    {
        try
        {
            MediaPlayer.Stop();
            _currentMedia?.Dispose();
            MediaPlayer.Dispose();
            _libVlc.Dispose();
        }
        catch { }
    }
}

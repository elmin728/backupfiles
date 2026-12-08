namespace SkyTV.Models;

public enum PlaylistSourceType
{
    M3u = 0,
    Xtream = 1
}

public enum MediaContentType
{
    Live = 0,
    Vod = 1,
    Series = 2
}

public sealed class Playlist
{
    public long Id { get; set; }
    public string Name { get; set; } = string.Empty;
    public PlaylistSourceType SourceType { get; set; }
    public string Url { get; set; } = string.Empty;
    public string Host { get; set; } = string.Empty;
    public string Username { get; set; } = string.Empty;
    public string Password { get; set; } = string.Empty;
    public string EpgUrl { get; set; } = string.Empty;
    public bool IsActive { get; set; } = true;
    public DateTime UpdatedAtUtc { get; set; } = DateTime.UtcNow;
}

public sealed class Category
{
    public long Id { get; set; }
    public long PlaylistId { get; set; }
    public MediaContentType ContentType { get; set; }
    public string ExternalId { get; set; } = string.Empty;
    public string Name { get; set; } = "Uncategorized";
    public bool IsAdult { get; set; }
    public int ItemCount { get; set; }
}

public sealed class Channel
{
    public long Id { get; set; }
    public long PlaylistId { get; set; }
    public string CategoryExternalId { get; set; } = string.Empty;
    public string CategoryName { get; set; } = "General";
    public string StreamKey { get; set; } = string.Empty;
    public int ExternalStreamId { get; set; }
    public string Name { get; set; } = string.Empty;
    public string StreamUrl { get; set; } = string.Empty;
    public string LogoUrl { get; set; } = string.Empty;
    public string TvgId { get; set; } = string.Empty;
    public bool IsAdult { get; set; }
    public bool IsFavorite { get; set; }

    // Runtime EPG properties updated in-memory without N+1 SQL queries
    public string NowPlayingTitle { get; set; } = string.Empty;
    public double NowPlayingProgress { get; set; }
}

public sealed class VodItem
{
    public long Id { get; set; }
    public long PlaylistId { get; set; }
    public string CategoryExternalId { get; set; } = string.Empty;
    public string CategoryName { get; set; } = "Movies";
    public string StreamKey { get; set; } = string.Empty;
    public int ExternalStreamId { get; set; }
    public string Name { get; set; } = string.Empty;
    public string StreamUrl { get; set; } = string.Empty;
    public string ContainerExtension { get; set; } = "mp4";
    public string PosterUrl { get; set; } = string.Empty;
    public string Plot { get; set; } = string.Empty;
    public string Rating { get; set; } = string.Empty;
    public string ReleaseYear { get; set; } = string.Empty;
    public bool IsAdult { get; set; }
}

public sealed class SeriesItem
{
    public long Id { get; set; }
    public long PlaylistId { get; set; }
    public string CategoryExternalId { get; set; } = string.Empty;
    public string CategoryName { get; set; } = "Series";
    public int ExternalSeriesId { get; set; }
    public string Name { get; set; } = string.Empty;
    public string CoverUrl { get; set; } = string.Empty;
    public string Plot { get; set; } = string.Empty;
    public string Rating { get; set; } = string.Empty;
    public bool IsAdult { get; set; }
}

public sealed class Episode
{
    public long Id { get; set; }
    public long PlaylistId { get; set; }
    public int ExternalSeriesId { get; set; }
    public string ExternalEpisodeId { get; set; } = string.Empty;
    public string StreamKey { get; set; } = string.Empty;
    public int SeasonNumber { get; set; }
    public int EpisodeNumber { get; set; }
    public string Title { get; set; } = string.Empty;
    public string StreamUrl { get; set; } = string.Empty;
    public string ContainerExtension { get; set; } = "mp4";
    public string Plot { get; set; } = string.Empty;
    public string Duration { get; set; } = string.Empty;
}

public sealed class FavoriteEntry
{
    public long Id { get; set; }
    public string StreamKey { get; set; } = string.Empty;
    public MediaContentType ContentType { get; set; }
    public string Title { get; set; } = string.Empty;
    public string StreamUrl { get; set; } = string.Empty;
    public string LogoUrl { get; set; } = string.Empty;
    public string TvgId { get; set; } = string.Empty;
    public DateTime AddedAtUtc { get; set; } = DateTime.UtcNow;
}

public sealed class WatchHistoryEntry
{
    public long Id { get; set; }
    public string StreamKey { get; set; } = string.Empty;
    public MediaContentType ContentType { get; set; }
    public string Title { get; set; } = string.Empty;
    public string StreamUrl { get; set; } = string.Empty;
    public string LogoUrl { get; set; } = string.Empty;
    public string TvgId { get; set; } = string.Empty;
    public long LastPositionMs { get; set; }
    public DateTime WatchedAtUtc { get; set; } = DateTime.UtcNow;
}

public sealed class EpgProgram
{
    public long Id { get; set; }
    public string ChannelTvgId { get; set; } = string.Empty;
    public string Title { get; set; } = string.Empty;
    public string Description { get; set; } = string.Empty;
    public long StartUtcUnix { get; set; }
    public long StopUtcUnix { get; set; }

    public DateTimeOffset StartLocal => DateTimeOffset.FromUnixTimeSeconds(StartUtcUnix).ToLocalTime();
    public DateTimeOffset StopLocal => DateTimeOffset.FromUnixTimeSeconds(StopUtcUnix).ToLocalTime();
}

public sealed class AppSettings
{
    public int Id { get; set; } = 1;
    public string ParentalPin { get; set; } = "0000";
    public bool ParentalEnabled { get; set; } = true;
    public int NetworkCachingMs { get; set; } = 1500;
    public string UserAgent { get; set; } = "SkyTV/1.0 (LibVLC)";
    public string RecordingDirectory { get; set; } = string.Empty;
    public string LastPlayedStreamKey { get; set; } = string.Empty;
    public int Volume { get; set; } = 85;
}

public sealed record TrackOption(int Id, string Name);

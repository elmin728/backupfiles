using System.Security.Cryptography;
using System.Text;
using Dapper;
using Microsoft.Data.Sqlite;
using SkyTV.Models;

namespace SkyTV.Data;

public sealed class DatabaseService
{
    private readonly string _connectionString;

    public DatabaseService()
    {
        DefaultTypeMap.MatchNamesWithUnderscores = true;
        var appDir = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "SkyTV");
        Directory.CreateDirectory(appDir);

        var dbPath = Path.Combine(appDir, "skytv.db");
        _connectionString = new SqliteConnectionStringBuilder
        {
            DataSource = dbPath,
            Mode = SqliteOpenMode.ReadWriteCreate,
            Cache = SqliteCacheMode.Shared
        }.ToString();
    }

    public SqliteConnection CreateConnection()
    {
        var conn = new SqliteConnection(_connectionString);
        conn.Open();
        using var pragma = conn.CreateCommand();
        pragma.CommandText = "PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL; PRAGMA temp_store=MEMORY;";
        pragma.ExecuteNonQuery();
        return conn;
    }

    public async Task InitializeAsync()
    {
        await using var conn = CreateConnection();
        const string sql = """
            CREATE TABLE IF NOT EXISTS Playlists (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                Name TEXT NOT NULL,
                SourceType INTEGER NOT NULL,
                Url TEXT NOT NULL DEFAULT '',
                Host TEXT NOT NULL DEFAULT '',
                Username TEXT NOT NULL DEFAULT '',
                Password TEXT NOT NULL DEFAULT '',
                EpgUrl TEXT NOT NULL DEFAULT '',
                IsActive INTEGER NOT NULL DEFAULT 1,
                UpdatedAtUtc TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS Categories (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                PlaylistId INTEGER NOT NULL,
                ContentType INTEGER NOT NULL,
                ExternalId TEXT NOT NULL,
                Name TEXT NOT NULL,
                IsAdult INTEGER NOT NULL DEFAULT 0,
                ItemCount INTEGER NOT NULL DEFAULT 0
            );
            CREATE INDEX IF NOT EXISTS IX_Categories_Playlist ON Categories(PlaylistId, ContentType);

            CREATE TABLE IF NOT EXISTS Channels (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                PlaylistId INTEGER NOT NULL,
                CategoryExternalId TEXT NOT NULL DEFAULT '',
                CategoryName TEXT NOT NULL DEFAULT 'General',
                StreamKey TEXT NOT NULL,
                ExternalStreamId INTEGER NOT NULL DEFAULT 0,
                Name TEXT NOT NULL,
                StreamUrl TEXT NOT NULL,
                LogoUrl TEXT NOT NULL DEFAULT '',
                TvgId TEXT NOT NULL DEFAULT '',
                IsAdult INTEGER NOT NULL DEFAULT 0
            );
            CREATE INDEX IF NOT EXISTS IX_Channels_Playlist ON Channels(PlaylistId);
            CREATE INDEX IF NOT EXISTS IX_Channels_TvgId ON Channels(TvgId);

            CREATE TABLE IF NOT EXISTS VodItems (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                PlaylistId INTEGER NOT NULL,
                CategoryExternalId TEXT NOT NULL DEFAULT '',
                CategoryName TEXT NOT NULL DEFAULT 'Movies',
                StreamKey TEXT NOT NULL,
                ExternalStreamId INTEGER NOT NULL DEFAULT 0,
                Name TEXT NOT NULL,
                StreamUrl TEXT NOT NULL,
                ContainerExtension TEXT NOT NULL DEFAULT 'mp4',
                PosterUrl TEXT NOT NULL DEFAULT '',
                Plot TEXT NOT NULL DEFAULT '',
                Rating TEXT NOT NULL DEFAULT '',
                ReleaseYear TEXT NOT NULL DEFAULT '',
                IsAdult INTEGER NOT NULL DEFAULT 0
            );
            CREATE INDEX IF NOT EXISTS IX_VodItems_Playlist ON VodItems(PlaylistId);

            CREATE TABLE IF NOT EXISTS SeriesItems (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                PlaylistId INTEGER NOT NULL,
                CategoryExternalId TEXT NOT NULL DEFAULT '',
                CategoryName TEXT NOT NULL DEFAULT 'Series',
                ExternalSeriesId INTEGER NOT NULL,
                Name TEXT NOT NULL,
                CoverUrl TEXT NOT NULL DEFAULT '',
                Plot TEXT NOT NULL DEFAULT '',
                Rating TEXT NOT NULL DEFAULT '',
                IsAdult INTEGER NOT NULL DEFAULT 0
            );
            CREATE INDEX IF NOT EXISTS IX_SeriesItems_Playlist ON SeriesItems(PlaylistId);

            CREATE TABLE IF NOT EXISTS Episodes (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                PlaylistId INTEGER NOT NULL,
                ExternalSeriesId INTEGER NOT NULL,
                ExternalEpisodeId TEXT NOT NULL,
                StreamKey TEXT NOT NULL,
                SeasonNumber INTEGER NOT NULL,
                EpisodeNumber INTEGER NOT NULL,
                Title TEXT NOT NULL,
                StreamUrl TEXT NOT NULL,
                ContainerExtension TEXT NOT NULL DEFAULT 'mp4',
                Plot TEXT NOT NULL DEFAULT '',
                Duration TEXT NOT NULL DEFAULT ''
            );
            CREATE INDEX IF NOT EXISTS IX_Episodes_Series ON Episodes(PlaylistId, ExternalSeriesId);

            CREATE TABLE IF NOT EXISTS Favorites (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                StreamKey TEXT NOT NULL UNIQUE,
                ContentType INTEGER NOT NULL,
                Title TEXT NOT NULL,
                StreamUrl TEXT NOT NULL,
                LogoUrl TEXT NOT NULL DEFAULT '',
                TvgId TEXT NOT NULL DEFAULT '',
                AddedAtUtc TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS WatchHistory (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                StreamKey TEXT NOT NULL UNIQUE,
                ContentType INTEGER NOT NULL,
                Title TEXT NOT NULL,
                StreamUrl TEXT NOT NULL,
                LogoUrl TEXT NOT NULL DEFAULT '',
                TvgId TEXT NOT NULL DEFAULT '',
                LastPositionMs INTEGER NOT NULL DEFAULT 0,
                WatchedAtUtc TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS EpgPrograms (
                Id INTEGER PRIMARY KEY AUTOINCREMENT,
                ChannelTvgId TEXT NOT NULL,
                Title TEXT NOT NULL,
                Description TEXT NOT NULL DEFAULT '',
                StartUtcUnix INTEGER NOT NULL,
                StopUtcUnix INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS IX_Epg_TvgTime ON EpgPrograms(ChannelTvgId, StartUtcUnix, StopUtcUnix);

            CREATE TABLE IF NOT EXISTS Settings (
                Id INTEGER PRIMARY KEY CHECK (Id = 1),
                ParentalPin TEXT NOT NULL DEFAULT '0000',
                ParentalEnabled INTEGER NOT NULL DEFAULT 1,
                NetworkCachingMs INTEGER NOT NULL DEFAULT 1500,
                UserAgent TEXT NOT NULL DEFAULT 'SkyTV/1.0 (LibVLC)',
                RecordingDirectory TEXT NOT NULL DEFAULT '',
                LastPlayedStreamKey TEXT NOT NULL DEFAULT '',
                Volume INTEGER NOT NULL DEFAULT 85
            );
            """;

        await conn.ExecuteAsync(sql);

        var defaultRecDir = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.MyVideos),
            "SkyTV Recordings");
        Directory.CreateDirectory(defaultRecDir);

        await conn.ExecuteAsync("""
            INSERT OR IGNORE INTO Settings
            (Id, ParentalPin, ParentalEnabled, NetworkCachingMs, UserAgent, RecordingDirectory, LastPlayedStreamKey, Volume)
            VALUES (1, '0000', 1, 1500, 'SkyTV/1.0 (LibVLC)', @RecDir, '', 85);
            """, new { RecDir = defaultRecDir });
    }

    public static string BuildDeterministicStreamKey(string? tvgId, string streamUrl, string? explicitPrefix = null)
    {
        if (!string.IsNullOrWhiteSpace(explicitPrefix))
            return explicitPrefix.Trim().ToLowerInvariant();

        if (!string.IsNullOrWhiteSpace(tvgId))
            return $"tvg:{tvgId.Trim().ToLowerInvariant()}";

        var normalized = streamUrl.Trim().TrimEnd('/').ToLowerInvariant();
        var hash = Convert.ToHexString(SHA256.HashData(Encoding.UTF8.GetBytes(normalized)))[..24];
        return $"url:{hash}";
    }

    public static bool IsAdultLabel(string? text)
    {
        if (string.IsNullOrWhiteSpace(text)) return false;
        return text.Contains("18+", StringComparison.OrdinalIgnoreCase)
            || text.Contains("XXX", StringComparison.OrdinalIgnoreCase)
            || text.Contains("ADULT", StringComparison.OrdinalIgnoreCase)
            || text.Contains("FOR ADULTS", StringComparison.OrdinalIgnoreCase);
    }

    public async Task<AppSettings> GetSettingsAsync()
    {
        await using var conn = CreateConnection();
        return await conn.QuerySingleAsync<AppSettings>("SELECT * FROM Settings WHERE Id = 1;");
    }

    public async Task SaveSettingsAsync(AppSettings s)
    {
        await using var conn = CreateConnection();
        await conn.ExecuteAsync("""
            UPDATE Settings SET
                ParentalPin = @ParentalPin,
                ParentalEnabled = @ParentalEnabled,
                NetworkCachingMs = @NetworkCachingMs,
                UserAgent = @UserAgent,
                RecordingDirectory = @RecordingDirectory,
                LastPlayedStreamKey = @LastPlayedStreamKey,
                Volume = @Volume
            WHERE Id = 1;
            """, s);
    }

    public async Task<long> UpsertPlaylistAsync(Playlist playlist)
    {
        await using var conn = CreateConnection();
        await conn.ExecuteAsync("UPDATE Playlists SET IsActive = 0;");
        playlist.IsActive = true;
        playlist.UpdatedAtUtc = DateTime.UtcNow;

        if (playlist.Id > 0)
        {
            await conn.ExecuteAsync("""
                UPDATE Playlists SET
                    Name = @Name, SourceType = @SourceType, Url = @Url,
                    Host = @Host, Username = @Username, Password = @Password,
                    EpgUrl = @EpgUrl, IsActive = 1, UpdatedAtUtc = @UpdatedAtUtc
                WHERE Id = @Id;
                """, playlist);
            return playlist.Id;
        }

        return await conn.QuerySingleAsync<long>("""
            INSERT INTO Playlists (Name, SourceType, Url, Host, Username, Password, EpgUrl, IsActive, UpdatedAtUtc)
            VALUES (@Name, @SourceType, @Url, @Host, @Username, @Password, @EpgUrl, 1, @UpdatedAtUtc);
            SELECT last_insert_rowid();
            """, playlist);
    }

    public async Task<Playlist?> GetActivePlaylistAsync()
    {
        await using var conn = CreateConnection();
        return await conn.QueryFirstOrDefaultAsync<Playlist>(
            "SELECT * FROM Playlists WHERE IsActive = 1 ORDER BY Id DESC LIMIT 1;");
    }

    public async Task ReplacePlaylistCatalogAsync(
        long playlistId,
        IEnumerable<Category> categories,
        IEnumerable<Channel> channels,
        IEnumerable<VodItem>? vodItems = null,
        IEnumerable<SeriesItem>? seriesItems = null)
    {
        await using var conn = CreateConnection();
        await using var tx = (SqliteTransaction)await conn.BeginTransactionAsync();

        await conn.ExecuteAsync("DELETE FROM Categories WHERE PlaylistId = @Id;", new { Id = playlistId }, tx);
        await conn.ExecuteAsync("DELETE FROM Channels WHERE PlaylistId = @Id;", new { Id = playlistId }, tx);
        if (vodItems != null)
            await conn.ExecuteAsync("DELETE FROM VodItems WHERE PlaylistId = @Id;", new { Id = playlistId }, tx);
        if (seriesItems != null)
            await conn.ExecuteAsync("DELETE FROM SeriesItems WHERE PlaylistId = @Id;", new { Id = playlistId }, tx);

        using (var cmd = conn.CreateCommand())
        {
            cmd.Transaction = tx;
            cmd.CommandText = """
                INSERT INTO Channels (PlaylistId, CategoryExternalId, CategoryName, StreamKey, ExternalStreamId, Name, StreamUrl, LogoUrl, TvgId, IsAdult)
                VALUES ($pid, $cid, $cname, $skey, $esid, $name, $url, $logo, $tvg, $adult);
                """;
            var pPid = cmd.Parameters.Add("$pid", SqliteType.Integer);
            var pCid = cmd.Parameters.Add("$cid", SqliteType.Text);
            var pCname = cmd.Parameters.Add("$cname", SqliteType.Text);
            var pSkey = cmd.Parameters.Add("$skey", SqliteType.Text);
            var pEsid = cmd.Parameters.Add("$esid", SqliteType.Integer);
            var pName = cmd.Parameters.Add("$name", SqliteType.Text);
            var pUrl = cmd.Parameters.Add("$url", SqliteType.Text);
            var pLogo = cmd.Parameters.Add("$logo", SqliteType.Text);
            var pTvg = cmd.Parameters.Add("$tvg", SqliteType.Text);
            var pAdult = cmd.Parameters.Add("$adult", SqliteType.Integer);

            foreach (var ch in channels)
            {
                pPid.Value = playlistId;
                pCid.Value = ch.CategoryExternalId;
                pCname.Value = ch.CategoryName;
                pSkey.Value = ch.StreamKey;
                pEsid.Value = ch.ExternalStreamId;
                pName.Value = ch.Name;
                pUrl.Value = ch.StreamUrl;
                pLogo.Value = ch.LogoUrl;
                pTvg.Value = ch.TvgId;
                pAdult.Value = ch.IsAdult ? 1 : 0;
                await cmd.ExecuteNonQueryAsync();
            }
        }

        if (vodItems != null)
        {
            using var cmd = conn.CreateCommand();
            cmd.Transaction = tx;
            cmd.CommandText = """
                INSERT INTO VodItems (PlaylistId, CategoryExternalId, CategoryName, StreamKey, ExternalStreamId, Name, StreamUrl, ContainerExtension, PosterUrl, Plot, Rating, ReleaseYear, IsAdult)
                VALUES ($pid, $cid, $cname, $skey, $esid, $name, $url, $ext, $poster, $plot, $rating, $year, $adult);
                """;
            var pPid = cmd.Parameters.Add("$pid", SqliteType.Integer);
            var pCid = cmd.Parameters.Add("$cid", SqliteType.Text);
            var pCname = cmd.Parameters.Add("$cname", SqliteType.Text);
            var pSkey = cmd.Parameters.Add("$skey", SqliteType.Text);
            var pEsid = cmd.Parameters.Add("$esid", SqliteType.Integer);
            var pName = cmd.Parameters.Add("$name", SqliteType.Text);
            var pUrl = cmd.Parameters.Add("$url", SqliteType.Text);
            var pExt = cmd.Parameters.Add("$ext", SqliteType.Text);
            var pPoster = cmd.Parameters.Add("$poster", SqliteType.Text);
            var pPlot = cmd.Parameters.Add("$plot", SqliteType.Text);
            var pRating = cmd.Parameters.Add("$rating", SqliteType.Text);
            var pYear = cmd.Parameters.Add("$year", SqliteType.Text);
            var pAdult = cmd.Parameters.Add("$adult", SqliteType.Integer);

            foreach (var v in vodItems)
            {
                pPid.Value = playlistId;
                pCid.Value = v.CategoryExternalId;
                pCname.Value = v.CategoryName;
                pSkey.Value = v.StreamKey;
                pEsid.Value = v.ExternalStreamId;
                pName.Value = v.Name;
                pUrl.Value = v.StreamUrl;
                pExt.Value = v.ContainerExtension;
                pPoster.Value = v.PosterUrl;
                pPlot.Value = v.Plot;
                pRating.Value = v.Rating;
                pYear.Value = v.ReleaseYear;
                pAdult.Value = v.IsAdult ? 1 : 0;
                await cmd.ExecuteNonQueryAsync();
            }
        }

        if (seriesItems != null)
        {
            using var cmd = conn.CreateCommand();
            cmd.Transaction = tx;
            cmd.CommandText = """
                INSERT INTO SeriesItems (PlaylistId, CategoryExternalId, CategoryName, ExternalSeriesId, Name, CoverUrl, Plot, Rating, IsAdult)
                VALUES ($pid, $cid, $cname, $esid, $name, $cover, $plot, $rating, $adult);
                """;
            var pPid = cmd.Parameters.Add("$pid", SqliteType.Integer);
            var pCid = cmd.Parameters.Add("$cid", SqliteType.Text);
            var pCname = cmd.Parameters.Add("$cname", SqliteType.Text);
            var pEsid = cmd.Parameters.Add("$esid", SqliteType.Integer);
            var pName = cmd.Parameters.Add("$name", SqliteType.Text);
            var pCover = cmd.Parameters.Add("$cover", SqliteType.Text);
            var pPlot = cmd.Parameters.Add("$plot", SqliteType.Text);
            var pRating = cmd.Parameters.Add("$rating", SqliteType.Text);
            var pAdult = cmd.Parameters.Add("$adult", SqliteType.Integer);

            foreach (var s in seriesItems)
            {
                pPid.Value = playlistId;
                pCid.Value = s.CategoryExternalId;
                pCname.Value = s.CategoryName;
                pEsid.Value = s.ExternalSeriesId;
                pName.Value = s.Name;
                pCover.Value = s.CoverUrl;
                pPlot.Value = s.Plot;
                pRating.Value = s.Rating;
                pAdult.Value = s.IsAdult ? 1 : 0;
                await cmd.ExecuteNonQueryAsync();
            }
        }

        foreach (var cat in categories)
        {
            cat.PlaylistId = playlistId;
            await conn.ExecuteAsync("""
                INSERT INTO Categories (PlaylistId, ContentType, ExternalId, Name, IsAdult, ItemCount)
                VALUES (@PlaylistId, @ContentType, @ExternalId, @Name, @IsAdult, @ItemCount);
                """, cat, tx);
        }

        await tx.CommitAsync();
    }

    public async Task<List<Category>> GetCategoriesAsync(long playlistId, MediaContentType contentType)
    {
        await using var conn = CreateConnection();
        var list = await conn.QueryAsync<Category>(
            "SELECT * FROM Categories WHERE PlaylistId = @Pid AND ContentType = @Type ORDER BY Id ASC;",
            new { Pid = playlistId, Type = (int)contentType });
        return list.ToList();
    }

    public async Task<List<Channel>> GetChannelsAsync(long playlistId)
    {
        await using var conn = CreateConnection();
        var favKeys = (await conn.QueryAsync<string>("SELECT StreamKey FROM Favorites;")).ToHashSet(StringComparer.OrdinalIgnoreCase);
        var channels = (await conn.QueryAsync<Channel>(
            "SELECT * FROM Channels WHERE PlaylistId = @Pid ORDER BY Id ASC;",
            new { Pid = playlistId })).ToList();

        foreach (var ch in channels)
            ch.IsFavorite = favKeys.Contains(ch.StreamKey);

        return channels;
    }

    public async Task<List<VodItem>> GetVodItemsAsync(long playlistId)
    {
        await using var conn = CreateConnection();
        return (await conn.QueryAsync<VodItem>(
            "SELECT * FROM VodItems WHERE PlaylistId = @Pid ORDER BY Id ASC;",
            new { Pid = playlistId })).ToList();
    }

    public async Task UpdateVodMetadataAsync(long id, string plot, string rating, string releaseYear, string posterUrl)
    {
        await using var conn = CreateConnection();
        await conn.ExecuteAsync("""
            UPDATE VodItems SET
                Plot = COALESCE(NULLIF(@Plot, ''), Plot),
                Rating = COALESCE(NULLIF(@Rating, ''), Rating),
                ReleaseYear = COALESCE(NULLIF(@Year, ''), ReleaseYear),
                PosterUrl = COALESCE(NULLIF(@Poster, ''), PosterUrl)
            WHERE Id = @Id;
            """, new { Id = id, Plot = plot, Rating = rating, Year = releaseYear, Poster = posterUrl });
    }

    public async Task<List<SeriesItem>> GetSeriesItemsAsync(long playlistId)
    {
        await using var conn = CreateConnection();
        return (await conn.QueryAsync<SeriesItem>(
            "SELECT * FROM SeriesItems WHERE PlaylistId = @Pid ORDER BY Id ASC;",
            new { Pid = playlistId })).ToList();
    }

    public async Task<List<Episode>> GetOrReplaceEpisodesAsync(long playlistId, int externalSeriesId, List<Episode>? freshEpisodes = null)
    {
        await using var conn = CreateConnection();
        if (freshEpisodes != null)
        {
            await using var tx = (SqliteTransaction)await conn.BeginTransactionAsync();
            await conn.ExecuteAsync(
                "DELETE FROM Episodes WHERE PlaylistId = @Pid AND ExternalSeriesId = @Sid;",
                new { Pid = playlistId, Sid = externalSeriesId }, tx);

            foreach (var ep in freshEpisodes)
            {
                ep.PlaylistId = playlistId;
                ep.ExternalSeriesId = externalSeriesId;
                await conn.ExecuteAsync("""
                    INSERT INTO Episodes (PlaylistId, ExternalSeriesId, ExternalEpisodeId, StreamKey, SeasonNumber, EpisodeNumber, Title, StreamUrl, ContainerExtension, Plot, Duration)
                    VALUES (@PlaylistId, @ExternalSeriesId, @ExternalEpisodeId, @StreamKey, @SeasonNumber, @EpisodeNumber, @Title, @StreamUrl, @ContainerExtension, @Plot, @Duration);
                    """, ep, tx);
            }
            await tx.CommitAsync();
        }

        return (await conn.QueryAsync<Episode>(
            "SELECT * FROM Episodes WHERE PlaylistId = @Pid AND ExternalSeriesId = @Sid ORDER BY SeasonNumber ASC, EpisodeNumber ASC;",
            new { Pid = playlistId, Sid = externalSeriesId })).ToList();
    }

    public async Task<bool> ToggleFavoriteAsync(FavoriteEntry entry)
    {
        await using var conn = CreateConnection();
        var exists = await conn.QuerySingleAsync<int>(
            "SELECT COUNT(1) FROM Favorites WHERE StreamKey = @Key;",
            new { Key = entry.StreamKey });

        if (exists > 0)
        {
            await conn.ExecuteAsync("DELETE FROM Favorites WHERE StreamKey = @Key;", new { Key = entry.StreamKey });
            return false;
        }

        entry.AddedAtUtc = DateTime.UtcNow;
        await conn.ExecuteAsync("""
            INSERT INTO Favorites (StreamKey, ContentType, Title, StreamUrl, LogoUrl, TvgId, AddedAtUtc)
            VALUES (@StreamKey, @ContentType, @Title, @StreamUrl, @LogoUrl, @TvgId, @AddedAtUtc);
            """, entry);
        return true;
    }

    public async Task<List<FavoriteEntry>> GetFavoritesAsync()
    {
        await using var conn = CreateConnection();
        return (await conn.QueryAsync<FavoriteEntry>("SELECT * FROM Favorites ORDER BY AddedAtUtc DESC;")).ToList();
    }

    public async Task RecordWatchHistoryAsync(WatchHistoryEntry entry)
    {
        await using var conn = CreateConnection();
        entry.WatchedAtUtc = DateTime.UtcNow;
        await conn.ExecuteAsync("""
            INSERT INTO WatchHistory (StreamKey, ContentType, Title, StreamUrl, LogoUrl, TvgId, LastPositionMs, WatchedAtUtc)
            VALUES (@StreamKey, @ContentType, @Title, @StreamUrl, @LogoUrl, @TvgId, @LastPositionMs, @WatchedAtUtc)
            ON CONFLICT(StreamKey) DO UPDATE SET
                Title = excluded.Title,
                StreamUrl = excluded.StreamUrl,
                LogoUrl = COALESCE(NULLIF(excluded.LogoUrl, ''), WatchHistory.LogoUrl),
                LastPositionMs = excluded.LastPositionMs,
                WatchedAtUtc = excluded.WatchedAtUtc;
            """, entry);
    }

    public async Task<List<WatchHistoryEntry>> GetWatchHistoryAsync(int limit = 150)
    {
        await using var conn = CreateConnection();
        return (await conn.QueryAsync<WatchHistoryEntry>(
            "SELECT * FROM WatchHistory ORDER BY WatchedAtUtc DESC LIMIT @Limit;",
            new { Limit = limit })).ToList();
    }

    public async Task<HashSet<string>> GetActiveTvgIdsAsync()
    {
        await using var conn = CreateConnection();
        var ids = await conn.QueryAsync<string>(
            "SELECT DISTINCT TvgId FROM Channels WHERE TvgId <> '';");
        return ids.ToHashSet(StringComparer.OrdinalIgnoreCase);
    }

    public async Task ReplaceEpgProgramsAsync(IEnumerable<EpgProgram> programs)
    {
        await using var conn = CreateConnection();
        await using var tx = (SqliteTransaction)await conn.BeginTransactionAsync();
        await conn.ExecuteAsync("DELETE FROM EpgPrograms;", transaction: tx);

        using var cmd = conn.CreateCommand();
        cmd.Transaction = tx;
        cmd.CommandText = """
            INSERT INTO EpgPrograms (ChannelTvgId, Title, Description, StartUtcUnix, StopUtcUnix)
            VALUES ($tvg, $title, $desc, $start, $stop);
            """;
        var pTvg = cmd.Parameters.Add("$tvg", SqliteType.Text);
        var pTitle = cmd.Parameters.Add("$title", SqliteType.Text);
        var pDesc = cmd.Parameters.Add("$desc", SqliteType.Text);
        var pStart = cmd.Parameters.Add("$start", SqliteType.Integer);
        var pStop = cmd.Parameters.Add("$stop", SqliteType.Integer);

        foreach (var p in programs)
        {
            pTvg.Value = p.ChannelTvgId;
            pTitle.Value = p.Title;
            pDesc.Value = p.Description;
            pStart.Value = p.StartUtcUnix;
            pStop.Value = p.StopUtcUnix;
            await cmd.ExecuteNonQueryAsync();
        }

        await tx.CommitAsync();
    }

    public async Task<List<EpgProgram>> GetUpcomingEpgWindowAsync(long fromUnix, long toUnix)
    {
        await using var conn = CreateConnection();
        return (await conn.QueryAsync<EpgProgram>("""
            SELECT * FROM EpgPrograms
            WHERE StopUtcUnix >= @From AND StartUtcUnix <= @To
            ORDER BY StartUtcUnix ASC;
            """, new { From = fromUnix, To = toUnix })).ToList();
    }
}

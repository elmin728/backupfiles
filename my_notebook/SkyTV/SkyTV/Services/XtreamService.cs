using System.Net.Http.Json;
using System.Text.Json;
using SkyTV.Data;
using SkyTV.Models;

namespace SkyTV.Services;

public sealed class XtreamService
{
    private readonly HttpClient _http;
    private readonly DatabaseService _db;
    private readonly FileLogger _logger;
    private static readonly JsonSerializerOptions JsonOpts = new()
    {
        PropertyNameCaseInsensitive = true
    };

    public XtreamService(HttpClient http, DatabaseService db, FileLogger logger)
    {
        _http = http;
        _db = db;
        _logger = logger;
    }

    private static string NormalizeHost(string host) => host.Trim().TrimEnd('/');

    private static string BuildApiUrl(Playlist p, string action, string extraParams = "")
    {
        var host = NormalizeHost(p.Host);
        var u = Uri.EscapeDataString(p.Username.Trim());
        var pw = Uri.EscapeDataString(p.Password.Trim());
        return $"{host}/player_api.php?username={u}&password={pw}&action={action}{extraParams}";
    }

    public string BuildDefaultEpgUrl(Playlist p)
    {
        var host = NormalizeHost(p.Host);
        return $"{host}/xmltv.php?username={Uri.EscapeDataString(p.Username.Trim())}&password={Uri.EscapeDataString(p.Password.Trim())}";
    }

    public async Task SyncFullXtreamCatalogAsync(
        Playlist playlist,
        IProgress<string>? progress,
        CancellationToken ct)
    {
        var host = NormalizeHost(playlist.Host);
        var user = playlist.Username.Trim();
        var pass = playlist.Password.Trim();

        progress?.Report("Fetching Xtream Live categories & streams...");
        var liveCatsTask = FetchListAsync<XtreamCategoryDto>(BuildApiUrl(playlist, "get_live_categories"), ct);
        var liveStreamsTask = FetchListAsync<XtreamLiveStreamDto>(BuildApiUrl(playlist, "get_live_streams"), ct);

        progress?.Report("Fetching Xtream VOD & Series catalogs...");
        var vodCatsTask = FetchListAsync<XtreamCategoryDto>(BuildApiUrl(playlist, "get_vod_categories"), ct);
        var vodStreamsTask = FetchListAsync<XtreamVodStreamDto>(BuildApiUrl(playlist, "get_vod_streams"), ct);
        var seriesCatsTask = FetchListAsync<XtreamCategoryDto>(BuildApiUrl(playlist, "get_series_categories"), ct);
        var seriesListTask = FetchListAsync<XtreamSeriesDto>(BuildApiUrl(playlist, "get_series"), ct);

        await Task.WhenAll(liveCatsTask, liveStreamsTask, vodCatsTask, vodStreamsTask, seriesCatsTask, seriesListTask);

        var liveCatMap = liveCatsTask.Result.ToDictionary(c => c.CategoryId, c => c.CategoryName);
        var vodCatMap = vodCatsTask.Result.ToDictionary(c => c.CategoryId, c => c.CategoryName);
        var seriesCatMap = seriesCatsTask.Result.ToDictionary(c => c.CategoryId, c => c.CategoryName);

        var channels = new List<Channel>(liveStreamsTask.Result.Count);
        foreach (var s in liveStreamsTask.Result)
        {
            var catName = liveCatMap.GetValueOrDefault(s.CategoryId, "Live TV");
            var streamUrl = $"{host}/live/{user}/{pass}/{s.StreamId}.ts";
            channels.Add(new Channel
            {
                PlaylistId = playlist.Id,
                CategoryExternalId = s.CategoryId,
                CategoryName = catName,
                StreamKey = DatabaseService.BuildDeterministicStreamKey(s.EpgChannelId, streamUrl, $"xtream:live:{s.StreamId}"),
                ExternalStreamId = s.StreamId,
                Name = s.Name,
                StreamUrl = streamUrl,
                LogoUrl = s.StreamIcon,
                TvgId = s.EpgChannelId,
                IsAdult = DatabaseService.IsAdultLabel(catName) || DatabaseService.IsAdultLabel(s.Name)
            });
        }

        var vodItems = new List<VodItem>(vodStreamsTask.Result.Count);
        foreach (var v in vodStreamsTask.Result)
        {
            var ext = string.IsNullOrWhiteSpace(v.ContainerExtension) ? "mp4" : v.ContainerExtension.TrimStart('.');
            var catName = vodCatMap.GetValueOrDefault(v.CategoryId, "Movies");
            var streamUrl = $"{host}/movie/{user}/{pass}/{v.StreamId}.{ext}";
            vodItems.Add(new VodItem
            {
                PlaylistId = playlist.Id,
                CategoryExternalId = v.CategoryId,
                CategoryName = catName,
                StreamKey = DatabaseService.BuildDeterministicStreamKey(null, streamUrl, $"xtream:vod:{v.StreamId}"),
                ExternalStreamId = v.StreamId,
                Name = v.Name,
                StreamUrl = streamUrl,
                ContainerExtension = ext,
                PosterUrl = v.StreamIcon,
                Rating = v.Rating,
                IsAdult = DatabaseService.IsAdultLabel(catName) || DatabaseService.IsAdultLabel(v.Name)
            });
        }

        var seriesItems = new List<SeriesItem>(seriesListTask.Result.Count);
        foreach (var sr in seriesListTask.Result)
        {
            var catName = seriesCatMap.GetValueOrDefault(sr.CategoryId, "Series");
            seriesItems.Add(new SeriesItem
            {
                PlaylistId = playlist.Id,
                CategoryExternalId = sr.CategoryId,
                CategoryName = catName,
                ExternalSeriesId = sr.SeriesId,
                Name = sr.Name,
                CoverUrl = sr.Cover,
                Plot = sr.Plot,
                Rating = sr.Rating,
                IsAdult = DatabaseService.IsAdultLabel(catName) || DatabaseService.IsAdultLabel(sr.Name)
            });
        }

        var allCategories = new List<Category>();
        allCategories.Add(new Category { ContentType = MediaContentType.Live, ExternalId = "__ALL__", Name = "All Channels", ItemCount = channels.Count });
        allCategories.AddRange(liveCatsTask.Result.Select(c => new Category
        {
            ContentType = MediaContentType.Live,
            ExternalId = c.CategoryId,
            Name = c.CategoryName,
            IsAdult = DatabaseService.IsAdultLabel(c.CategoryName)
        }));

        allCategories.Add(new Category { ContentType = MediaContentType.Vod, ExternalId = "__ALL__", Name = "All Movies", ItemCount = vodItems.Count });
        allCategories.AddRange(vodCatsTask.Result.Select(c => new Category
        {
            ContentType = MediaContentType.Vod,
            ExternalId = c.CategoryId,
            Name = c.CategoryName,
            IsAdult = DatabaseService.IsAdultLabel(c.CategoryName)
        }));

        allCategories.Add(new Category { ContentType = MediaContentType.Series, ExternalId = "__ALL__", Name = "All Series", ItemCount = seriesItems.Count });
        allCategories.AddRange(seriesCatsTask.Result.Select(c => new Category
        {
            ContentType = MediaContentType.Series,
            ExternalId = c.CategoryId,
            Name = c.CategoryName,
            IsAdult = DatabaseService.IsAdultLabel(c.CategoryName)
        }));

        progress?.Report($"Saving {channels.Count:N0} Live, {vodItems.Count:N0} VOD, {seriesItems.Count:N0} Series...");
        await _db.ReplacePlaylistCatalogAsync(playlist.Id, allCategories, channels, vodItems, seriesItems);
        _logger.Info($"Xtream sync complete: Live={channels.Count}, VOD={vodItems.Count}, Series={seriesItems.Count}");
    }

    public async Task EnrichVodInfoAsync(Playlist playlist, VodItem item, CancellationToken ct = default)
    {
        if (playlist.SourceType != PlaylistSourceType.Xtream || item.ExternalStreamId <= 0) return;

        try
        {
            var url = BuildApiUrl(playlist, "get_vod_info", $"&vod_id={item.ExternalStreamId}");
            var resp = await _http.GetFromJsonAsync<XtreamVodInfoResponse>(url, JsonOpts, ct);
            if (resp?.Info == null) return;

            item.Plot = string.IsNullOrWhiteSpace(resp.Info.Plot) ? item.Plot : resp.Info.Plot;
            item.Rating = string.IsNullOrWhiteSpace(resp.Info.Rating) ? item.Rating : resp.Info.Rating;
            item.ReleaseYear = resp.Info.ReleaseDate;
            if (!string.IsNullOrWhiteSpace(resp.Info.MovieImage))
                item.PosterUrl = resp.Info.MovieImage;

            await _db.UpdateVodMetadataAsync(item.Id, item.Plot, item.Rating, item.ReleaseYear, item.PosterUrl);
        }
        catch (Exception ex)
        {
            _logger.Error($"Failed to fetch VOD info for {item.ExternalStreamId}", ex);
        }
    }

    public async Task<List<Episode>> FetchSeriesEpisodesAsync(Playlist playlist, int externalSeriesId, CancellationToken ct = default)
    {
        var url = BuildApiUrl(playlist, "get_series_info", $"&series_id={externalSeriesId}");
        var resp = await _http.GetFromJsonAsync<XtreamSeriesInfoResponse>(url, JsonOpts, ct);

        var episodes = new List<Episode>();
        if (resp?.Episodes == null) return episodes;

        var host = NormalizeHost(playlist.Host);
        var user = playlist.Username.Trim();
        var pass = playlist.Password.Trim();

        foreach (var seasonGroup in resp.Episodes)
        {
            int.TryParse(seasonGroup.Key, out var fallbackSeason);
            foreach (var ep in seasonGroup.Value)
            {
                var season = ep.Season > 0 ? ep.Season : Math.Max(1, fallbackSeason);
                var ext = string.IsNullOrWhiteSpace(ep.ContainerExtension) ? "mp4" : ep.ContainerExtension.TrimStart('.');
                var streamUrl = $"{host}/series/{user}/{pass}/{ep.Id}.{ext}";

                episodes.Add(new Episode
                {
                    PlaylistId = playlist.Id,
                    ExternalSeriesId = externalSeriesId,
                    ExternalEpisodeId = ep.Id,
                    StreamKey = DatabaseService.BuildDeterministicStreamKey(null, streamUrl, $"xtream:ep:{ep.Id}"),
                    SeasonNumber = season,
                    EpisodeNumber = ep.EpisodeNum,
                    Title = string.IsNullOrWhiteSpace(ep.Title) ? $"S{season:00}E{ep.EpisodeNum:00}" : ep.Title,
                    StreamUrl = streamUrl,
                    ContainerExtension = ext,
                    Plot = ep.Info?.Plot ?? string.Empty,
                    Duration = ep.Info?.Duration ?? string.Empty
                });
            }
        }

        return await _db.GetOrReplaceEpisodesAsync(playlist.Id, externalSeriesId, episodes);
    }

    private async Task<List<T>> FetchListAsync<T>(string url, CancellationToken ct)
    {
        try
        {
            var result = await _http.GetFromJsonAsync<List<T>>(url, JsonOpts, ct);
            return result ?? new List<T>();
        }
        catch (Exception ex)
        {
            _logger.Error($"Xtream request failed: {url}", ex);
            return new List<T>();
        }
    }
}

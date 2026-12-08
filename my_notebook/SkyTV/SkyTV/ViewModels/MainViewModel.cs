using System.Collections.ObjectModel;
using Avalonia.Collections;
using Avalonia.Threading;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using SkyTV.Data;
using SkyTV.Models;
using SkyTV.Services;

namespace SkyTV.ViewModels;

public partial class MainViewModel : ObservableObject
{
    private readonly DatabaseService _db;
    private readonly M3uParserService _m3u;
    private readonly XtreamService _xtream;
    private readonly EpgService _epg;
    private readonly PlayerEngineService _player;
    private readonly FileLogger _logger;

    private AppSettings _settings = new();
    private Playlist? _activePlaylist;
    private List<Channel> _allChannels = new();
    private List<VodItem> _allVodItems = new();
    private List<SeriesItem> _allSeries = new();
    private List<Episode> _allSeriesEpisodes = new();
    private CancellationTokenSource? _importCts;
    private readonly DispatcherTimer _epgTicker;

    private string _currentStreamKey = string.Empty;
    private string _currentStreamUrl = string.Empty;
    private string _currentLogoUrl = string.Empty;
    private string _currentTvgId = string.Empty;
    private MediaContentType _currentContentType = MediaContentType.Live;

    private bool _adultUnlocked;
    private Action? _pendingAdultAction;

    private static readonly string[] AspectModes = { "Fit", "16:9", "Fill", "4:3", "21:9" };
    private int _aspectIndex;

    public PlayerEngineService PlayerEngine => _player;

    [ObservableProperty] private int _selectedTabIndex;
    [ObservableProperty] private string _searchQuery = string.Empty;
    [ObservableProperty] private Category? _selectedCategory;
    [ObservableProperty] private Channel? _selectedChannel;
    [ObservableProperty] private VodItem? _selectedVodItem;
    [ObservableProperty] private SeriesItem? _selectedSeries;
    [ObservableProperty] private int _selectedSeason = 1;
    [ObservableProperty] private Episode? _selectedEpisode;

    public AvaloniaList<Category> Categories { get; } = new();
    public AvaloniaList<Channel> DisplayedChannels { get; } = new();
    public AvaloniaList<VodItem> DisplayedVodItems { get; } = new();
    public AvaloniaList<SeriesItem> DisplayedSeries { get; } = new();
    public AvaloniaList<int> SeriesSeasons { get; } = new();
    public AvaloniaList<Episode> SeasonEpisodes { get; } = new();
    public AvaloniaList<FavoriteEntry> FavoriteEntries { get; } = new();
    public AvaloniaList<WatchHistoryEntry> HistoryEntries { get; } = new();

    [ObservableProperty] private string _currentTitle = "SkyTV — Select a channel or movie";
    [ObservableProperty] private string _currentSubtitle = "Ready";
    [ObservableProperty] private string _currentEpgTitle = string.Empty;
    [ObservableProperty] private string _currentEpgTimeRange = string.Empty;
    [ObservableProperty] private double _currentEpgProgress;
    [ObservableProperty] private bool _isPlaying;
    [ObservableProperty] private string _bufferingText = string.Empty;
    [ObservableProperty] private int _volume = 85;
    [ObservableProperty] private bool _isMuted;
    [ObservableProperty] private bool _isOsdVisible = true;
    [ObservableProperty] private bool _isFullscreen;
    [ObservableProperty] private bool _isPipMode;
    [ObservableProperty] private bool _isRecording;
    [ObservableProperty] private bool _isCurrentFavorite;
    [ObservableProperty] private string _aspectRatioLabel = "Fit";
    [ObservableProperty] private string _statusBannerText = "Welcome to SkyTV";

    public ObservableCollection<TrackOption> AudioTracks { get; } = new();
    [ObservableProperty] private TrackOption? _selectedAudioTrack;

    public ObservableCollection<TrackOption> SubtitleTracks { get; } = new();
    [ObservableProperty] private TrackOption? _selectedSubtitleTrack;

    [ObservableProperty] private bool _isPlaylistModalOpen;
    [ObservableProperty] private string _playlistNameInput = "My SkyTV Playlist";
    [ObservableProperty] private int _playlistTypeIndex;
    [ObservableProperty] private string _m3uUrlInput = string.Empty;
    [ObservableProperty] private string _xtreamHostInput = string.Empty;
    [ObservableProperty] private string _xtreamUserInput = string.Empty;
    [ObservableProperty] private string _xtreamPassInput = string.Empty;
    [ObservableProperty] private string _epgUrlInput = string.Empty;
    [ObservableProperty] private bool _isImporting;
    [ObservableProperty] private string _importStatusText = string.Empty;

    [ObservableProperty] private bool _isSettingsModalOpen;
    [ObservableProperty] private string _pinInput = "0000";
    [ObservableProperty] private bool _parentalEnabled = true;
    [ObservableProperty] private int _networkCachingMs = 1500;
    [ObservableProperty] private string _userAgentInput = "SkyTV/1.0 (LibVLC)";
    [ObservableProperty] private string _recordingFolderInput = string.Empty;

    [ObservableProperty] private bool _isPinPromptOpen;
    [ObservableProperty] private string _pinVerifyInput = string.Empty;
    [ObservableProperty] private string _pinErrorText = string.Empty;

    public event Action<bool>? FullscreenRequested;
    public event Action<bool>? PipRequested;

    public MainViewModel(
        DatabaseService db,
        M3uParserService m3u,
        XtreamService xtream,
        EpgService epg,
        PlayerEngineService player,
        FileLogger logger)
    {
        _db = db;
        _m3u = m3u;
        _xtream = xtream;
        _epg = epg;
        _player = player;
        _logger = logger;

        _player.PlayingStateChanged += playing =>
            Dispatcher.UIThread.Post(() => IsPlaying = playing);
        _player.BufferingChanged += text =>
            Dispatcher.UIThread.Post(() => BufferingText = text);
        _player.PlaybackError += err =>
            Dispatcher.UIThread.Post(() => StatusBannerText = $"Playback error: {err}");
        _player.TracksUpdated += () =>
            Dispatcher.UIThread.Post(RefreshMediaTracks);

        _epgTicker = new DispatcherTimer { Interval = TimeSpan.FromMinutes(1) };
        _epgTicker.Tick += (_, _) => RefreshLiveEpgOverlays();
        _epgTicker.Start();
    }

    public async Task InitializeAsync()
    {
        await _db.InitializeAsync();
        _settings = await _db.GetSettingsAsync();

        PinInput = _settings.ParentalPin;
        ParentalEnabled = _settings.ParentalEnabled;
        NetworkCachingMs = _settings.NetworkCachingMs;
        UserAgentInput = _settings.UserAgent;
        RecordingFolderInput = _settings.RecordingDirectory;
        Volume = _settings.Volume;
        _player.SetVolume(Volume);

        _activePlaylist = await _db.GetActivePlaylistAsync();
        if (_activePlaylist == null)
        {
            IsPlaylistModalOpen = true;
            return;
        }

        await LoadCatalogFromDatabaseAsync();
        await _epg.RebuildRamIndexAsync();
        RefreshLiveEpgOverlays();
    }

    private async Task LoadCatalogFromDatabaseAsync()
    {
        if (_activePlaylist == null) return;

        _allChannels = await _db.GetChannelsAsync(_activePlaylist.Id);
        _allVodItems = await _db.GetVodItemsAsync(_activePlaylist.Id);
        _allSeries = await _db.GetSeriesItemsAsync(_activePlaylist.Id);

        await ReloadCategoriesAndItemsAsync();
        await ReloadFavoritesAndHistoryAsync();
        StatusBannerText = $"{_activePlaylist.Name}: {_allChannels.Count:N0} Live | {_allVodItems.Count:N0} Movies | {_allSeries.Count:N0} Series";
    }

    partial void OnSelectedTabIndexChanged(int value)
    {
        _ = ReloadCategoriesAndItemsAsync();
    }

    partial void OnSearchQueryChanged(string value) => ApplyFilters();

    partial void OnSelectedCategoryChanged(Category? value)
    {
        if (value == null) return;
        if (value.IsAdult && _settings.ParentalEnabled && !_adultUnlocked)
        {
            RequireParentalPin(() => ApplyFilters());
            return;
        }
        ApplyFilters();
    }

    partial void OnSelectedChannelChanged(Channel? value)
    {
        if (value == null) return;
        if (value.IsAdult && _settings.ParentalEnabled && !_adultUnlocked)
        {
            RequireParentalPin(() => PlayChannel(value));
            return;
        }
        PlayChannel(value);
    }

    partial void OnSelectedVodItemChanged(VodItem? value)
    {
        if (value == null) return;
        if (value.IsAdult && _settings.ParentalEnabled && !_adultUnlocked)
        {
            RequireParentalPin(() => _ = OpenAndPlayVodAsync(value));
            return;
        }
        _ = OpenAndPlayVodAsync(value);
    }

    partial void OnSelectedSeriesChanged(SeriesItem? value)
    {
        if (value == null) return;
        if (value.IsAdult && _settings.ParentalEnabled && !_adultUnlocked)
        {
            RequireParentalPin(() => _ = LoadSeriesSeasonsAsync(value));
            return;
        }
        _ = LoadSeriesSeasonsAsync(value);
    }

    partial void OnSelectedSeasonChanged(int value) => FilterEpisodesBySeason(value);

    partial void OnSelectedEpisodeChanged(Episode? value)
    {
        if (value == null) return;
        _ = StartStreamAsync(
            value.StreamKey,
            MediaContentType.Series,
            $"{SelectedSeries?.Name} — S{value.SeasonNumber:00}E{value.EpisodeNumber:00}: {value.Title}",
            value.StreamUrl,
            SelectedSeries?.CoverUrl ?? string.Empty,
            string.Empty,
            value.Plot);
    }

    partial void OnVolumeChanged(int value)
    {
        _player.SetVolume(value);
        _settings.Volume = value;
        _ = _db.SaveSettingsAsync(_settings);
    }

    partial void OnSelectedAudioTrackChanged(TrackOption? value)
    {
        if (value != null) _player.SetAudioTrack(value.Id);
    }

    partial void OnSelectedSubtitleTrackChanged(TrackOption? value)
    {
        if (value != null) _player.SetSubtitleTrack(value.Id);
    }

    private async Task ReloadCategoriesAndItemsAsync()
    {
        if (_activePlaylist == null) return;

        var contentType = SelectedTabIndex switch
        {
            1 => MediaContentType.Vod,
            2 => MediaContentType.Series,
            _ => MediaContentType.Live
        };

        var cats = await _db.GetCategoriesAsync(_activePlaylist.Id, contentType);
        Categories.Clear();
        Categories.AddRange(cats);
        SelectedCategory = Categories.FirstOrDefault();
        ApplyFilters();
    }

    private void ApplyFilters()
    {
        var q = SearchQuery.Trim();
        var catId = SelectedCategory?.ExternalId;
        var hasCatFilter = !string.IsNullOrWhiteSpace(catId) && catId != "__ALL__";

        if (SelectedTabIndex == 0)
        {
            var filtered = _allChannels.Where(c =>
                (!hasCatFilter || c.CategoryExternalId == catId) &&
                (string.IsNullOrEmpty(q) || c.Name.Contains(q, StringComparison.OrdinalIgnoreCase)));

            DisplayedChannels.Clear();
            DisplayedChannels.AddRange(filtered);
        }
        else if (SelectedTabIndex == 1)
        {
            var filtered = _allVodItems.Where(v =>
                (!hasCatFilter || v.CategoryExternalId == catId) &&
                (string.IsNullOrEmpty(q) || v.Name.Contains(q, StringComparison.OrdinalIgnoreCase)));

            DisplayedVodItems.Clear();
            DisplayedVodItems.AddRange(filtered);
        }
        else if (SelectedTabIndex == 2)
        {
            var filtered = _allSeries.Where(s =>
                (!hasCatFilter || s.CategoryExternalId == catId) &&
                (string.IsNullOrEmpty(q) || s.Name.Contains(q, StringComparison.OrdinalIgnoreCase)));

            DisplayedSeries.Clear();
            DisplayedSeries.AddRange(filtered);
        }
    }

    private async Task ReloadFavoritesAndHistoryAsync()
    {
        var favs = await _db.GetFavoritesAsync();
        FavoriteEntries.Clear();
        FavoriteEntries.AddRange(favs);

        var hist = await _db.GetWatchHistoryAsync();
        HistoryEntries.Clear();
        HistoryEntries.AddRange(hist);
    }

    private void PlayChannel(Channel ch)
    {
        _ = StartStreamAsync(
            ch.StreamKey,
            MediaContentType.Live,
            ch.Name,
            ch.StreamUrl,
            ch.LogoUrl,
            ch.TvgId,
            ch.CategoryName);
    }

    private async Task OpenAndPlayVodAsync(VodItem vod)
    {
        if (_activePlaylist != null)
            await _xtream.EnrichVodInfoAsync(_activePlaylist, vod);

        var subtitle = string.IsNullOrWhiteSpace(vod.Rating)
            ? vod.CategoryName
            : $"{vod.CategoryName} • ★ {vod.Rating} {vod.ReleaseYear}".Trim();

        await StartStreamAsync(
            vod.StreamKey,
            MediaContentType.Vod,
            vod.Name,
            vod.StreamUrl,
            vod.PosterUrl,
            string.Empty,
            subtitle);
    }

    private async Task LoadSeriesSeasonsAsync(SeriesItem series)
    {
        if (_activePlaylist == null) return;
        StatusBannerText = $"Loading seasons for {series.Name}...";
        _allSeriesEpisodes = await _xtream.FetchSeriesEpisodesAsync(_activePlaylist, series.ExternalSeriesId);

        var seasons = _allSeriesEpisodes.Select(e => e.SeasonNumber).Distinct().OrderBy(s => s).ToList();
        SeriesSeasons.Clear();
        SeriesSeasons.AddRange(seasons);
        SelectedSeason = seasons.FirstOrDefault(1);
        FilterEpisodesBySeason(SelectedSeason);
        StatusBannerText = $"{series.Name}: {seasons.Count} season(s), {_allSeriesEpisodes.Count} episode(s)";
    }

    private void FilterEpisodesBySeason(int season)
    {
        SeasonEpisodes.Clear();
        SeasonEpisodes.AddRange(_allSeriesEpisodes.Where(e => e.SeasonNumber == season));
    }

    private async Task StartStreamAsync(
        string streamKey,
        MediaContentType type,
        string title,
        string streamUrl,
        string logoUrl,
        string tvgId,
        string subtitle,
        bool record = false)
    {
        _currentStreamKey = streamKey;
        _currentContentType = type;
        _currentStreamUrl = streamUrl;
        _currentLogoUrl = logoUrl;
        _currentTvgId = tvgId;

        CurrentTitle = title;
        CurrentSubtitle = subtitle;
        IsCurrentFavorite = FavoriteEntries.Any(f => f.StreamKey.Equals(streamKey, StringComparison.OrdinalIgnoreCase));
        UpdateCurrentStreamEpg();

        var recDir = record ? _settings.RecordingDirectory : null;
        await _player.PlayAsync(streamUrl, title, _settings.NetworkCachingMs, _settings.UserAgent, recDir);
        IsRecording = _player.IsRecording;

        _settings.LastPlayedStreamKey = streamKey;
        await _db.SaveSettingsAsync(_settings);
        await _db.RecordWatchHistoryAsync(new WatchHistoryEntry
        {
            StreamKey = streamKey,
            ContentType = type,
            Title = title,
            StreamUrl = streamUrl,
            LogoUrl = logoUrl,
            TvgId = tvgId
        });

        await ReloadFavoritesAndHistoryAsync();
    }

    private void RefreshLiveEpgOverlays()
    {
        foreach (var ch in _allChannels)
        {
            var (prog, pct) = _epg.GetCurrentProgram(ch.TvgId);
            ch.NowPlayingTitle = prog?.Title ?? string.Empty;
            ch.NowPlayingProgress = pct;
        }
        UpdateCurrentStreamEpg();
    }

    private void UpdateCurrentStreamEpg()
    {
        var (prog, pct) = _epg.GetCurrentProgram(_currentTvgId);
        if (prog != null)
        {
            CurrentEpgTitle = prog.Title;
            CurrentEpgTimeRange = $"{prog.StartLocal:HH:mm} - {prog.StopLocal:HH:mm}";
            CurrentEpgProgress = pct;
        }
        else
        {
            CurrentEpgTitle = string.Empty;
            CurrentEpgTimeRange = string.Empty;
            CurrentEpgProgress = 0;
        }
    }

    private void RefreshMediaTracks()
    {
        AudioTracks.Clear();
        foreach (var t in _player.GetAudioTracks())
            AudioTracks.Add(t);

        SubtitleTracks.Clear();
        foreach (var t in _player.GetSubtitleTracks())
            SubtitleTracks.Add(t);
    }

    private void RequireParentalPin(Action onVerified)
    {
        _pendingAdultAction = onVerified;
        PinVerifyInput = string.Empty;
        PinErrorText = string.Empty;
        IsPinPromptOpen = true;
    }

    [RelayCommand]
    private void VerifyPin()
    {
        if (PinVerifyInput == _settings.ParentalPin)
        {
            _adultUnlocked = true;
            IsPinPromptOpen = false;
            var action = _pendingAdultAction;
            _pendingAdultAction = null;
            action?.Invoke();
        }
        else
        {
            PinErrorText = "Incorrect 4-digit PIN.";
        }
    }

    [RelayCommand]
    private void CancelPin()
    {
        IsPinPromptOpen = false;
        _pendingAdultAction = null;
    }

    [RelayCommand]
    private void PlayPause() => _player.TogglePause();

    [RelayCommand]
    private async Task StopPlaybackAsync()
    {
        await _player.StopAsync();
        IsRecording = false;
    }

    [RelayCommand]
    private void ToggleMute()
    {
        IsMuted = !IsMuted;
        _player.SetMute(IsMuted);
    }

    [RelayCommand]
    private void CycleAspectRatio()
    {
        _aspectIndex = (_aspectIndex + 1) % AspectModes.Length;
        AspectRatioLabel = AspectModes[_aspectIndex];
        _player.ApplyAspectMode(AspectRatioLabel);
    }

    [RelayCommand]
    private void ToggleFullscreen()
    {
        IsFullscreen = !IsFullscreen;
        FullscreenRequested?.Invoke(IsFullscreen);
    }

    [RelayCommand]
    private void TogglePip()
    {
        IsPipMode = !IsPipMode;
        PipRequested?.Invoke(IsPipMode);
    }

    [RelayCommand]
    private async Task ToggleRecordingAsync()
    {
        if (string.IsNullOrWhiteSpace(_currentStreamUrl)) return;
        var nextRecordState = !IsRecording;
        await StartStreamAsync(
            _currentStreamKey,
            _currentContentType,
            CurrentTitle,
            _currentStreamUrl,
            _currentLogoUrl,
            _currentTvgId,
            CurrentSubtitle,
            record: nextRecordState);

        StatusBannerText = IsRecording
            ? $"Recording to {_player.ActiveRecordingPath}"
            : "Recording saved.";
    }

    [RelayCommand]
    private async Task ToggleFavoriteCurrentAsync()
    {
        if (string.IsNullOrWhiteSpace(_currentStreamKey)) return;

        IsCurrentFavorite = await _db.ToggleFavoriteAsync(new FavoriteEntry
        {
            StreamKey = _currentStreamKey,
            ContentType = _currentContentType,
            Title = CurrentTitle,
            StreamUrl = _currentStreamUrl,
            LogoUrl = _currentLogoUrl,
            TvgId = _currentTvgId
        });

        await ReloadFavoritesAndHistoryAsync();
    }

    [RelayCommand]
    private Task PlayFavoriteAsync(FavoriteEntry? entry)
    {
        if (entry == null) return Task.CompletedTask;
        return StartStreamAsync(entry.StreamKey, entry.ContentType, entry.Title, entry.StreamUrl, entry.LogoUrl, entry.TvgId, "Favorites");
    }

    [RelayCommand]
    private Task PlayHistoryAsync(WatchHistoryEntry? entry)
    {
        if (entry == null) return Task.CompletedTask;
        return StartStreamAsync(entry.StreamKey, entry.ContentType, entry.Title, entry.StreamUrl, entry.LogoUrl, entry.TvgId, "Watch History");
    }

    [RelayCommand]
    private void OpenPlaylistModal() => IsPlaylistModalOpen = true;

    [RelayCommand]
    private void ClosePlaylistModal()
    {
        _importCts?.Cancel();
        IsPlaylistModalOpen = false;
    }

    [RelayCommand]
    private async Task ImportPlaylistAsync()
    {
        if (IsImporting) return;
        IsImporting = true;
        _importCts = new CancellationTokenSource();
        var progress = new Progress<string>(msg => ImportStatusText = msg);

        try
        {
            var playlist = new Playlist
            {
                Name = string.IsNullOrWhiteSpace(PlaylistNameInput) ? "SkyTV Playlist" : PlaylistNameInput.Trim(),
                SourceType = PlaylistTypeIndex == 1 ? PlaylistSourceType.Xtream : PlaylistSourceType.M3u,
                Url = M3uUrlInput.Trim(),
                Host = XtreamHostInput.Trim(),
                Username = XtreamUserInput.Trim(),
                Password = XtreamPassInput.Trim(),
                EpgUrl = EpgUrlInput.Trim()
            };

            playlist.Id = await _db.UpsertPlaylistAsync(playlist);
            _activePlaylist = playlist;

            if (playlist.SourceType == PlaylistSourceType.M3u)
            {
                var detectedEpg = await _m3u.ImportM3uAsync(playlist.Id, playlist.Url, progress, _importCts.Token);
                if (string.IsNullOrWhiteSpace(playlist.EpgUrl) && !string.IsNullOrWhiteSpace(detectedEpg))
                {
                    playlist.EpgUrl = detectedEpg;
                    await _db.UpsertPlaylistAsync(playlist);
                }
            }
            else
            {
                await _xtream.SyncFullXtreamCatalogAsync(playlist, progress, _importCts.Token);
                if (string.IsNullOrWhiteSpace(playlist.EpgUrl))
                {
                    playlist.EpgUrl = _xtream.BuildDefaultEpgUrl(playlist);
                    await _db.UpsertPlaylistAsync(playlist);
                }
            }

            await LoadCatalogFromDatabaseAsync();

            if (!string.IsNullOrWhiteSpace(playlist.EpgUrl))
                await _epg.ImportXmltvAsync(playlist.EpgUrl, progress, _importCts.Token);

            RefreshLiveEpgOverlays();
            IsPlaylistModalOpen = false;
        }
        catch (Exception ex)
        {
            _logger.Error("Playlist import failed", ex);
            ImportStatusText = $"Error: {ex.Message}";
        }
        finally
        {
            IsImporting = false;
        }
    }

    [RelayCommand]
    private async Task RefreshActivePlaylistAsync()
    {
        if (_activePlaylist == null) return;
        PlaylistNameInput = _activePlaylist.Name;
        PlaylistTypeIndex = _activePlaylist.SourceType == PlaylistSourceType.Xtream ? 1 : 0;
        M3uUrlInput = _activePlaylist.Url;
        XtreamHostInput = _activePlaylist.Host;
        XtreamUserInput = _activePlaylist.Username;
        XtreamPassInput = _activePlaylist.Password;
        EpgUrlInput = _activePlaylist.EpgUrl;
        IsPlaylistModalOpen = true;
        await ImportPlaylistAsync();
    }

    [RelayCommand]
    private async Task RefreshEpgAsync()
    {
        if (_activePlaylist == null || string.IsNullOrWhiteSpace(_activePlaylist.EpgUrl))
        {
            StatusBannerText = "No EPG URL configured on active playlist.";
            return;
        }

        var progress = new Progress<string>(msg => StatusBannerText = msg);
        await _epg.ImportXmltvAsync(_activePlaylist.EpgUrl, progress, CancellationToken.None);
        RefreshLiveEpgOverlays();
        StatusBannerText = "EPG guide updated.";
    }

    [RelayCommand]
    private void OpenSettingsModal() => IsSettingsModalOpen = true;

    [RelayCommand]
    private void CloseSettingsModal() => IsSettingsModalOpen = false;

    [RelayCommand]
    private async Task SaveSettingsAsync()
    {
        _settings.ParentalPin = string.IsNullOrWhiteSpace(PinInput) ? "0000" : PinInput.Trim();
        _settings.ParentalEnabled = ParentalEnabled;
        _settings.NetworkCachingMs = Math.Clamp(NetworkCachingMs, 200, 15000);
        _settings.UserAgent = UserAgentInput.Trim();
        _settings.RecordingDirectory = RecordingFolderInput.Trim();

        await _db.SaveSettingsAsync(_settings);
        IsSettingsModalOpen = false;
        StatusBannerText = "SkyTV settings saved.";
    }
}

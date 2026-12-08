using Avalonia;
using Avalonia.Controls;
using Avalonia.Input;
using Avalonia.Threading;
using SkyTV.ViewModels;

namespace SkyTV.Views;

public partial class MainWindow : Window
{
    private readonly DispatcherTimer _osdHideTimer;
    private WindowState _previousWindowState = WindowState.Normal;
    private Rect _previousBounds;

    public MainWindow()
    {
        InitializeComponent();

        _osdHideTimer = new DispatcherTimer { Interval = TimeSpan.FromSeconds(3.5) };
        _osdHideTimer.Tick += (_, _) =>
        {
            if (DataContext is MainViewModel vm && vm.IsPlaying)
                vm.IsOsdVisible = false;
            _osdHideTimer.Stop();
        };

        Opened += async (_, _) =>
        {
            if (DataContext is MainViewModel vm)
            {
                MainVideoView.MediaPlayer = vm.PlayerEngine.MediaPlayer;
                vm.FullscreenRequested += ApplyFullscreenState;
                vm.PipRequested += ApplyPipState;
                await vm.InitializeAsync();
            }
        };

        KeyDown += OnWindowKeyDown;
    }

    private void OnVideoPointerMoved(object? sender, PointerEventArgs e)
    {
        if (DataContext is not MainViewModel vm) return;
        vm.IsOsdVisible = true;
        _osdHideTimer.Stop();
        _osdHideTimer.Start();
    }

    private void OnVideoDoubleTapped(object? sender, TappedEventArgs e)
    {
        if (DataContext is MainViewModel vm)
            vm.ToggleFullscreenCommand.Execute(null);
    }

    private void OnWindowKeyDown(object? sender, KeyEventArgs e)
    {
        if (DataContext is not MainViewModel vm) return;
        if (e.Source is TextBox) return;

        switch (e.Key)
        {
            case Key.F:
                vm.ToggleFullscreenCommand.Execute(null);
                e.Handled = true;
                break;
            case Key.Space:
                vm.PlayPauseCommand.Execute(null);
                e.Handled = true;
                break;
            case Key.Escape:
                if (vm.IsFullscreen)
                    vm.ToggleFullscreenCommand.Execute(null);
                else if (vm.IsPipMode)
                    vm.TogglePipCommand.Execute(null);
                e.Handled = true;
                break;
        }
    }

    private void ApplyFullscreenState(bool fullscreen)
    {
        if (fullscreen)
        {
            _previousWindowState = WindowState;
            Grid.SetColumn(VideoHostContainer, 0);
            Grid.SetColumnSpan(VideoHostContainer, 3);
            SystemDecorations = SystemDecorations.None;
            WindowState = WindowState.FullScreen;
        }
        else
        {
            WindowState = _previousWindowState == WindowState.FullScreen ? WindowState.Normal : _previousWindowState;
            SystemDecorations = SystemDecorations.Full;
            Grid.SetColumn(VideoHostContainer, 2);
            Grid.SetColumnSpan(VideoHostContainer, 1);
        }
    }

    private void ApplyPipState(bool pip)
    {
        if (pip)
        {
            _previousBounds = new Rect(Position.X, Position.Y, Width, Height);
            Grid.SetColumn(VideoHostContainer, 0);
            Grid.SetColumnSpan(VideoHostContainer, 3);
            SystemDecorations = SystemDecorations.BorderOnly;
            Topmost = true;
            Width = 440;
            Height = 248;

            if (Screens.Primary is { } screen)
            {
                var work = screen.WorkingArea;
                Position = new PixelPoint(work.Right - 460, work.Bottom - 268);
            }
        }
        else
        {
            Topmost = false;
            SystemDecorations = SystemDecorations.Full;
            Grid.SetColumn(VideoHostContainer, 2);
            Grid.SetColumnSpan(VideoHostContainer, 1);
            if (_previousBounds.Width > 500)
            {
                Position = new PixelPoint((int)_previousBounds.X, (int)_previousBounds.Y);
                Width = _previousBounds.Width;
                Height = _previousBounds.Height;
            }
        }
    }
}

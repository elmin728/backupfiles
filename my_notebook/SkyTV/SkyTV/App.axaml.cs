using Avalonia;
using Avalonia.Controls.ApplicationLifetimes;
using Avalonia.Markup.Xaml;
using Microsoft.Extensions.DependencyInjection;
using SkyTV.Data;
using SkyTV.Services;
using SkyTV.ViewModels;
using SkyTV.Views;

namespace SkyTV;

public partial class App : Application
{
    private ServiceProvider? _serviceProvider;

    public override void Initialize() => AvaloniaXamlLoader.Load(this);

    public override void OnFrameworkInitializationCompleted()
    {
        var services = new ServiceCollection();

        services.AddSingleton<FileLogger>();
        services.AddSingleton(_ =>
        {
            var client = new HttpClient { Timeout = TimeSpan.FromSeconds(45) };
            client.DefaultRequestHeaders.UserAgent.ParseAdd("SkyTV/1.0");
            return client;
        });

        services.AddSingleton<DatabaseService>();
        services.AddSingleton<ImageCacheService>();
        services.AddSingleton<M3uParserService>();
        services.AddSingleton<XtreamService>();
        services.AddSingleton<EpgService>();
        services.AddSingleton<PlayerEngineService>();
        services.AddSingleton<MainViewModel>();

        _serviceProvider = services.BuildServiceProvider();
        AsyncLogoConverter.CacheService = _serviceProvider.GetRequiredService<ImageCacheService>();

        if (ApplicationLifetime is IClassicDesktopStyleApplicationLifetime desktop)
        {
            var mainWindow = new MainWindow
            {
                DataContext = _serviceProvider.GetRequiredService<MainViewModel>()
            };
            desktop.MainWindow = mainWindow;
            desktop.ShutdownRequested += (_, _) => _serviceProvider?.Dispose();
        }

        base.OnFrameworkInitializationCompleted();
    }
}

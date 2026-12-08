using System.Globalization;
using Avalonia.Controls;
using Avalonia.Data.Converters;
using SkyTV.Services;

namespace SkyTV.ViewModels;

public sealed class AsyncLogoConverter : IValueConverter
{
    public static ImageCacheService? CacheService { get; set; }

    public object? Convert(object? value, Type targetType, object? parameter, CultureInfo culture)
    {
        if (value is not string url || string.IsNullOrWhiteSpace(url) || CacheService == null)
            return null;

        int width = 96;
        if (parameter is string p && int.TryParse(p, out var parsed))
            width = parsed;

        return CacheService.GetBitmapAsync(url, width);
    }

    public object ConvertBack(object? value, Type targetType, object? parameter, CultureInfo culture)
        => throw new NotSupportedException();
}

public sealed class StringNotEmptyConverter : IValueConverter
{
    public object Convert(object? value, Type targetType, object? parameter, CultureInfo culture)
        => value is string s && !string.IsNullOrWhiteSpace(s);

    public object ConvertBack(object? value, Type targetType, object? parameter, CultureInfo culture)
        => throw new NotSupportedException();
}

using System.Globalization;
using System.Text.Json;
using System.Text.Json.Serialization;

namespace SkyTV.Models;

public sealed class FlexibleStringConverter : JsonConverter<string>
{
    public override string Read(ref Utf8JsonReader reader, Type typeToConvert, JsonSerializerOptions options)
    {
        return reader.TokenType switch
        {
            JsonTokenType.String => reader.GetString() ?? string.Empty,
            JsonTokenType.Number => reader.TryGetInt64(out var l)
                ? l.ToString(CultureInfo.InvariantCulture)
                : reader.GetDouble().ToString(CultureInfo.InvariantCulture),
            JsonTokenType.True => "true",
            JsonTokenType.False => "false",
            JsonTokenType.Null => string.Empty,
            JsonTokenType.StartArray or JsonTokenType.StartObject => SkipAndEmpty(ref reader),
            _ => string.Empty
        };
    }

    private static string SkipAndEmpty(ref Utf8JsonReader reader)
    {
        reader.Skip();
        return string.Empty;
    }

    public override void Write(Utf8JsonWriter writer, string value, JsonSerializerOptions options)
        => writer.WriteStringValue(value);
}

public sealed class FlexibleIntConverter : JsonConverter<int>
{
    public override int Read(ref Utf8JsonReader reader, Type typeToConvert, JsonSerializerOptions options)
    {
        switch (reader.TokenType)
        {
            case JsonTokenType.Number:
                if (reader.TryGetInt32(out var i)) return i;
                if (reader.TryGetDouble(out var d)) return (int)d;
                return 0;
            case JsonTokenType.String:
                var s = reader.GetString();
                if (int.TryParse(s, NumberStyles.Any, CultureInfo.InvariantCulture, out var parsed))
                    return parsed;
                if (double.TryParse(s, NumberStyles.Any, CultureInfo.InvariantCulture, out var parsedD))
                    return (int)parsedD;
                return 0;
            case JsonTokenType.StartArray or JsonTokenType.StartObject:
                reader.Skip();
                return 0;
            default:
                return 0;
        }
    }

    public override void Write(Utf8JsonWriter writer, int value, JsonSerializerOptions options)
        => writer.WriteNumberValue(value);
}

public sealed class FlexibleObjectConverter<T> : JsonConverter<T?> where T : class
{
    public override T? Read(ref Utf8JsonReader reader, Type typeToConvert, JsonSerializerOptions options)
    {
        if (reader.TokenType == JsonTokenType.StartArray)
        {
            reader.Skip();
            return null;
        }

        if (reader.TokenType == JsonTokenType.Null)
            return null;

        return JsonSerializer.Deserialize<T>(ref reader, options);
    }

    public override void Write(Utf8JsonWriter writer, T? value, JsonSerializerOptions options)
        => JsonSerializer.Serialize(writer, value, options);
}

public sealed class XtreamCategoryDto
{
    [JsonPropertyName("category_id"), JsonConverter(typeof(FlexibleStringConverter))]
    public string CategoryId { get; set; } = string.Empty;

    [JsonPropertyName("category_name"), JsonConverter(typeof(FlexibleStringConverter))]
    public string CategoryName { get; set; } = string.Empty;
}

public sealed class XtreamLiveStreamDto
{
    [JsonPropertyName("stream_id"), JsonConverter(typeof(FlexibleIntConverter))]
    public int StreamId { get; set; }

    [JsonPropertyName("name"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Name { get; set; } = string.Empty;

    [JsonPropertyName("stream_icon"), JsonConverter(typeof(FlexibleStringConverter))]
    public string StreamIcon { get; set; } = string.Empty;

    [JsonPropertyName("epg_channel_id"), JsonConverter(typeof(FlexibleStringConverter))]
    public string EpgChannelId { get; set; } = string.Empty;

    [JsonPropertyName("category_id"), JsonConverter(typeof(FlexibleStringConverter))]
    public string CategoryId { get; set; } = string.Empty;
}

public sealed class XtreamVodStreamDto
{
    [JsonPropertyName("stream_id"), JsonConverter(typeof(FlexibleIntConverter))]
    public int StreamId { get; set; }

    [JsonPropertyName("name"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Name { get; set; } = string.Empty;

    [JsonPropertyName("stream_icon"), JsonConverter(typeof(FlexibleStringConverter))]
    public string StreamIcon { get; set; } = string.Empty;

    [JsonPropertyName("rating"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Rating { get; set; } = string.Empty;

    [JsonPropertyName("category_id"), JsonConverter(typeof(FlexibleStringConverter))]
    public string CategoryId { get; set; } = string.Empty;

    [JsonPropertyName("container_extension"), JsonConverter(typeof(FlexibleStringConverter))]
    public string ContainerExtension { get; set; } = "mp4";
}

public sealed class XtreamVodInfoResponse
{
    [JsonPropertyName("info"), JsonConverter(typeof(FlexibleObjectConverter<XtreamVodDetail>))]
    public XtreamVodDetail? Info { get; set; }
}

public sealed class XtreamVodDetail
{
    [JsonPropertyName("plot"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Plot { get; set; } = string.Empty;

    [JsonPropertyName("releasedate"), JsonConverter(typeof(FlexibleStringConverter))]
    public string ReleaseDate { get; set; } = string.Empty;

    [JsonPropertyName("rating"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Rating { get; set; } = string.Empty;

    [JsonPropertyName("movie_image"), JsonConverter(typeof(FlexibleStringConverter))]
    public string MovieImage { get; set; } = string.Empty;
}

public sealed class XtreamSeriesDto
{
    [JsonPropertyName("series_id"), JsonConverter(typeof(FlexibleIntConverter))]
    public int SeriesId { get; set; }

    [JsonPropertyName("name"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Name { get; set; } = string.Empty;

    [JsonPropertyName("cover"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Cover { get; set; } = string.Empty;

    [JsonPropertyName("plot"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Plot { get; set; } = string.Empty;

    [JsonPropertyName("rating"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Rating { get; set; } = string.Empty;

    [JsonPropertyName("category_id"), JsonConverter(typeof(FlexibleStringConverter))]
    public string CategoryId { get; set; } = string.Empty;
}

public sealed class XtreamSeriesInfoResponse
{
    [JsonPropertyName("episodes"), JsonConverter(typeof(FlexibleObjectConverter<Dictionary<string, List<XtreamEpisodeDto>>>))]
    public Dictionary<string, List<XtreamEpisodeDto>>? Episodes { get; set; }
}

public sealed class XtreamEpisodeDto
{
    [JsonPropertyName("id"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Id { get; set; } = string.Empty;

    [JsonPropertyName("episode_num"), JsonConverter(typeof(FlexibleIntConverter))]
    public int EpisodeNum { get; set; }

    [JsonPropertyName("season"), JsonConverter(typeof(FlexibleIntConverter))]
    public int Season { get; set; }

    [JsonPropertyName("title"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Title { get; set; } = string.Empty;

    [JsonPropertyName("container_extension"), JsonConverter(typeof(FlexibleStringConverter))]
    public string ContainerExtension { get; set; } = "mp4";

    [JsonPropertyName("info"), JsonConverter(typeof(FlexibleObjectConverter<XtreamEpisodeDetail>))]
    public XtreamEpisodeDetail? Info { get; set; }
}

public sealed class XtreamEpisodeDetail
{
    [JsonPropertyName("plot"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Plot { get; set; } = string.Empty;

    [JsonPropertyName("duration"), JsonConverter(typeof(FlexibleStringConverter))]
    public string Duration { get; set; } = string.Empty;
}

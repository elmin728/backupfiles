namespace SkyTV.Services;

public sealed class FileLogger
{
    private readonly string _logPath;
    private readonly object _gate = new();

    public FileLogger()
    {
        var logDir = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "SkyTV",
            "logs");
        Directory.CreateDirectory(logDir);
        _logPath = Path.Combine(logDir, $"skytv-{DateTime.Now:yyyyMMdd}.log");
    }

    public void Info(string message) => Write("INFO", message);
    public void Error(string message, Exception? ex = null)
        => Write("ERROR", ex == null ? message : $"{message} | {ex}");

    private void Write(string level, string message)
    {
        var line = $"[{DateTime.Now:yyyy-MM-dd HH:mm:ss.fff}] [{level}] {message}{Environment.NewLine}";
        lock (_gate)
        {
            File.AppendAllText(_logPath, line);
        }
    }
}

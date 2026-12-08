# SkyTV — Desktop IPTV Player (.NET 8 + Avalonia UI + LibVLCSharp)

## Run Locally
```bash
dotnet restore
dotnet run -c Release
```

*(On Linux, install native VLC libraries first: `sudo apt install -y vlc libvlc-dev`)*

## Self-Contained Builds

### Windows x64
```bash
dotnet publish -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -p:IncludeNativeLibrariesForSelfExtract=true -o ./dist/win-x64
```

### Linux x64
```bash
dotnet publish -c Release -r linux-x64 --self-contained true -p:PublishSingleFile=true -o ./dist/linux-x64
```

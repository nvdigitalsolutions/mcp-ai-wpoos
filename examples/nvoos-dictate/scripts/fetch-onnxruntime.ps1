# Fetch + verify the pinned ONNX Runtime DLL for the ort-backed features
# (vision, gestures, snippet-onnx, memory, silero-vad). `ort` links
# dynamically on Windows (default features `download-binaries` +
# `copy-dylibs`), so onnxruntime.dll must sit beside the exe;
# tauri.windows.conf.json maps it to the install root.
#
# Why fetch it ourselves instead of letting ort-sys do it: `tauri-build`
# validates every bundle.resources source at COMPILE time
# (tauri_utils::Error::ResourcePathNotFound), which is before ort-sys has
# downloaded anything on a clean machine and before beforeBundleCommand runs.
# Staging it up front also keeps `tauri build` working without a prior
# cargo build.
#
# The pin tracks ort-sys 2.0.0-rc.9 -> ONNX Runtime 1.20.0 (the "none"
# entry for x86_64-pc-windows-msvc in the crate's dist.txt). Bump both
# together and re-pin the extracted DLL hash.
$ErrorActionPreference = "Stop"

$Sha256 = "9e445fe56edf8a62de05031d80e23aec4792e3f6f9ce680f8dd3578e8a3c296a"
$Url    = "https://parcel.pyke.io/v2/delivery/ortrs/packages/msort-binary/1.20.0/ortrs_static-v1.20.0-x86_64-pc-windows-msvc.tgz"

$Root    = Split-Path -Parent $PSScriptRoot          # examples/nvoos-dictate
$DestDir = Join-Path $Root "src-tauri/resources"
$Dest    = Join-Path $DestDir "onnxruntime.dll"

if (Test-Path $Dest) {
    $Existing = (Get-FileHash -Algorithm SHA256 $Dest).Hash.ToLowerInvariant()
    if ($Existing -eq $Sha256) {
        Write-Output "onnxruntime.dll already staged and verified"
        exit 0
    }
    Write-Output "onnxruntime.dll present but hash differs - refreshing"
}

$Tmp     = Join-Path ([System.IO.Path]::GetTempPath()) ("ort-win-x64-" + [Guid]::NewGuid().ToString("N") + ".tgz")
$Extract = Join-Path ([System.IO.Path]::GetTempPath()) ("ort-extract-" + [Guid]::NewGuid().ToString("N"))

New-Item -ItemType Directory -Force -Path $DestDir | Out-Null

Write-Output "Downloading $Url"
Invoke-WebRequest -Uri $Url -OutFile $Tmp -UseBasicParsing

# Archive layout is onnxruntime/lib/onnxruntime.dll.
New-Item -ItemType Directory -Force -Path $Extract | Out-Null
# Explicit System32 path: an MSYS/Git-Bash PATH can shadow `tar` with
# GNU tar, which misreads `C:` temp paths as remote-host syntax.
& "$env:SystemRoot/System32/tar.exe" -xzf $Tmp -C $Extract onnxruntime/lib/onnxruntime.dll
$DllPath = Join-Path $Extract "onnxruntime/lib/onnxruntime.dll"

$Hash = (Get-FileHash -Algorithm SHA256 $DllPath).Hash.ToLowerInvariant()
if ($Hash -ne $Sha256) {
    Remove-Item $Tmp -Force -ErrorAction SilentlyContinue
    Remove-Item $Extract -Recurse -Force -ErrorAction SilentlyContinue
    throw "onnxruntime.dll sha256 mismatch: got $Hash, want $Sha256"
}
Write-Output "sha256 verified"

Copy-Item $DllPath $Dest -Force
Remove-Item $Tmp -Force
Remove-Item $Extract -Recurse -Force

$Dll = Get-Item $Dest
Write-Output ("onnxruntime.dll staged at " + $Dll.FullName + " (" + $Dll.Length + " bytes)")

<#
.SYNOPSIS
    Copies the latest Android debug APK to public/download/rattil.apk.

.DESCRIPTION
    After rebuilding the app in rattel_app, run this script so the
    fresh build lands at /download/rattil.apk locally.
    NOTE: the live site buttons now point to Google Drive (the hosting
    rejects the ~24MB APK), so also upload the new APK to Drive and
    update the file id in home.blade.php and config/rattil_app.php.
    Then upload public/download/rattil.apk to the hosting and bump
    RATTIL_APP_LATEST_VERSION_CODE / RATTIL_APP_LATEST_VERSION_NAME in .env.

.PARAMETER Source
    Path to the built APK. Defaults to the rattel_app debug output.
#>
param(
    [string]$Source = "C:\xampp\htdocs\rattel_app\app\build\outputs\apk\debug\app-debug.apk"
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path -LiteralPath $Source)) {
    throw "APK not found: $Source`nBuild the app first (rattel_app), then re-run this script."
}

$root = Split-Path -Parent $PSScriptRoot
$destDir = Join-Path $root "public\download"
$dest = Join-Path $destDir "rattil.apk"

New-Item -ItemType Directory -Path $destDir -Force | Out-Null
Copy-Item -LiteralPath $Source -Destination $dest -Force

$srcHash = (Get-FileHash -LiteralPath $Source -Algorithm SHA256).Hash
$dstHash = (Get-FileHash -LiteralPath $dest -Algorithm SHA256).Hash
if ($srcHash -ne $dstHash) { throw "Copy failed: SHA256 mismatch." }

$sizeMb = [math]::Round((Get-Item -LiteralPath $dest).Length / 1MB, 2)
Write-Output "OK: $dest ($sizeMb MB)"
Write-Output "SHA256: $dstHash"
Write-Output "Now upload public/download/rattil.apk to the hosting and bump RATTIL_APP_LATEST_VERSION_CODE in .env if this is a new version."

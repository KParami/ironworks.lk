# IRONWORKS.LK — build a release ZIP on the owner's Windows PC (IW-008). Nothing is uploaded or deployed by this script.
# Usage (PowerShell, from E:\Projects\ironworks.lk):   powershell -ExecutionPolicy Bypass -File tools\deploy\build-release.ps1 -Ref main
# Result: dist\ironworks-<ref>-<commit>.zip and its SHA-256, ready to upload to the server.
param([string]$Ref = "main")
$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
Set-Location $root
git fetch --tags origin | Out-Null
$commit = (git rev-parse --short "$Ref").Trim()
$work = Join-Path $env:TEMP "ironworks-build-$commit"
if (Test-Path $work) { Remove-Item -Recurse -Force $work }
New-Item -ItemType Directory -Path $work | Out-Null
# Only what Git tracks under backend/ (no .env, no local storage, no secrets).
git archive --format=zip -o "$work\src.zip" "$Ref" backend
Expand-Archive "$work\src.zip" -DestinationPath $work
Remove-Item "$work\src.zip"
Set-Location "$work\backend"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
if ($LASTEXITCODE -ne 0) { throw "composer install failed" }
# Not needed on the server.
foreach ($p in @("tests", "phpunit.xml", ".env.example", ".env.production.example", "node_modules")) { if (Test-Path $p) { Remove-Item -Recurse -Force $p } }
Get-ChildItem storage -Recurse -File | Where-Object { $_.Name -ne ".gitignore" } | Remove-Item -Force
New-Item -ItemType Directory -Force -Path (Join-Path $root "dist") | Out-Null
$zip = Join-Path $root "dist\ironworks-$Ref-$commit.zip"
if (Test-Path $zip) { Remove-Item $zip }
Compress-Archive -Path "$work\backend\*" -DestinationPath $zip
Set-Location $root
Remove-Item -Recurse -Force $work
$hash = (Get-FileHash $zip -Algorithm SHA256).Hash.ToLower()
Write-Host "Release ZIP: $zip"
Write-Host "SHA-256:     $hash   (check it again on the server with: sha256sum <file>)"

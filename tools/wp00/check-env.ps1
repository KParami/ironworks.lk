# IRONWORKS.LK WP-00 — read-only local environment check (Windows PowerShell)
# This script ONLY reads version information and writes env-report.txt next to itself.
# It installs nothing, changes nothing and does not read any secrets or .env files.

$ErrorActionPreference = 'Continue'
$report = Join-Path $PSScriptRoot 'env-report.txt'
$lines = New-Object System.Collections.Generic.List[string]
function Add([string]$s) { $lines.Add($s); Write-Host $s }

Add "IRONWORKS.LK environment report - $(Get-Date -Format 'yyyy-MM-dd HH:mm')"
Add "Windows: $([System.Environment]::OSVersion.VersionString)"
Add "PowerShell: $($PSVersionTable.PSVersion)"
Add ''

function Check([string]$name, [string]$exe, [string[]]$argv) {
    $cmd = Get-Command $exe -ErrorAction SilentlyContinue
    if (-not $cmd) { Add ("{0,-14} MISSING (command '{1}' not found)" -f $name, $exe); return }
    try {
        $out = & $exe @argv 2>&1 | Select-Object -First 3 | Out-String
        Add ("{0,-14} {1}" -f $name, ($out.Trim() -replace "`r?`n", ' | '))
    } catch { Add ("{0,-14} ERROR: {1}" -f $name, $_.Exception.Message) }
}

Check 'Git'        'git'      @('--version')
Check 'PHP'        'php'      @('-v')
Check 'Composer'   'composer' @('--version', '--no-ansi')
Check 'psql'       'psql'     @('--version')
Check 'Node'       'node'     @('-v')
Check 'npm'        'npm'      @('-v')
Check 'Java'       'java'     @('-version')
Check 'Flutter'    'flutter'  @('--version')
Check 'Dart'       'dart'     @('--version')
Check 'VS Code'    'code'     @('--version')

Add ''
Add 'PHP extensions required: pdo_pgsql pgsql mbstring openssl intl bcmath curl fileinfo gd|imagick zip sodium'
if (Get-Command php -ErrorAction SilentlyContinue) {
    $mods = (& php -m) | ForEach-Object { $_.Trim().ToLower() }
    foreach ($m in 'pdo_pgsql','pgsql','mbstring','openssl','intl','bcmath','curl','fileinfo','gd','imagick','zip','sodium') {
        $state = if ($mods -contains $m) { 'present' } else { 'MISSING' }
        Add ("  {0,-10} {1}" -f $m, $state)
    }
}

Add ''
Add "ANDROID_HOME: $env:ANDROID_HOME"
Add "ANDROID_SDK_ROOT: $env:ANDROID_SDK_ROOT"
$sdk = Join-Path $env:LOCALAPPDATA 'Android\Sdk'
Add ("Default SDK folder exists ({0}): {1}" -f $sdk, (Test-Path $sdk))

Add ''
Add 'Repository (read-only):'
if (Get-Command git -ErrorAction SilentlyContinue) {
    $top = (& git rev-parse --show-toplevel 2>$null)
    if ($top) {
        Add "  Root: $top"
        Add "  Branch: $(& git rev-parse --abbrev-ref HEAD)"
        Add "  Remote: $((& git remote -v | Select-Object -First 1))"
        Add "  Last commit: $(& git log -1 --format='%h %ad %s' --date=short)"
        Add "  Uncommitted changes: $((& git status --porcelain | Measure-Object).Count) file(s)"
        foreach ($p in 'CLAUDE.md','docs\IMPLEMENTATION_ADDENDUM.md','docs\IRONWORKS_Final_Developer_Launch_v5.md','backend','mobile','.github\workflows') {
            Add ("  {0,-45} {1}" -f $p, (Test-Path (Join-Path $top $p)))
        }
    } else { Add '  Not inside a Git repository.' }
}

Add ''
Add 'Note: flutter doctor is not run automatically because it can take several minutes. Run "flutter doctor -v" yourself and paste the output.'
$lines | Set-Content -Path $report -Encoding UTF8
Write-Host "`nSaved: $report"

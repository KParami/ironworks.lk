# Adds the demo data folders to pubspec.yaml for a demo run (IW-149). run-demo.bat puts the file back afterwards.
$ErrorActionPreference = 'Stop'
$p = Join-Path $PSScriptRoot '..\pubspec.yaml'
$s = [IO.File]::ReadAllText($p)
if ($s -notmatch 'demo/data/') {
  $nl = if ($s.Contains("`r`n")) { "`r`n" } else { "`n" }
  $s = $s.Replace("    - assets/icons/$nl", "    - assets/icons/$nl    - demo/data/$nl    - demo/ads/$nl")
  [IO.File]::WriteAllText($p, $s)
}
if (-not ([IO.File]::ReadAllText($p) -match 'demo/data/')) {
  Write-Error 'Could not add the demo data to pubspec.yaml.'
  exit 1
}
Write-Host 'Demo data added for this run.'

# Adds the Mira local hostnames to the Windows hosts file.
# Run from an elevated PowerShell:
#   powershell -ExecutionPolicy Bypass -File scripts/setup-hosts.ps1

$ErrorActionPreference = 'Stop'

$principal = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Write-Host 'This script must run as Administrator.' -ForegroundColor Red
    Write-Host 'Right-click PowerShell, choose "Run as administrator", then run:' -ForegroundColor Yellow
    Write-Host '  powershell -ExecutionPolicy Bypass -File scripts/setup-hosts.ps1'
    exit 1
}

$hostsPath = Join-Path $env:SystemRoot 'System32\drivers\etc\hosts'
$entries = @(
    @{ Ip = '127.0.0.1'; Name = 'mira.localhost' },
    @{ Ip = '127.0.0.1'; Name = 'admin.mira.localhost' }
)

if (-not (Test-Path $hostsPath)) {
    Write-Host "Hosts file not found at $hostsPath" -ForegroundColor Red
    exit 1
}

$content = [IO.File]::ReadAllText($hostsPath)
$missing = @()

foreach ($entry in $entries) {
    $pattern = '(?im)^\s*' + [Regex]::Escape($entry.Ip) + '\s+' + [Regex]::Escape($entry.Name) + '\s*$'
    if ($content -match $pattern) {
        Write-Host "OK      $($entry.Name) already resolves to $($entry.Ip)" -ForegroundColor Green
    } else {
        $missing += $entry
    }
}

if ($missing.Count -eq 0) {
    Write-Host 'Nothing to change.'
} else {
    $backup = "$hostsPath.bak-mira-" + (Get-Date -Format 'yyyyMMdd-HHmmss')
    Copy-Item -LiteralPath $hostsPath -Destination $backup
    Write-Host "Backup  $backup"

    $block = "`r`n# Mira local development"
    foreach ($entry in $missing) {
        $block += "`r`n$($entry.Ip)`t$($entry.Name)"
        Write-Host "Added   $($entry.Name)" -ForegroundColor Green
    }

    [IO.File]::AppendAllText($hostsPath, $block + "`r`n", (New-Object System.Text.UTF8Encoding($false)))
}

ipconfig /flushdns | Out-Null
Write-Host ''
Write-Host 'Done. Make sure Apache/Nginx is running and the vhosts point at public/.' -ForegroundColor Cyan
Write-Host 'Site:  http://mira.localhost'
Write-Host 'Admin: http://admin.mira.localhost'

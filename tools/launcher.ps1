param([Parameter(Mandatory = $true)][string]$Url)

$ErrorActionPreference = 'Stop'

function Write-LauncherLog([string]$Message) {
    try {
        $log = Join-Path $env:TEMP 'site-hub-launcher.log'
        $line = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss') + ' ' + $Message
        Add-Content -LiteralPath $log -Value $line -Encoding UTF8
    } catch {
        # ignore log failures
    }
}

Write-LauncherLog "received: $Url"

# Windows ShellExecute 会把 sitehub://open?... 规范化成 sitehub://open/?...
$prefix = 'sitehub://open?path='
$prefixSlash = 'sitehub://open/?path='
if ($Url.StartsWith($prefix, [System.StringComparison]::OrdinalIgnoreCase)) {
    $encoded = $Url.Substring($prefix.Length)
} elseif ($Url.StartsWith($prefixSlash, [System.StringComparison]::OrdinalIgnoreCase)) {
    $encoded = $Url.Substring($prefixSlash.Length)
} else {
    Write-LauncherLog 'invalid protocol url'
    exit 1
}
try {
    $target = [System.Uri]::UnescapeDataString($encoded)
} catch {
    Write-LauncherLog 'decode failed'
    exit 1
}

if ([string]::IsNullOrWhiteSpace($target)) {
    Write-LauncherLog 'empty target'
    exit 1
}

if (-not (Test-Path -LiteralPath $target -PathType Leaf)) {
    Write-LauncherLog "not found: $target"
    exit 1
}

try {
    Start-Process -FilePath $target
    Write-LauncherLog "started: $target"
} catch {
    Write-LauncherLog ('start failed: ' + $_.Exception.Message)
    exit 1
}

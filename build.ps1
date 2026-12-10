# Build a release tarball for the GLPI plugin catalog.
# Output: dist/glpi-container-<VERSION>.tar.bz2

[CmdletBinding()]
param(
    [string]$Version
)

$ErrorActionPreference = 'Stop'

if (-not $Version) {
    $setup = Get-Content "$PSScriptRoot\setup.php" -Raw
    if ($setup -match "PLUGIN_CONTAINER_VERSION',\s*'([^']+)'") {
        $Version = $Matches[1]
    } else {
        throw "Could not read PLUGIN_CONTAINER_VERSION from setup.php"
    }
}

Write-Host "Building container $Version"

$plugin = 'container'
$work   = Join-Path $PSScriptRoot '.build'
$stage  = Join-Path $work $plugin
$dist   = Join-Path $PSScriptRoot 'dist'
$out    = Join-Path $dist "glpi-$plugin-$Version.tar.bz2"

$ignoreFile = Join-Path $PSScriptRoot '.glpiignore'
$ignore = @()
if (Test-Path $ignoreFile) {
    $ignore = Get-Content $ignoreFile | Where-Object {
        $_ -and -not $_.StartsWith('#')
    }
}

if (Test-Path $work) {
    Remove-Item -Recurse -Force $work
}
New-Item -ItemType Directory -Path $stage | Out-Null
New-Item -ItemType Directory -Path $dist -Force | Out-Null

$xd = @($work, $dist)
$xf = @()
foreach ($pattern in $ignore) {
    if ($pattern -match '[\\/]') {
        $xd += $pattern.TrimEnd('/').Replace('/', '\')
    } elseif ($pattern -like '*.*' -or $pattern -like '*?*') {
        $xf += $pattern
    } else {
        $xd += $pattern
        $xf += $pattern
    }
}

$robocopy_args = @(
    $PSScriptRoot, $stage, '/E', '/NFL', '/NDL', '/NJH', '/NJS', '/NP'
) + (@('/XD') + $xd) + (@('/XF') + $xf)

& robocopy @robocopy_args | Out-Null
if ($LASTEXITCODE -ge 8) {
    throw "robocopy failed with code $LASTEXITCODE"
}

Push-Location $work
try {
    & tar -cjf $out $plugin
    if ($LASTEXITCODE -ne 0) {
        throw "tar failed with code $LASTEXITCODE"
    }
} finally {
    Pop-Location
}

Remove-Item -Recurse -Force $work
Write-Host "Done: $out"

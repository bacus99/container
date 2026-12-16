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

# Pack with GNU tar (Git Bash) so modes are normalised for the marketplace:
# top folder "container/", directories 755, files 644, owner root.
# Windows' bsdtar cannot set modes, so it is not used here.
$bash = Get-Command bash -ErrorAction SilentlyContinue | Select-Object -First 1 -ExpandProperty Source
if (-not $bash) {
    # Not on PATH: derive it from the Git for Windows install (<root>\cmd\git.exe).
    $git = Get-Command git -ErrorAction SilentlyContinue | Select-Object -First 1 -ExpandProperty Source
    if ($git) {
        $root = Split-Path (Split-Path $git)
        $bash = @("$root\usr\bin\bash.exe", "$root\bin\bash.exe") | Where-Object { Test-Path $_ } | Select-Object -First 1
    }
}
if (-not $bash) {
    throw "bash (Git for Windows) is required to build the archive with normalised permissions"
}
$packer = @'
set -e
export PATH="/usr/bin:$PATH"
cd "$1"
find container -type d | LC_ALL=C sort > .dirs
find container -type f | LC_ALL=C sort > .files
common="--force-local --no-recursion --owner=0 --group=0 --numeric-owner"
tar $common --mode=755 -cf .pack.tar -T .dirs
tar $common --mode=644 -rf .pack.tar -T .files
bzip2 -c .pack.tar > "$2"
'@
$script = Join-Path $work 'pack.sh'
[System.IO.File]::WriteAllText($script, ($packer -replace "`r`n", "`n") + "`n", (New-Object System.Text.UTF8Encoding $false))
& $bash $script $work $out
if ($LASTEXITCODE -ne 0) {
    throw "archive packing failed with code $LASTEXITCODE"
}

Remove-Item -Recurse -Force $work
Write-Host "Done: $out"

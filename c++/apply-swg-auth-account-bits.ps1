[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidateScript({ Test-Path $_ })]
    [string]$SwgSource
)

$patchedRoot = Join-Path $PSScriptRoot 'full-files'
$relativeFiles = @(
    'engine\server\application\ConnectionServer\src\shared\ConfigConnectionServer.h',
    'engine\server\application\ConnectionServer\src\shared\ConfigConnectionServer.cpp',
    'engine\server\application\ConnectionServer\src\shared\ClientConnection.cpp'
)

$backupRoot = Join-Path $PSScriptRoot ('account-bits-backups\{0}' -f (Get-Date -Format 'yyyyMMdd-HHmmss'))

foreach ($relativeFile in $relativeFiles) {
    $source = Join-Path $patchedRoot $relativeFile
    $target = Join-Path $SwgSource $relativeFile

    if (-not (Test-Path $source)) {
        throw "Patched source not found: $source"
    }
    if (-not (Test-Path $target)) {
        throw "SWG-Source target not found: $target"
    }

    $backup = Join-Path $backupRoot $relativeFile
    $backupDirectory = Split-Path $backup -Parent
    if (-not (Test-Path $backupDirectory)) {
        New-Item -ItemType Directory -Force -Path $backupDirectory | Out-Null
    }

    Copy-Item -LiteralPath $target -Destination $backup -Force
    Copy-Item -LiteralPath $source -Destination $target -Force
}

Write-Host 'Applied SWG Auth account-bits C++ sources.'
Write-Host "Backups: $backupRoot"

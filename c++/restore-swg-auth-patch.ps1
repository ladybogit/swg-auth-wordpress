[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidateScript({ Test-Path $_ })]
    [string]$SwgSource
)

$originalRoot = Join-Path $PSScriptRoot 'full-files'
$relativeFiles = @(
    'engine\server\application\LoginServer\src\shared\ClientConnection.cpp',
    'engine\server\application\LoginServer\src\shared\ClientConnection.h',
    'engine\server\application\LoginServer\src\shared\LoginServer.cpp',
    'engine\server\application\LoginServer\src\shared\LoginServer.h',
    'engine\server\application\ConnectionServer\src\shared\ClientConnection.cpp',
    'engine\server\application\ConnectionServer\src\shared\ClientConnection.h',
    'engine\server\application\ConnectionServer\src\shared\ConnectionServer.cpp',
    'engine\server\application\ConnectionServer\src\shared\ConnectionServer.h'
)

$backupRoot = Join-Path $PSScriptRoot ('rollback-backups\{0}' -f (Get-Date -Format 'yyyyMMdd-HHmmss'))

foreach ($relativeFile in $relativeFiles) {
    $source = Join-Path $originalRoot $relativeFile
    $target = Join-Path $SwgSource $relativeFile

    if (-not (Test-Path $source)) {
        throw "Original source not found: $source"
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

Write-Host "Restored original pinned SWG-Source C++ files."
Write-Host "Modified-file backups: $backupRoot"

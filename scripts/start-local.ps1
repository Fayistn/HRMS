[CmdletBinding()]
param(
    [string] $HostAddress = '127.0.0.1',
    [ValidateRange(1, 65535)]
    [int] $Port = 8000
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$uploadTemp = Join-Path $projectRoot 'storage\app\tmp'
$herdPhp = Join-Path $env:USERPROFILE '.config\herd\bin\php83\php.exe'

$phpBinary = if ($env:HRMS_PHP_BINARY) {
    $env:HRMS_PHP_BINARY
} elseif (Test-Path -LiteralPath $herdPhp) {
    $herdPhp
} else {
    (Get-Command php -ErrorAction Stop).Source
}

New-Item -ItemType Directory -Path $uploadTemp -Force | Out-Null

if (-not (Test-Path -LiteralPath $uploadTemp -PathType Container)) {
    throw "Unable to create the upload temporary directory: $uploadTemp"
}

Set-Location -LiteralPath (Join-Path $projectRoot 'public')

& $phpBinary `
    -d "upload_tmp_dir=$uploadTemp" `
    -d 'upload_max_filesize=64M' `
    -d 'post_max_size=64M' `
    -S "${HostAddress}:$Port" `
    (Join-Path $projectRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php')

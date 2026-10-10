[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string] $Database,

    [string] $DatabaseHost = '127.0.0.1',

    [int] $Port = 3306,

    [string] $Username = 'root',

    [string] $OutputDirectory = 'storage/backups',

    [switch] $PromptForPassword
)

$ErrorActionPreference = 'Stop'

$mySqlDumpPath = $null
$mySqlDumpCommand = Get-Command mysqldump.exe -ErrorAction SilentlyContinue
if ($mySqlDumpCommand) {
    $mySqlDumpPath = $mySqlDumpCommand.Source
}
if (-not $mySqlDumpPath -and (Test-Path 'C:\xampp\mysql\bin\mysqldump.exe')) {
    $mySqlDumpPath = 'C:\xampp\mysql\bin\mysqldump.exe'
}

if (-not $mySqlDumpPath) {
    throw 'mysqldump was not found. Install the MySQL client tools or add them to PATH.'
}

New-Item -ItemType Directory -Force -Path $OutputDirectory | Out-Null
$timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupPath = Join-Path $OutputDirectory "${Database}-before-country-pricing-${timestamp}.sql"

$arguments = @(
    "--host=$DatabaseHost",
    "--port=$Port",
    "--user=$Username",
    '--single-transaction',
    '--routines',
    '--events',
    '--triggers',
    '--default-character-set=utf8mb4'
)

if ($PromptForPassword) {
    $arguments += '--password'
}

$arguments += $Database

& $mySqlDumpPath @arguments | Out-File -FilePath $backupPath -Encoding utf8
if ($LASTEXITCODE -ne 0 -or -not (Test-Path $backupPath) -or (Get-Item $backupPath).Length -eq 0) {
    Remove-Item -LiteralPath $backupPath -Force -ErrorAction SilentlyContinue
    throw 'Landlord backup failed; no migration was run.'
}

Write-Host "Backup created: $backupPath"

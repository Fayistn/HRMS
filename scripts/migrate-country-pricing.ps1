[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string] $Database,

    [string] $DatabaseHost = '127.0.0.1',

    [int] $Port = 3306,

    [string] $Username = 'root',

    [string] $BackupDirectory = 'storage/backups',

    [switch] $PromptForPassword
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot

& (Join-Path $PSScriptRoot 'backup-landlord-before-country-pricing.ps1') `
    -Database $Database `
    -DatabaseHost $DatabaseHost `
    -Port $Port `
    -Username $Username `
    -OutputDirectory $BackupDirectory `
    -PromptForPassword:$PromptForPassword

$env:PATH = 'C:\Users\DELL\.config\herd\bin;' + $env:PATH
Push-Location $projectRoot
try {
    php artisan migrate --database=landlord --path=database/migrations/landlord --force
    if ($LASTEXITCODE -ne 0) {
        throw 'Landlord migration failed after the backup completed. Review the output before retrying.'
    }
} finally {
    Pop-Location
}

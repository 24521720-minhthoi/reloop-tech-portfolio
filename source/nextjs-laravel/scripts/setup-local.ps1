param([string]$PhpExecutable = 'C:\wamp64\bin\php\php8.4.15\php.exe')
$ErrorActionPreference = 'Stop'
$projectPath = Split-Path -Parent $PSScriptRoot
Push-Location -LiteralPath $projectPath
try {
    if (-not (Test-Path -LiteralPath $PhpExecutable)) { $PhpExecutable = (Get-Command php -ErrorAction Stop).Source }
    if (-not (Test-Path -LiteralPath 'vendor\autoload.php')) { throw 'Install Composer dependencies before running setup-local.ps1.' }
    $createdEnvironment = -not (Test-Path -LiteralPath '.env')
    if ($createdEnvironment) {
        $content = [IO.File]::ReadAllText((Join-Path $projectPath '.env.example'))
        $appKey = 'base64:' + [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
        $content = $content.Replace('APP_KEY=', ('APP_KEY=' + $appKey)).Replace('DB_CONNECTION=mysql','DB_CONNECTION=sqlite').Replace('DB_DATABASE=reloop_tech','DB_DATABASE=database/reloop-local.sqlite')
        [IO.File]::WriteAllText((Join-Path $projectPath '.env'),$content,[Text.UTF8Encoding]::new($false))
        if (-not (Test-Path -LiteralPath 'database\reloop-local.sqlite')) { [IO.File]::WriteAllBytes((Join-Path $projectPath 'database\reloop-local.sqlite'),[byte[]]::new(0)) }
    }
    $env:XDEBUG_MODE = 'off'
    & $PhpExecutable artisan migrate --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'Database migration failed.' }
    if ($createdEnvironment) {
        & $PhpExecutable artisan db:seed --class=InitMasterDataSeeder --no-interaction
        if ($LASTEXITCODE -ne 0) { throw 'Local master-data seeding failed.' }
        & $PhpExecutable artisan db:seed --class=DemoProductSeeder --no-interaction
        if ($LASTEXITCODE -ne 0) { throw 'Local product seeding failed.' }
    }
    Write-Output 'Local Laravel database is ready. Start PHP on port 8000 and Next.js on port 3000. Existing environment settings were preserved.'
} finally { Pop-Location }

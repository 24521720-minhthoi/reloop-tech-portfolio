$ErrorActionPreference = 'Stop'
$workspacePath = Split-Path -Parent $PSScriptRoot
Push-Location -LiteralPath $workspacePath
try {
    if (!(Test-Path -LiteralPath (Join-Path $workspacePath 'vendor/autoload.php'))) {
        throw 'Run composer install in the project before syncing Docker dependencies.'
    }

    # docker cp reads files natively on Windows and streams them as an archive.
    # This avoids a slow Linux-to-Windows filesystem call for each vendor file.
    docker compose stop app
    if ($LASTEXITCODE -ne 0) { throw 'Could not stop the PHP app.' }
    docker compose create app
    if ($LASTEXITCODE -ne 0) { throw 'Could not create the PHP app container.' }
    docker cp './vendor/.' 'reloop_app:/var/www/html/vendor/'
    if ($LASTEXITCODE -ne 0) { throw 'Could not copy Composer dependencies.' }

    $markerScript = @'
set -eu
cat /var/www/html/composer.lock /var/www/host-vendor/composer/installed.php /var/www/host-vendor/composer/autoload_classmap.php | sha256sum | cut -d ' ' -f 1 > /var/www/html/vendor/.reloop-host-fingerprint
'@
    $markerScript = $markerScript.Replace("`r", '')
    docker compose run --rm -T --no-deps --entrypoint sh app -c $markerScript
    if ($LASTEXITCODE -ne 0) { throw 'Could not record dependency synchronization.' }
    docker compose up -d --no-deps app
    if ($LASTEXITCODE -ne 0) { throw 'Could not start the PHP app.' }
    # Nginx must resolve the PHP container again if Compose recreated it.
    docker compose restart web
    if ($LASTEXITCODE -ne 0) { throw 'Could not restart Nginx.' }
    Write-Host 'Docker Composer dependencies are synchronized; PHP and Nginx are running.'
} finally {
    Pop-Location
}

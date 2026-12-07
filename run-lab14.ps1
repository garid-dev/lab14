$ErrorActionPreference = 'Stop'

$php = if ([string]::IsNullOrWhiteSpace($env:PHP_BINARY)) {
    Get-Command php -ErrorAction SilentlyContinue
} else {
    Get-Command $env:PHP_BINARY -ErrorAction SilentlyContinue
}
if ($null -eq $php) {
    Write-Host 'PHP 8.1+ with mbstring was not found. Add PHP to PATH or set PHP_BINARY.' -ForegroundColor Red
    exit 1
}

& $php.Source -r "if (PHP_VERSION_ID < 80100 || !extension_loaded('mbstring')) { fwrite(STDERR, 'PHP 8.1+ and mbstring are required.' . PHP_EOL); exit(1); }"
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

Write-Host 'Lab 14 gallery: http://127.0.0.1:8000/'
& $php.Source -S 127.0.0.1:8000 -t (Join-Path $PSScriptRoot 'public') (Join-Path $PSScriptRoot 'public\router.php')
exit $LASTEXITCODE

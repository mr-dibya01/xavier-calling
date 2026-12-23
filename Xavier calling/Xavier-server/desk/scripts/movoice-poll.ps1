# Local testing only. Never runs the WhatsApp queue or campaign jobs.
Push-Location (Join-Path $PSScriptRoot '..')
try {
    while ($true) {
        $started = [DateTime]::UtcNow
        php artisan movoice:poll --scheduled
        $elapsed = ([DateTime]::UtcNow - $started).TotalSeconds
        Start-Sleep -Seconds ([Math]::Max(1, [Math]::Ceiling(90 - $elapsed)))
    }
} finally {
    Pop-Location
}

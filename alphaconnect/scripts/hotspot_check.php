<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
// Bootstrap the console kernel so Eloquent and config are available
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

try {
    $themes = \App\Models\HotspotTheme::count();
    $sites = \App\Models\HotspotSite::count();
    echo "themes={$themes}\n";
    echo "sites={$sites}\n";
} catch (Throwable $e) {
    echo "ERROR: " . get_class($e) . " - " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}

// Try rendering the blade views to detect view/runtime errors
try {
    $themesPaginator = \App\Models\HotspotTheme::paginate(2);
    $renderedThemes = view('hotspot.themes.index', ['themes' => $themesPaginator])->render();
    file_put_contents(__DIR__ . '/hotspot_themes_render.html', $renderedThemes);
    echo "Rendered themes view to scripts/hotspot_themes_render.html\n";

    $sitesPaginator = \App\Models\HotspotSite::paginate(2);
    $renderedSites = view('hotspot.sites.index', ['sites' => $sitesPaginator])->render();
    file_put_contents(__DIR__ . '/hotspot_sites_render.html', $renderedSites);
    echo "Rendered sites view to scripts/hotspot_sites_render.html\n";
} catch (Throwable $e) {
    echo "RENDER ERROR: " . get_class($e) . " - " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}

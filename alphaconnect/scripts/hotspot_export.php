<?php
// Render hotspot theme templates to static HTML files under public/hotspot/{theme_slug}/

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\HotspotTheme;
use Illuminate\Support\Facades\View;

echo "Exporting hotspot theme templates...\n";

$themes = HotspotTheme::with('packages')->get();
foreach ($themes as $theme) {
    $template = $theme->template ?? 'aurora';
    $slug = $theme->slug;
    $outDir = __DIR__ . "/../public/hotspot/{$slug}";
    if (!is_dir($outDir)) mkdir($outDir, 0755, true);

    try {
        $packages = $theme->packages()->limit(8)->get();
        $contactPhone = $theme->config['contact_phone'] ?? null;
        $html = View::make("hotspot.templates.{$template}", [
            'theme' => $theme,
            'packages' => $packages,
            'contact_phone' => $contactPhone,
        ])->render();

        foreach (['login','status','rlogin','flogin','rstatus','fstatus','logout'] as $name) {
            file_put_contents("{$outDir}/{$name}.html", $html);
            echo "Wrote {$outDir}/{$name}.html\n";
        }
    } catch (\Throwable $e) {
        echo "Failed to render theme {$slug}: " . $e->getMessage() . "\n";
    }
}

echo "Export complete.\n";

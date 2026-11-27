<?php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$apiKey = config('services.gemini.api_key');
$ca = 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt';
$res = Illuminate\Support\Facades\Http::withOptions(['verify' => $ca])
    ->get('https://generativelanguage.googleapis.com/v1beta/models?key=' . urlencode($apiKey));

if ($res->successful()) {
    $models = $res->json('models', []);
    echo "Found " . count($models) . " models:\n";
    foreach ($models as $m) {
        $name = $m['name'] ?? '';
        $supported = $m['supportedGenerationMethods'] ?? [];
        if (in_array('generateContent', $supported)) {
            echo " - " . str_replace('models/', '', $name) . "\n";
        }
    }
} else {
    echo "Error: " . $res->status() . " " . $res->body() . "\n";
}


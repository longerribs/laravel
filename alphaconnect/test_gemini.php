<?php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$apiKey = config('services.gemini.api_key');
echo "API Key prefix: " . substr($apiKey, 0, 10) . "...\n";
$preferred = config('services.gemini.model');
echo "Preferred model: " . $preferred . "\n";

$testModels = [$preferred, 'gemini-1.5-flash', 'gemini-2.0-flash', 'gemini-1.5-flash-8b', 'gemini-2.5-flash'];
foreach ($testModels as $model) {
    echo "\n--- Testing model: {$model} ---\n";
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . urlencode($apiKey);
    $caBundle = env('GEMINI_CA_BUNDLE', env('MPESA_CA_BUNDLE', 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt'));
    $response = Illuminate\Support\Facades\Http::withOptions([
        'verify' => file_exists($caBundle) ? $caBundle : true,
    ])->timeout(10)->post($url, [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => 'Hello, respond with Pong.'],
                        ],
                    ],
                ],
            ]);
    echo "Status: " . $response->status() . "\n";
    echo "Body: " . $response->body() . "\n";
    if ($response->successful()) {
        break;
    }
}
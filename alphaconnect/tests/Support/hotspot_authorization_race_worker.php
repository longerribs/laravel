<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Exceptions\HotspotAuthorizationDenied;
use App\Services\Hotspot\HotspotRadiusAuthorizationService;
use App\Services\Hotspot\RadiusActiveSessionLookup;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Console\Kernel;

$username = $argv[1] ?? '';
$nasIp = $argv[2] ?? '';
$barrier = $argv[3] ?? '';
$readyPath = $argv[4] ?? '';

if ($username === '' || $nasIp === '' || $barrier === '' || $readyPath === '') {
    exit(2);
}

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->instance(RadiusActiveSessionLookup::class, new class extends RadiusActiveSessionLookup
{
    public function hasUnreconciledSession(
        string $username,
        string $nasIp,
        ?CarbonInterface $accessStartedAt,
        int $hotspotAccessId
    ): bool {
        return false;
    }
});

file_put_contents($readyPath, 'ready');
$deadline = microtime(true) + 10;
while (! file_exists($barrier) && microtime(true) < $deadline) {
    usleep(10000);
}
if (! file_exists($barrier)) {
    exit(3);
}

try {
    $result = $app->make(HotspotRadiusAuthorizationService::class)->authorize($username, $nasIp);
    echo json_encode(['decision' => $result['decision']], JSON_THROW_ON_ERROR);
} catch (HotspotAuthorizationDenied) {
    echo json_encode(['decision' => 'reject'], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    echo json_encode(['decision' => 'error'], JSON_THROW_ON_ERROR);
}

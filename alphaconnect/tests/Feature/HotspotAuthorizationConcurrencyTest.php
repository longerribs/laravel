<?php

namespace Tests\Feature;

use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Router;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class HotspotAuthorizationConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private HotspotAccess $access;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hotspot.radius_authorization_token' => 'isolated-test-token',
            'database.connections.mysql_race' => config('database.connections.mysql'),
        ]);
        DB::purge('mysql_race');

        $this->tenant = new Tenant([
            'uuid' => (string) Str::uuid(),
            'name' => 'Concurrent Authorization Test',
            'slug' => 'concurrent-auth-'.Str::lower(Str::random(10)),
            'status' => 'active',
        ]);
        $this->tenant->setConnection('mysql_race');
        $this->tenant->save();

        $router = new Router([
            'tenant_id' => $this->tenant->id,
            'name' => 'Concurrent Test NAS',
            'nas_ip' => '198.51.100.45',
            'management_ip' => '198.51.100.45',
            'status' => 'online',
        ]);
        $router->setConnection('mysql_race');
        $router->save();

        $site = new HotspotSite([
            'tenant_id' => $this->tenant->id,
            'router_id' => $router->id,
            'site_code' => 'RACE-'.Str::upper(Str::random(8)),
            'name' => 'Concurrent Test Site',
            'status' => 'active',
        ]);
        $site->setConnection('mysql_race');
        $site->save();

        $this->access = new HotspotAccess([
            'tenant_id' => $this->tenant->id,
            'site_id' => $site->id,
            'router_id' => $router->id,
            'username' => 'pending-race-user',
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'status' => 'active',
            'starts_at' => now()->subMinute(),
            'quota_seconds' => 3600,
            'used_seconds' => 0,
            'validity_seconds' => 86400,
            'valid_until' => now()->addDay(),
            'data_limit_mb' => null,
            'shared_users' => 1,
        ]);
        $this->access->setConnection('mysql_race');
        $this->access->save();
        $this->access->username = 'hotspot_access_'.$this->access->id;
        $this->access->save();
    }

    protected function tearDown(): void
    {
        if (isset($this->access)) {
            HotspotAccess::on('mysql_race')->whereKey($this->access->id)->delete();
        }
        if (isset($this->tenant)) {
            Tenant::on('mysql_race')->whereKey($this->tenant->id)->delete();
        }

        parent::tearDown();
    }

    public function test_two_concurrent_requests_allow_only_one_reservation(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hotspot-auth-'.Str::uuid();
        mkdir($directory);

        $barrier = $directory.DIRECTORY_SEPARATOR.'start';
        $readyPaths = [
            $directory.DIRECTORY_SEPARATOR.'ready-a',
            $directory.DIRECTORY_SEPARATOR.'ready-b',
        ];
        $processes = [];

        try {
            foreach ($readyPaths as $readyPath) {
                $process = new Process([
                    PHP_BINARY,
                    base_path('tests/Support/hotspot_authorization_race_worker.php'),
                    $this->access->username,
                    '198.51.100.45',
                    $barrier,
                    $readyPath,
                ], base_path());
                $process->setTimeout(20);
                $process->start();
                $processes[] = $process;
            }

            $readyDeadline = microtime(true) + 10;
            while ((! file_exists($readyPaths[0]) || ! file_exists($readyPaths[1]))
                && microtime(true) < $readyDeadline) {
                usleep(10000);
            }
            $this->assertFileExists($readyPaths[0]);
            $this->assertFileExists($readyPaths[1]);
            touch($barrier);

            $decisions = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $decisions[] = json_decode(trim($process->getOutput()), true)['decision'] ?? 'invalid';
            }

            $this->assertSame(1, count(array_filter($decisions, fn ($decision) => $decision === 'accept')));
            $this->assertSame(1, count(array_filter($decisions, fn ($decision) => $decision === 'reject')));
            $this->assertNotNull($this->access->fresh()->authorization_reservation_id);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }
}

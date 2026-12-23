<?php

namespace Tests\Unit\Services;

use App\Models\HotspotSite;
use App\Models\Router;
use App\Services\RouterOs\HotspotSessionService;
use App\Services\RouterOs\RouterOsClientFactory;
use Mockery;
use RouterOS\Client;
use RuntimeException;
use Tests\TestCase;

class HotspotSessionServiceTest extends TestCase
{
    public function test_disconnect_refuses_a_reused_session_id_for_another_username(): void
    {
        $router = new Router(['management_ip' => '198.51.100.50']);
        $site = new HotspotSite;
        $site->setRelation('router', $router);

        $client = Mockery::mock(Client::class);
        $client->shouldReceive('query')->once()->andReturnSelf();
        $client->shouldReceive('read')->once()->andReturn([
            ['.id' => '*A1', 'user' => 'different-account'],
        ]);

        $factory = Mockery::mock(RouterOsClientFactory::class);
        $factory->shouldReceive('make')->once()->with($router)->andReturn($client);

        $service = new HotspotSessionService($factory);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('identity changed');
        $service->disconnect($site, '*A1', 'hotspot_access_42');
    }

    public function test_disconnect_removes_only_the_revalidated_expected_username_session(): void
    {
        $router = new Router(['management_ip' => '198.51.100.50']);
        $site = new HotspotSite;
        $site->setRelation('router', $router);

        $client = Mockery::mock(Client::class);
        $client->shouldReceive('query')->twice()->andReturnSelf();
        $client->shouldReceive('read')->twice()->andReturn(
            [['.id' => '*A2', 'user' => 'hotspot_access_42']],
            []
        );

        $factory = Mockery::mock(RouterOsClientFactory::class);
        $factory->shouldReceive('make')->once()->with($router)->andReturn($client);

        (new HotspotSessionService($factory))->disconnect($site, '*A2', 'hotspot_access_42');
    }
}

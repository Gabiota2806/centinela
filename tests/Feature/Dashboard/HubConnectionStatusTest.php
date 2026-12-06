<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Livewire\Dashboard\HubConnectionStatus;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class HubConnectionStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(HubConnectionStatus::CACHE_KEY);
        config(['centinela.hub.url' => 'http://hub.test']);
    }

    public function test_el_dashboard_no_muestra_la_etiqueta_fija_nodo_edge_activo(): void
    {
        $user = User::factory()->make(['id' => 1]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Nodo Edge Activo')
            ->assertSeeLivewire(HubConnectionStatus::class);
    }

    public function test_muestra_conectado_cuando_el_hub_responde_health_ok(): void
    {
        Http::fake([
            'http://hub.test/health' => Http::response(['status' => 'ok', 'service' => 'centinela-hub-analytics'], 200),
        ]);

        Livewire::test(HubConnectionStatus::class)
            ->assertSet('status', 'checking')
            ->call('checkStatus')
            ->assertSet('status', 'online')
            ->assertSee('Conectado a la red de vigilancia');
    }

    public function test_muestra_modo_sin_conexion_ante_fallo_de_red_del_hub(): void
    {
        Http::fake(static function (): never {
            throw new ConnectionException('Hub inalcanzable');
        });

        Livewire::test(HubConnectionStatus::class)
            ->call('checkStatus')
            ->assertSet('status', 'offline')
            ->assertSee('Sin conexión: el CAPS sigue funcionando normalmente');
    }

    public function test_muestra_modo_sin_conexion_ante_error_http_del_hub(): void
    {
        Http::fake([
            'http://hub.test/health' => Http::response(['status' => 'error'], 503),
        ]);

        Livewire::test(HubConnectionStatus::class)
            ->call('checkStatus')
            ->assertSet('status', 'offline')
            ->assertSee('Sin conexión: el CAPS sigue funcionando normalmente');
    }

    public function test_cachea_el_resultado_de_salud_para_evitar_consultas_repetidas(): void
    {
        Http::fake([
            'http://hub.test/health' => Http::response(['status' => 'ok'], 200),
        ]);

        Livewire::test(HubConnectionStatus::class)
            ->call('checkStatus')
            ->call('checkStatus')
            ->assertSet('status', 'online');

        Http::assertSentCount(1);
    }
}

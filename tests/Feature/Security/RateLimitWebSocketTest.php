<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Events\RateLimitUnlocked;
use App\Jobs\BroadcastRateLimitUnlockedJob;
use App\Models\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RateLimitWebSocketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('auth-login');
        Cache::flush();
    }

    public function test_el_bloqueo_429_encola_notificacion_websocket_diferida_sin_duplicar_y_expone_datos_de_canal(): void
    {
        Queue::fake();

        config([
            'broadcasting.default' => 'reverb',
            'centinela.reverb_client' => [
                'key' => 'centinela-test-key',
                'host' => 'localhost',
                'port' => 8080,
                'scheme' => 'http',
            ],
        ]);

        $user = User::factory()->create([
            'email' => 'ws-bloqueo@centinela.local',
            'password' => 'ClaveValida123!',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/ingresar', [
                'email' => $user->email,
                'password' => "incorrecta-{$i}",
            ])->assertStatus(302);
        }

        $response = $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'incorrecta-6',
        ]);

        $response->assertStatus(429)
            ->assertSee('data-rate-limit-panel', false)
            ->assertSee('data-ws-enabled="true"', false)
            ->assertSee('data-reverb-key="centinela-test-key"', false)
            ->assertDontSee('WebSocket')
            ->assertDontSee('127.0.0.1');

        // Una segunda recarga durante el mismo bloqueo no debe duplicar el job.
        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'incorrecta-7',
        ])->assertStatus(429);

        Queue::assertPushed(BroadcastRateLimitUnlockedJob::class, 1);
        Queue::assertPushed(BroadcastRateLimitUnlockedJob::class, static function (BroadcastRateLimitUnlockedJob $job): bool {
            return strlen($job->channelId) === 24
                && ctype_xdigit($job->channelId)
                && $job->delay !== null
                && str_ends_with($job->redirectUrl, '/ingresar');
        });
    }

    public function test_el_job_emite_el_evento_rate_limit_unlocked_en_el_canal_opaco(): void
    {
        Event::fake([RateLimitUnlocked::class]);

        $job = new BroadcastRateLimitUnlockedJob('abcdef0123456789abcdef01', 'http://localhost:8000/ingresar');
        $job->handle();

        Event::assertDispatched(RateLimitUnlocked::class, function (RateLimitUnlocked $event): bool {
            $channels = $event->broadcastOn();
            $payload = $event->broadcastWith();

            return count($channels) === 1
                && $channels[0] instanceof Channel
                && $channels[0]->name === 'rate-limit.abcdef0123456789abcdef01'
                && $event->broadcastAs() === 'rate-limit.unlocked'
                && $payload['unlocked'] === true
                && $payload['remaining_seconds'] === 0
                && $payload['redirect_url'] === 'http://localhost:8000/ingresar';
        });
    }

    public function test_la_csp_habilita_el_origen_websocket_de_reverb_solo_cuando_esta_activo(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'centinela.reverb_client' => [
                'key' => 'centinela-test-key',
                'host' => 'caps.centinela.local',
                'port' => 443,
                'scheme' => 'https',
            ],
        ]);

        $csp = (string) $this->get('/ingresar')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('wss://caps.centinela.local', $csp);
        $this->assertStringContainsString('https://caps.centinela.local', $csp);
    }
}

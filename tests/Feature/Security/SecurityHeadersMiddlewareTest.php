<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\TestCase;

class SecurityHeadersMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, int}>
     */
    public static function rutasPublicas(): array
    {
        return [
            'inicio' => ['/', 302],
            'login' => ['/ingresar', 200],
            'recuperar contraseña' => ['/recuperar-contrasena', 200],
        ];
    }

    #[DataProvider('rutasPublicas')]
    public function test_rutas_publicas_emiten_cabeceras_de_seguridad_owasp(string $ruta, int $estadoEsperado): void
    {
        $response = $this->get($ruta);

        $response->assertStatus($estadoEsperado);
        $this->assertSecurityHeadersPresent($response);
    }

    public function test_rutas_autenticadas_emiten_cabeceras_de_seguridad_owasp(): void
    {
        $director = User::factory()->director()->create();

        foreach (['/inicio', '/pacientes', '/triage', '/consultas', '/epidemiologia/configuracion'] as $ruta) {
            $response = $this->actingAs($director)->get($ruta);

            $response->assertOk();
            $this->assertSecurityHeadersPresent($response);
        }
    }

    public function test_respuestas_de_error_403_y_404_tambien_incluyen_cabeceras_seguras(): void
    {
        $admission = User::factory()->admission()->create();

        $forbidden = $this->actingAs($admission)->get('/consultas');
        $forbidden->assertForbidden();
        $this->assertSecurityHeadersPresent($forbidden);

        $notFound = $this->get('/ruta-inexistente-hardening-owasp');
        $notFound->assertNotFound();
        $this->assertSecurityHeadersPresent($notFound);
    }

    public function test_hsts_se_omite_en_http_y_se_emite_en_https_o_cuando_esta_forzado(): void
    {
        $httpResponse = $this->get('/ingresar');
        $httpResponse->assertHeaderMissing('Strict-Transport-Security');

        $httpsResponse = $this->get('https://centinela.caps.local/login');
        $httpsResponse->assertHeader(
            'Strict-Transport-Security',
            'max-age=31536000; includeSubDomains',
        );

        config()->set('security.hsts.force', true);
        $forcedResponse = $this->get('/ingresar');
        $forcedResponse->assertHeader(
            'Strict-Transport-Security',
            'max-age=31536000; includeSubDomains',
        );
    }

    public function test_csp_protege_contra_framing_objetos_y_no_expone_vite_hmr_fuera_de_local(): void
    {
        $response = $this->get('/ingresar');
        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString('https://*.tile.openstreetmap.org', $csp);
        $this->assertStringNotContainsString(':5173', $csp);
        $this->assertStringNotContainsString('ws://', $csp);
    }

    public function test_middleware_elimina_cabecera_x_powered_by_de_fingerprinting(): void
    {
        $middleware = new SecurityHeadersMiddleware;
        $request = Request::create('/ingresar', 'GET');

        $response = $middleware->handle($request, static function (): Response {
            return new Response('ok', 200, ['X-Powered-By' => 'PHP/8.5.12']);
        });

        $this->assertFalse($response->headers->has('X-Powered-By'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    /**
     * @param  TestResponse<SymfonyResponse>  $response
     */
    private function assertSecurityHeadersPresent(TestResponse $response): void
    {
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
        $response->assertHeaderMissing('X-Powered-By');

        $permissionsPolicy = (string) $response->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=()', $permissionsPolicy);
        $this->assertStringContainsString('microphone=()', $permissionsPolicy);
        $this->assertStringContainsString('geolocation=(self)', $permissionsPolicy);

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertNotEmpty($csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }
}

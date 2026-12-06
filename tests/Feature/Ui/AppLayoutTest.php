<?php

namespace Tests\Feature\Ui;

use App\Models\User;
use Tests\TestCase;

class AppLayoutTest extends TestCase
{
    private function usuario(): User
    {
        // Usuario en memoria: el layout no necesita persistencia.
        return User::factory()->make(['id' => 1, 'name' => 'Lucía Gómez']);
    }

    public function test_el_layout_muestra_el_nodo_caps_y_el_perfil_activo(): void
    {
        config(['centinela.node_name' => 'CAPS B° San Miguel']);

        $response = $this->actingAs($this->usuario())->get('/dashboard');

        $response->assertOk();
        $response->assertSee('CAPS B° San Miguel');
        $response->assertSee('Lucía Gómez');
    }

    public function test_el_layout_muestra_la_etiqueta_del_rol(): void
    {
        $user = User::factory()->director()->make(['id' => 1]);

        $this->actingAs($user)->get('/dashboard')->assertSee('Dirección de CAPS');
    }

    public function test_el_layout_incluye_la_barra_lateral_colapsable(): void
    {
        $response = $this->actingAs($this->usuario())->get('/dashboard');

        $response->assertSee('data-testid="sidebar"', false);
        $response->assertSee('data-testid="sidebar-collapse"', false);
        $response->assertSee('data-testid="sidebar-open"', false);
    }

    public function test_la_barra_lateral_oculta_items_cuya_ruta_no_existe(): void
    {
        config(['centinela.navigation' => [
            ['label' => 'Inicio', 'route' => 'dashboard', 'icon' => 'home'],
            ['label' => 'Módulo futuro', 'route' => 'modulo.inexistente', 'icon' => 'activity'],
        ]]);

        $response = $this->actingAs($this->usuario())->get('/dashboard');

        $response->assertSee('Inicio');
        $response->assertDontSee('Módulo futuro');
    }

    public function test_el_layout_no_muestra_el_logo_de_laravel(): void
    {
        $response = $this->actingAs($this->usuario())->get('/dashboard');

        $response->assertDontSee('M305.8 81.125', false);
    }

    public function test_el_sidebar_no_duplica_mi_perfil_ni_cerrar_sesion_y_tiene_control_en_el_borde_con_modo_inteligente(): void
    {
        $html = $this->actingAs($this->usuario())->get('/dashboard')->assertOk()->getContent();

        $this->assertSame(1, substr_count((string) $html, 'Mi perfil'));
        $this->assertSame(1, substr_count((string) $html, 'Cerrar sesión'));

        preg_match('/<aside[^>]*data-testid="sidebar"[^>]*>.*?<\/aside>/s', (string) $html, $matches);
        $this->assertNotEmpty($matches);
        $sidebarHtml = $matches[0];

        $this->assertStringNotContainsString('Mi perfil', $sidebarHtml);
        $this->assertStringNotContainsString('Cerrar sesión', $sidebarHtml);
        $this->assertStringContainsString('data-testid="sidebar-collapse"', $sidebarHtml);
        $this->assertStringContainsString('-end-3.5', $sidebarHtml);
        $this->assertStringContainsString('cycleSidebarMode()', $sidebarHtml);
        $this->assertStringContainsString("sidebarMode === 'smart'", $sidebarHtml);
        $this->assertStringContainsString('x-on:mouseenter', $sidebarHtml);
        $this->assertStringContainsString('x-on:mouseleave', $sidebarHtml);
    }

    public function test_el_layout_incluye_titulo_dinamico_y_pack_completo_de_favicons(): void
    {
        $response = $this->actingAs($this->usuario())->get('/dashboard');

        $response->assertOk();
        $response->assertSee('<title>Inicio · Centinela</title>', false);
        $response->assertSee('favicon.svg', false);
        $response->assertSee('favicon.ico', false);
        $response->assertSee('apple-touch-icon.png', false);
        $response->assertSee('site.webmanifest', false);
        $response->assertSee('name="theme-color" content="#0B4F55"', false);

        foreach (['favicon.svg', 'favicon.ico', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png', 'site.webmanifest'] as $asset) {
            $path = public_path($asset);
            $this->assertFileExists($path);
            $this->assertGreaterThan(0, filesize($path), "El archivo public/{$asset} no puede estar vacío.");
        }
    }
}

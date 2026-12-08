<?php

declare(strict_types=1);

namespace Tests\Feature\Docs;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * CEN-70: los entregables de documentación (auditoría, manual e informe final)
 * no pueden apuntar a imágenes o archivos inexistentes, y el manual no debe
 * arrastrar capturas huérfanas que nadie referencia.
 */
class DocumentationIntegrityTest extends TestCase
{
    private const DIRECTORIOS = [
        'docs/compliance',
        'docs/manuals',
        'docs/thesis',
        'docs/security',
        'docs/sustainability',
        'docs/deploy',
        'docs/defense',
    ];

    /**
     * @var list<string>
     */
    private const ARCHIVOS_RAIZ_DOCS = [
        'docs/README.md',
        'docs/database_dictionary.md',
        'docs/changelog.md',
        'docs/specs/global_spec.md',
        'docs/specs/auth/spec.md',
        'docs/specs/pacientes/spec.md',
        'docs/specs/triage/spec.md',
        'docs/specs/geo/spec.md',
    ];

    /**
     * @var list<string>
     */
    private const DOCUMENTOS_VERSIONADOS = [
        'docs/manuals/manual_operativo_caps.md',
        'docs/thesis/informe_final_tfi.md',
        'docs/compliance/ley_25326_audit.md',
        'docs/security/owasp_audit.md',
        'docs/sustainability/green_software_report.md',
        'docs/database_dictionary.md',
        'docs/deploy/vps_playbook.md',
        'docs/defense/demo_script.md',
        'docs/changelog.md',
    ];

    /**
     * @return array<string, array{string}>
     */
    public static function documentos(): array
    {
        $casos = [];

        foreach (self::ARCHIVOS_RAIZ_DOCS as $archivoRaiz) {
            $ruta = dirname(__DIR__, 3).'/'.$archivoRaiz;
            if (is_file($ruta)) {
                $casos[$archivoRaiz] = [$ruta];
            }
        }

        foreach (self::DIRECTORIOS as $directorio) {
            $ruta = dirname(__DIR__, 3).'/'.$directorio;
            if (! is_dir($ruta)) {
                continue;
            }
            foreach (Finder::create()->files()->in($ruta)->name('*.md') as $archivo) {
                $casos[$directorio.'/'.$archivo->getRelativePathname()] = [$archivo->getRealPath()];
            }
        }

        return $casos;
    }

    /**
     * @return list<string>
     */
    private function enlacesLocales(string $markdown): array
    {
        preg_match_all('/!?\[[^\]]*\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $markdown, $coincidencias);

        return array_values(array_filter(
            array_map(fn (string $destino) => explode('#', $destino, 2)[0], $coincidencias[1]),
            fn (string $destino) => $destino !== '' && ! preg_match('#^[a-z]+://|^mailto:#i', $destino),
        ));
    }

    #[DataProvider('documentos')]
    public function test_cada_enlace_e_imagen_local_existe(string $archivo): void
    {
        $this->assertFileIsReadable($archivo);

        foreach ($this->enlacesLocales((string) file_get_contents($archivo)) as $destino) {
            $this->assertFileExists(
                dirname($archivo).'/'.rawurldecode($destino),
                basename($archivo)." referencia «{$destino}», que no existe",
            );
        }
    }

    public function test_existen_los_tres_entregables_de_documentacion(): void
    {
        $this->assertFileExists(base_path('docs/compliance/ley_25326_audit.md'));
        $this->assertFileExists(base_path('docs/manuals/manual_operativo_caps.md'));
        $this->assertFileExists(base_path('docs/thesis/informe_final_tfi.md'));
    }

    public function test_el_informe_sigue_la_estructura_de_la_plantilla_de_la_catedra(): void
    {
        $informe = (string) file_get_contents(base_path('docs/thesis/informe_final_tfi.md'));

        $secciones = [
            'Resumen y Palabras Clave', 'Introducción', 'Planteo del Problema y Justificación',
            'Objetivos y Alcance', 'Marco Teórico', 'Metodología y Planificación', 'Desarrollo',
            'Resultados y Pruebas', 'Conclusiones y Trabajos Futuros', 'Bibliografía', 'Anexos',
        ];

        foreach ($secciones as $numero => $titulo) {
            $this->assertMatchesRegularExpression(
                '/^## '.($numero + 1).'\. '.preg_quote($titulo, '/').'/m',
                $informe,
                'Falta la sección '.($numero + 1).". {$titulo}",
            );
        }

        // El resumen no supera las 300 palabras que pide la plantilla.
        preg_match('/^## 1\. Resumen y Palabras Clave\n(.*?)\n\*\*Palabras clave:\*\*/sm', $informe, $resumen);
        $this->assertNotEmpty($resumen, 'No se encontró el resumen');
        $this->assertLessThanOrEqual(300, str_word_count(strip_tags($resumen[1]), 0, 'áéíóúñüÁÉÍÓÚÑÜ°'));
    }

    public function test_el_manual_cubre_los_cuatro_roles_del_caps(): void
    {
        $manual = (string) file_get_contents(base_path('docs/manuals/manual_operativo_caps.md'));

        foreach (['Mesa de entrada', 'Enfermería', 'Médico de guardia', 'Dirección'] as $rol) {
            $this->assertMatchesRegularExpression('/^## \d+\. '.preg_quote($rol, '/').'/m', $manual, "Falta la sección de {$rol}");
        }
    }

    public function test_todas_las_capturas_del_manual_estan_referenciadas(): void
    {
        $manual = (string) file_get_contents(base_path('docs/manuals/manual_operativo_caps.md'));
        $referenciadas = $this->enlacesLocales($manual);

        $capturas = iterator_to_array(Finder::create()->files()->in(base_path('docs/manuals/img'))->name('*.png'), false);
        $this->assertNotEmpty($capturas);

        foreach ($capturas as $captura) {
            $this->assertContains('img/'.$captura->getFilename(), $referenciadas, "La captura {$captura->getFilename()} no se usa en el manual");
        }
    }

    public function test_existe_el_portal_centinela_docs_con_versiones_y_enlaces_validos(): void
    {
        $portalRuta = base_path('docs/README.md');
        $this->assertFileExists($portalRuta);

        $contenido = (string) file_get_contents($portalRuta);
        $this->assertStringContainsString('Centinela Docs', $contenido);
        $this->assertStringContainsString('v1.0.0', $contenido);
        $this->assertStringContainsString('v1.1.0', $contenido);
        $this->assertStringContainsString('thesis/informe_final_tfi.md', $contenido);
        $this->assertStringContainsString('manuals/manual_operativo_caps.md', $contenido);
        $this->assertStringContainsString('compliance/ley_25326_audit.md', $contenido);
    }

    public function test_los_documentos_principales_incluyen_tabla_de_control_de_versiones(): void
    {
        foreach (self::DOCUMENTOS_VERSIONADOS as $rutaRelativa) {
            $contenido = (string) file_get_contents(base_path($rutaRelativa));

            $this->assertMatchesRegularExpression(
                '/Control de versiones|\|\s*Versión(?:\s+Doc)?\s*\|/iu',
                $contenido,
                "{$rutaRelativa} debe incluir una tabla de control de versiones al inicio.",
            );
            $this->assertStringContainsString('v1.0.0', $contenido, "{$rutaRelativa} debe conservar referencia histórica a v1.0.0.");
            $this->assertStringContainsString('v1.1.0', $contenido, "{$rutaRelativa} debe registrar la versión vigente v1.1.0.");
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Geo;

use App\Models\Patient;
use App\Models\User;
use Database\Seeders\HealthCenterSeeder;
use Database\Seeders\NeighborhoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthCentersApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_sin_sesion_recibe_401_json(): void
    {
        $this->getJson('/api/v1/geo/health-centers')
            ->assertUnauthorized()
            ->assertJsonPath('status', 401);
    }

    public function test_control_de_acceso_por_rol_permite_solo_roles_epidemiologicos(): void
    {
        $this->seed([NeighborhoodSeeder::class, HealthCenterSeeder::class]);

        $admission = User::factory()->admission()->create();
        $admin = User::factory()->admin()->create();
        $director = User::factory()->director()->create();
        $doctor = User::factory()->doctor()->create();
        $nurse = User::factory()->triageNurse()->create();

        $this->actingAs($admission)->getJson('/api/v1/geo/health-centers')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/geo/health-centers')->assertForbidden();

        foreach ([$director, $doctor, $nurse] as $authorized) {
            $this->actingAs($authorized)
                ->getJson('/api/v1/geo/health-centers')
                ->assertOk()
                ->assertJsonPath('type', 'FeatureCollection')
                ->assertJsonCount(count(HealthCenterSeeder::centers()), 'features');
        }
    }

    public function test_devuelve_geojson_de_caps_destaca_el_nodo_local_en_una_consulta_y_sin_pii(): void
    {
        config()->set('centinela.caps_code', 'CAPS-CODDA-01');
        $this->seed([NeighborhoodSeeder::class, HealthCenterSeeder::class]);

        Patient::factory()->create([
            'dni' => '41234567',
            'first_name' => 'Paciente',
            'last_name' => 'Confidencial',
            'phone' => '3704-998877',
            'address' => 'Calle Secreta 999',
        ]);

        $director = User::factory()->director()->create();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($director)
            ->getJson('/api/v1/geo/health-centers')
            ->assertOk()
            ->assertJsonStructure([
                'type',
                'features' => [
                    '*' => [
                        'type',
                        'id',
                        'geometry' => ['type', 'coordinates'],
                        'properties' => [
                            'id',
                            'code',
                            'name',
                            'address',
                            'neighborhood_id',
                            'neighborhood_name',
                            'latitude',
                            'longitude',
                            'is_local_node',
                        ],
                    ],
                ],
            ]);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $spatialQueries = array_values(array_filter(
            $queries,
            static fn (array $entry): bool => str_contains($entry['query'], 'health_centers'),
        ));
        $this->assertCount(1, $spatialQueries, 'El endpoint de CAPS debe resolverse en una única consulta PostGIS.');

        $features = collect($response->json('features'));
        $localNodes = $features->filter(fn (array $f): bool => ($f['properties']['is_local_node'] ?? false) === true);

        $this->assertCount(1, $localNodes);
        $this->assertSame('CAPS-CODDA-01', $localNodes->first()['properties']['code']);
        $this->assertSame('Point', $localNodes->first()['geometry']['type']);
        $this->assertSame('Liborsi', $localNodes->first()['properties']['neighborhood_name']);

        // Verificar que cada CAPS sembrado caiga dentro de su polígono barrial PostGIS
        $outside = DB::select(
            'SELECT hc.code, n.name
             FROM health_centers hc
             JOIN neighborhoods n ON n.id = hc.neighborhood_id
             WHERE NOT ST_Contains(n.geometry, hc.location)'
        );
        $this->assertSame([], $outside, 'Todos los CAPS sembrados deben ubicarse dentro de su polígono barrial en PostGIS.');

        // Cero PII en la respuesta GeoJSON
        $raw = (string) $response->getContent();
        foreach (['41234567', 'Confidencial', '3704-998877', 'Calle Secreta 999'] as $pii) {
            $this->assertStringNotContainsString($pii, $raw);
        }
    }
}

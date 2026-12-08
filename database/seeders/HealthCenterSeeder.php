<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\HealthCenter;
use App\Models\Neighborhood;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder idempotente y sin Faker con los Centros de Atención Primaria de la Salud (CAPS)
 * de Formosa Capital georreferenciados en PostGIS (SRID 4326).
 */
class HealthCenterSeeder extends Seeder
{
    /**
     * Catálogo verificado de CAPS de Formosa Capital (coordenadas dentro de cada polígono barrial).
     *
     * @return list<array{code: string, name: string, address: string, neighborhood: string, latitude: float, longitude: float}>
     */
    public static function centers(): array
    {
        return [
            [
                'code' => 'CAPS-CODDA-01',
                'name' => 'Centro de Salud Dr. Luis María Codda',
                'address' => 'Corrientes y Calle 5.ª (Egildo Tassone), B° Liborsi',
                'neighborhood' => 'Liborsi',
                'latitude' => -26.194632,
                'longitude' => -58.219674,
            ],
            [
                'code' => 'CAPS-SMIGUEL-01',
                'name' => 'Centro de Salud B° San Miguel',
                'address' => 'Av. 28 de Junio y Córdoba, B° San Miguel',
                'neighborhood' => 'San Miguel',
                'latitude' => -26.170799,
                'longitude' => -58.174474,
            ],
            [
                'code' => 'CAPS-GUADALUPE-01',
                'name' => 'Centro de Salud B° Guadalupe',
                'address' => 'Fuerza Aérea Argentina y Corrientes',
                'neighborhood' => 'Guadalupe',
                'latitude' => -26.184573,
                'longitude' => -58.193825,
            ],
            [
                'code' => 'CAPS-VLOURDES-01',
                'name' => 'Centro de Salud Dr. Pablo Bargas (Villa Lourdes)',
                'address' => 'Santos Mariguetti y Emilio Senes',
                'neighborhood' => 'Villa Lourdes',
                'latitude' => -26.162926,
                'longitude' => -58.188753,
            ],
            [
                'code' => 'CAPS-NUEVAFORMOSA-01',
                'name' => 'Centro de Salud La Nueva Formosa',
                'address' => 'Complejo Habitacional La Nueva Formosa',
                'neighborhood' => 'La Nueva Formosa',
                'latitude' => -26.205188,
                'longitude' => -58.247828,
            ],
            [
                'code' => 'CAPS-SFRANCISCO-01',
                'name' => 'Centro de Salud B° San Francisco',
                'address' => 'Las Heras y José María Amor',
                'neighborhood' => 'San Francisco',
                'latitude' => -26.174608,
                'longitude' => -58.183930,
            ],
            [
                'code' => 'CAPS-SJOBRERO-01',
                'name' => 'Centro de Salud B° San José Obrero',
                'address' => 'Eva Perón entre 3.ª y 4.ª',
                'neighborhood' => 'San José Obrero',
                'latitude' => -26.194132,
                'longitude' => -58.167375,
            ],
            [
                'code' => 'CAPS-SAGUSTIN-01',
                'name' => 'Centro de Salud B° San Agustín',
                'address' => 'Av. Subteniente Massaferro 645',
                'neighborhood' => 'San Agustín',
                'latitude' => -26.161980,
                'longitude' => -58.162261,
            ],
            [
                'code' => 'CAPS-NAMQOM-01',
                'name' => 'Centro de Salud B° Namqom',
                'address' => 'Ruta Nacional N.º 11 Km 1184',
                'neighborhood' => 'Namqom',
                'latitude' => -26.119621,
                'longitude' => -58.227959,
            ],
            [
                'code' => 'CAPS-REPARG-01',
                'name' => 'Centro de Salud B° República Argentina',
                'address' => 'José Guastalla 1500',
                'neighborhood' => 'República Argentina',
                'latitude' => -26.145912,
                'longitude' => -58.161028,
            ],
            [
                'code' => 'CAPS-8OCTUBRE-01',
                'name' => 'Centro de Salud B° 8 de Octubre',
                'address' => 'Manzana 3, Circuito Cinco',
                'neighborhood' => '8 de Octubre',
                'latitude' => -26.134047,
                'longitude' => -58.149814,
            ],
            [
                'code' => 'CAPS-VCARMEN-01',
                'name' => 'Centro de Salud B° Villa del Carmen',
                'address' => 'Virginia Páez y 7.ª',
                'neighborhood' => 'Villa del Carmen',
                'latitude' => -26.251362,
                'longitude' => -58.255833,
            ],
            [
                'code' => 'CAPS-JDPERON-01',
                'name' => 'Centro de Salud María L. Espinoza (B° Juan D. Perón)',
                'address' => 'Florencia A. de Córdoba y Antenor Polo',
                'neighborhood' => 'Juan Domingo Perón',
                'latitude' => -26.133209,
                'longitude' => -58.178889,
            ],
            [
                'code' => 'CAPS-ELPUCU-01',
                'name' => 'Centro de Salud B° El Pucú',
                'address' => 'Av. Dr. Luis Gutnisky y Egildo Tassone',
                'neighborhood' => 'El Pucú',
                'latitude' => -26.201173,
                'longitude' => -58.216512,
            ],
            [
                'code' => 'CAPS-MMORENO-01',
                'name' => 'Centro de Salud B° Mariano Moreno',
                'address' => 'Brandsen 3026',
                'neighborhood' => 'Mariano Moreno',
                'latitude' => -26.197236,
                'longitude' => -58.196448,
            ],
            [
                'code' => 'CAPS-VHERMOSA-01',
                'name' => 'Centro de Salud B° Villa Hermosa',
                'address' => 'Av. Napoleón Uriburu 1568',
                'neighborhood' => 'Villa Hermosa',
                'latitude' => -26.196271,
                'longitude' => -58.178582,
            ],
            [
                'code' => 'CAPS-AGAUNA-01',
                'name' => 'Centro de Salud B° Antenor Gauna',
                'address' => 'Palmetler y Av. de los Gobernadores',
                'neighborhood' => 'Antenor Gauna',
                'latitude' => -26.127802,
                'longitude' => -58.154549,
            ],
        ];
    }

    public function run(): void
    {
        $neighborhoodIdsByName = Neighborhood::query()
            ->pluck('id', 'name')
            ->all();

        $isPgsql = DB::getDriverName() === 'pgsql';

        foreach (self::centers() as $item) {
            $center = HealthCenter::query()->updateOrCreate(
                ['code' => $item['code']],
                [
                    'name' => $item['name'],
                    'address' => $item['address'],
                    'neighborhood_id' => $neighborhoodIdsByName[$item['neighborhood']] ?? null,
                    'latitude' => $item['latitude'],
                    'longitude' => $item['longitude'],
                ],
            );

            if ($isPgsql) {
                DB::update(
                    'UPDATE health_centers SET location = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                    [$item['longitude'], $item['latitude'], $center->id],
                );
            }
        }
    }
}

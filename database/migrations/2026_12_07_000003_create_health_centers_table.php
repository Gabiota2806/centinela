<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo georreferenciado de Centros de Atención Primaria de la Salud (CAPS)
 * de Formosa Capital con punto espacial PostGIS (SRID 4326) e índice GIST.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_centers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 160);
            $table->string('address', 255)->nullable();
            $table->foreignId('neighborhood_id')
                ->nullable()
                ->constrained('neighborhoods')
                ->nullOnDelete();
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE health_centers ADD COLUMN location geometry(Point, 4326)');
            DB::statement('CREATE INDEX health_centers_location_spatialindex ON health_centers USING GIST (location)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('health_centers');
    }
};

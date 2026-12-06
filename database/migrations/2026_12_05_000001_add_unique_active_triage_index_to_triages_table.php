<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Impide a nivel de base de datos que un mismo paciente tenga más de un triage
 * activo simultáneamente (pending_consultation, called o in_consultation).
 * Sanea duplicados previos (conservando el más avanzado/antiguo) antes de crear el índice.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            WITH ranked AS (
                SELECT
                    id,
                    ROW_NUMBER() OVER (
                        PARTITION BY patient_id
                        ORDER BY
                            CASE status
                                WHEN 'in_consultation' THEN 1
                                WHEN 'called' THEN 2
                                WHEN 'pending_consultation' THEN 3
                                ELSE 4
                            END ASC,
                            created_at ASC,
                            id ASC
                    ) AS rn
                FROM triages
                WHERE status IN ('pending_consultation', 'called', 'in_consultation')
            )
            UPDATE triages
            SET status = 'cancelled',
                updated_at = NOW()
            WHERE id IN (SELECT id FROM ranked WHERE rn > 1)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX uq_triages_one_active_per_patient
            ON triages (patient_id)
            WHERE status IN ('pending_consultation', 'called', 'in_consultation')
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS uq_triages_one_active_per_patient');
    }
};

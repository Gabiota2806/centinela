<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ley N.º 25.326 / Ley N.º 26.529 (Hallazgo H-11):
 * - Cambia triage_audit_logs.triage_id de cascadeOnDelete a restrictOnDelete
 *   para impedir que un borrado físico en cascada elimine registros de auditoría.
 * - Agrega un trigger BEFORE UPDATE OR DELETE en PostgreSQL que bloquea cualquier
 *   modificación o borrado directo por SQL sobre triage_audit_logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('triage_audit_logs', function (Blueprint $table): void {
            $table->dropForeign(['triage_id']);
            $table->foreign('triage_id')
                ->references('id')
                ->on('triages')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION centinela_prevent_triage_audit_log_mutation()
                RETURNS TRIGGER AS $$
                BEGIN
                    RAISE EXCEPTION 'Los registros de triage_audit_logs son estrictamente inmutables (Ley N° 26.529 / Ley N° 25.326): operación % denegada.', TG_OP;
                END;
                $$ LANGUAGE plpgsql;

                DROP TRIGGER IF EXISTS trg_triage_audit_logs_immutable ON triage_audit_logs;
                CREATE TRIGGER trg_triage_audit_logs_immutable
                    BEFORE UPDATE OR DELETE ON triage_audit_logs
                    FOR EACH ROW
                    EXECUTE FUNCTION centinela_prevent_triage_audit_log_mutation();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS trg_triage_audit_logs_immutable ON triage_audit_logs;
                DROP FUNCTION IF EXISTS centinela_prevent_triage_audit_log_mutation();
            SQL);
        }

        Schema::table('triage_audit_logs', function (Blueprint $table): void {
            $table->dropForeign(['triage_id']);
            $table->foreign('triage_id')
                ->references('id')
                ->on('triages')
                ->cascadeOnDelete();
        });
    }
};

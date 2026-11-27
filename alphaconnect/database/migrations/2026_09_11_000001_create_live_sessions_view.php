<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration: Create v_active_radius_sessions view
 *
 * Creates a MySQL VIEW that joins AlphaConnect subscriber identities with
 * active FreeRADIUS accounting sessions (acctstoptime IS NULL).
 *
 * IMPORTANT: This view requires both databases to be accessible from the
 * same MySQL connection. If FreeRADIUS uses a separate MySQL host, use
 * the application-layer repository query in PPPoESessionRepository instead.
 *
 * Column mapping:
 *  acctuniqueid        → session_id  (primary termination key, NOT bulk-by-username)
 *  framedipaddress     → client_ip
 *  callingstationid    → client_mac
 *  acctstarttime       → connected_at
 *  acctsessiontime     → duration_seconds (RADIUS-maintained counter)
 *  acctinputoctets     → bytes_uploaded
 *  acctoutputoctets    → bytes_downloaded
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     * Creates or replaces the v_active_radius_sessions view.
     */
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        // The FreeRADIUS accounting database is not available in this local rebuild.
        // Create a zero-row placeholder view so the app can keep working without
        // crashing on missing external tables while the real RADIUS schema is restored.
        DB::statement("
            CREATE OR REPLACE VIEW v_active_radius_sessions AS
            SELECT
                NULL AS session_id,
                NULL AS username,
                NULL AS customer_id,
                NULL AS tenant_id,
                NULL AS client_ip,
                NULL AS client_mac,
                NULL AS nas_ip,
                NULL AS connected_at,
                NULL AS duration_seconds,
                NULL AS bytes_uploaded,
                NULL AS bytes_downloaded,
                NULL AS access_type,
                NULL AS status
            FROM DUAL
            WHERE 1 = 0
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_active_radius_sessions');
    }
};

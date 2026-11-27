<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pppoe_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('pppoe_service_id')->nullable()->constrained('pppoe_services')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            
            // What action triggered the sync
            $table->enum('action', [
                'provision',      // New PPPoE service created, syncing to RADIUS
                'update_username',
                'update_password',
                'update_mac',
                'update_ip',
                'suspend',        // Status changed to suspended
                'reactivate',     // Status changed back to active
                'deprovision',    // PPPoE service deleted or terminated
                'validate',       // Manual sync validation
            ])->index();
            
            // Sync result
            $table->enum('status', ['pending', 'success', 'failed', 'partial'])->index();
            
            // PPPoE username being synced
            $table->string('username', 150)->nullable()->index();
            
            // Sync details and error tracking
            $table->json('details')->nullable();          // { before: {}, after: {}, radius_tables: ['radcheck', 'radreply', 'radusergroup'] }
            $table->longText('error_message')->nullable(); // Full error traceback if failed
            $table->integer('duration_ms')->nullable();    // How long the sync took
            
            // Queued job tracking (if sync was queued)
            $table->string('job_id', 100)->nullable()->unique();
            $table->integer('retry_count')->default(0);
            $table->timestamp('retried_at')->nullable();
            
            $table->timestamps();
            
            // Performance indexes
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['username', 'created_at']);
            $table->index(['pppoe_service_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pppoe_sync_logs');
    }
};

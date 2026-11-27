<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            // Identity, hardware, and location details
            if (! Schema::hasColumn('routers', 'identity')) {
                $table->string('identity', 100)->nullable()->after('name');
            }
            if (! Schema::hasColumn('routers', 'model')) {
                $table->string('model', 100)->default('RB951Ui-2HnD')->after('vendor');
            }
            if (! Schema::hasColumn('routers', 'routeros_version')) {
                $table->string('routeros_version', 50)->default('7.15.2')->after('model');
            }
            if (! Schema::hasColumn('routers', 'architecture')) {
                $table->string('architecture', 50)->default('mipsbe')->after('routeros_version');
            }
            if (! Schema::hasColumn('routers', 'license_level')) {
                $table->string('license_level', 20)->default('L4')->after('architecture');
            }
            if (! Schema::hasColumn('routers', 'serial_number')) {
                $table->string('serial_number', 100)->nullable()->after('license_level');
            }
            if (! Schema::hasColumn('routers', 'location')) {
                $table->string('location', 255)->nullable()->after('serial_number');
            }

            // Addressing & NAS metadata
            if (! Schema::hasColumn('routers', 'tunnel_ip')) {
                $table->string('tunnel_ip', 45)->nullable()->after('management_ip');
            }
            if (! Schema::hasColumn('routers', 'nas_ip')) {
                $table->string('nas_ip', 45)->nullable()->after('tunnel_ip');
            }
            if (! Schema::hasColumn('routers', 'nas_identifier')) {
                $table->string('nas_identifier', 100)->nullable()->after('nas_ip');
            }

            // Credentials & Secure remote management
            if (! Schema::hasColumn('routers', 'tunnel_username')) {
                $table->string('tunnel_username', 100)->nullable()->after('api_ssl');
            }
            if (! Schema::hasColumn('routers', 'tunnel_password')) {
                $table->text('tunnel_password')->nullable()->after('tunnel_username');
            }
            if (! Schema::hasColumn('routers', 'radius_secret')) {
                $table->text('radius_secret')->nullable()->after('tunnel_password');
            }

            // Status, Simulation, and Multi-Signal Health
            if (! Schema::hasColumn('routers', 'is_simulated')) {
                $table->boolean('is_simulated')->default(false)->after('status');
            }
            if (! Schema::hasColumn('routers', 'health_score')) {
                $table->unsignedTinyInteger('health_score')->default(100)->after('is_simulated');
            }
            if (! Schema::hasColumn('routers', 'sstp_status')) {
                $table->enum('sstp_status', ['disconnected', 'connecting', 'connected'])->default('disconnected')->after('health_score');
            }
            if (! Schema::hasColumn('routers', 'api_status')) {
                $table->enum('api_status', ['unreachable', 'reachable', 'authenticated'])->default('unreachable')->after('sstp_status');
            }
            if (! Schema::hasColumn('routers', 'radius_status')) {
                $table->enum('radius_status', ['pending', 'active', 'failed'])->default('pending')->after('api_status');
            }
            if (! Schema::hasColumn('routers', 'provisioning_status')) {
                $table->enum('provisioning_status', ['draft', 'pending', 'downloaded', 'applied', 'failed'])->default('pending')->after('radius_status');
            }

            // JSON configurations & Live Telemetry
            if (! Schema::hasColumn('routers', 'services_config')) {
                $table->json('services_config')->nullable()->after('provisioning_status');
            }
            if (! Schema::hasColumn('routers', 'interfaces_config')) {
                $table->json('interfaces_config')->nullable()->after('services_config');
            }
            if (! Schema::hasColumn('routers', 'telemetry_live')) {
                $table->json('telemetry_live')->nullable()->after('interfaces_config');
            }

            // Provisioning token lifecycle
            if (! Schema::hasColumn('routers', 'provisioning_token_hash')) {
                $table->string('provisioning_token_hash', 64)->nullable()->after('telemetry_live');
            }
            if (! Schema::hasColumn('routers', 'provisioning_token_expires_at')) {
                $table->timestamp('provisioning_token_expires_at')->nullable()->after('provisioning_token_hash');
            }
            if (! Schema::hasColumn('routers', 'last_provisioned_at')) {
                $table->timestamp('last_provisioned_at')->nullable()->after('provisioning_token_expires_at');
            }
        });

        // Add indexes to routers table
        Schema::table('routers', function (Blueprint $table) {
            $table->index(['tenant_id', 'status'], 'idx_routers_tenant_status');
            $table->index(['tenant_id', 'created_at'], 'idx_routers_tenant_created');
            $table->index('provisioning_token_hash', 'idx_routers_prov_token');
            $table->index(['tenant_id', 'management_ip'], 'idx_routers_tenant_mgmt_ip');
            $table->index(['tenant_id', 'tunnel_ip'], 'idx_routers_tenant_tunnel_ip');
        });

        // Create router_events audit trail table
        if (! Schema::hasTable('router_events')) {
            Schema::create('router_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
                $table->foreignId('router_id')->constrained('routers')->onDelete('cascade');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('event_type', 50); // provision, connect, disconnect, sync, api, alert
                $table->enum('severity', ['info', 'warning', 'error', 'critical'])->default('info');
                $table->string('message', 255);
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['router_id', 'created_at'], 'idx_router_events_router_created');
                $table->index(['tenant_id', 'created_at'], 'idx_router_events_tenant_created');
            });
        }

        // Add composite index to existing tables for sub-millisecond batch aggregation
        if (Schema::hasTable('network_services')) {
            Schema::table('network_services', function (Blueprint $table) {
                $table->index(['router_id', 'tenant_id', 'status'], 'idx_net_services_router_tenant_status');
            });
        }

        if (Schema::hasTable('trans_actions_ke') && Schema::hasColumn('trans_actions_ke', 'router_id')) {
            Schema::table('trans_actions_ke', function (Blueprint $table) {
                $table->index(['router_id', 'tenant_id', 'status'], 'idx_trans_router_tenant_status');
            });
        }

        if (Schema::hasTable('hotspot_vouchers')) {
            Schema::table('hotspot_vouchers', function (Blueprint $table) {
                $table->index(['router_id', 'tenant_id', 'status'], 'idx_vouchers_router_tenant_status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('hotspot_vouchers')) {
            Schema::table('hotspot_vouchers', function (Blueprint $table) {
                $table->dropIndex('idx_vouchers_router_tenant_status');
            });
        }

        if (Schema::hasTable('trans_actions_ke') && Schema::hasColumn('trans_actions_ke', 'router_id')) {
            Schema::table('trans_actions_ke', function (Blueprint $table) {
                $table->dropIndex('idx_trans_router_tenant_status');
            });
        }

        if (Schema::hasTable('network_services')) {
            Schema::table('network_services', function (Blueprint $table) {
                $table->dropIndex('idx_net_services_router_tenant_status');
            });
        }

        Schema::dropIfExists('router_events');

        Schema::table('routers', function (Blueprint $table) {
            $table->dropIndex('idx_routers_tenant_tunnel_ip');
            $table->dropIndex('idx_routers_tenant_mgmt_ip');
            $table->dropIndex('idx_routers_prov_token');
            $table->dropIndex('idx_routers_tenant_created');
            $table->dropIndex('idx_routers_tenant_status');

            $table->dropColumn([
                'identity',
                'model',
                'routeros_version',
                'architecture',
                'license_level',
                'serial_number',
                'location',
                'tunnel_ip',
                'nas_ip',
                'nas_identifier',
                'tunnel_username',
                'tunnel_password',
                'radius_secret',
                'is_simulated',
                'health_score',
                'sstp_status',
                'api_status',
                'radius_status',
                'provisioning_status',
                'services_config',
                'interfaces_config',
                'telemetry_live',
                'provisioning_token_hash',
                'provisioning_token_expires_at',
                'last_provisioned_at',
            ]);
        });
    }
};


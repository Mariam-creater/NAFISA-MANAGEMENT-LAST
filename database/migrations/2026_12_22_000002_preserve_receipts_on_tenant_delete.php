<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Preserve historical payment receipts if a tenant is permanently deleted.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('payments', 'tenant_name_snapshot')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('tenant_name_snapshot')->nullable()->after('tenant_id');
            });
        }

        // Backfill tenant_name_snapshot for all existing payments
        if (Schema::hasTable('payments') && Schema::hasTable('tenants')) {
            $payments = DB::table('payments')
                ->whereNull('tenant_name_snapshot')
                ->whereNotNull('tenant_id')
                ->get(['id', 'tenant_id']);

            foreach ($payments as $p) {
                $name = DB::table('tenants')->where('id', $p->tenant_id)->value('full_name');
                if ($name) {
                    DB::table('payments')->where('id', $p->id)->update(['tenant_name_snapshot' => $name]);
                }
            }
        }

        // Make tenant_id nullable with nullOnDelete() on MySQL/MariaDB so past receipts survive forceDelete
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('payments', function (Blueprint $table) {
                try {
                    $table->dropForeign(['tenant_id']);
                } catch (\Throwable $e) {
                    // Foreign key may already be dropped or named differently
                }
            });

            Schema::table('payments', function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->nullable()->change();
                $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('payments', 'tenant_name_snapshot')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('tenant_name_snapshot');
            });
        }
    }
};

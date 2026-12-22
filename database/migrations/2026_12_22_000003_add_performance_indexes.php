<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add performance indexes on frequently queried columns (non-destructive).
     */
    public function up(): void
    {
        $this->addIndexIfMissing('tenants', 'room_id', 'idx_tenants_room_id');
        $this->addIndexIfMissing('tenants', 'rent_due_date', 'idx_tenants_rent_due_date');
        $this->addIndexIfMissing('tenants', 'deleted_at', 'idx_tenants_deleted_at');
        $this->addIndexIfMissing('payments', 'tenant_id', 'idx_payments_tenant_id');
        $this->addIndexIfMissing('payments', 'payment_date', 'idx_payments_payment_date');
        $this->addIndexIfMissing('payments', 'billing_month', 'idx_payments_billing_month');
        $this->addIndexIfMissing('rooms', 'status', 'idx_rooms_status');
    }

    protected function addIndexIfMissing(string $table, string $column, string $indexName): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
            return;
        }

        try {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $exists = DB::selectOne(
                    'SELECT 1 FROM information_schema.STATISTICS WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
                    [DB::getDatabaseName(), $table, $indexName]
                );
                if ($exists) {
                    return;
                }
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column, $indexName) {
                $blueprint->index($column, $indexName);
            });
        } catch (\Throwable $e) {
            // Index already exists or equivalent index present
        }
    }

    public function down(): void
    {
        // Non-destructive performance indexes
    }
};

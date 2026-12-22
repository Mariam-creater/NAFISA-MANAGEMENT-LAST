<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\Tenant;
use App\Models\Payment;
use App\Models\Block;
use App\Services\BackupService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request, NotificationService $notificationService, BackupService $backupService): Response
    {
        // Non-blocking background triggers (executed AFTER HTTP response is sent — 0ms page load impact)
        $todayKey = Carbon::today()->toDateString();
        if (!Cache::has('rent_reminders_ran_' . $todayKey) || !Cache::has('daily_backup_sent_' . $todayKey)) {
            defer(function () use ($notificationService, $backupService, $todayKey) {
                try {
                    if (Cache::add('rent_reminders_ran_' . $todayKey, true, Carbon::now()->endOfDay())) {
                        $notificationService->sendThreeDayRentReminders();
                    }
                } catch (\Throwable $e) {
                    Log::warning('Deferred daily rent reminder skipped: ' . $e->getMessage());
                }

                try {
                    $backupService->runDailyBackupIfDue();
                } catch (\Throwable $e) {
                    Log::warning('Deferred daily backup skipped: ' . $e->getMessage());
                }
            });
        }

        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth()->toDateString();
        $endOfMonth = $now->copy()->endOfMonth()->toDateString();
        $twelveMonthsAgo = $now->copy()->subMonths(11)->startOfMonth()->toDateString();

        // Query 1: Single aggregated room status counts (replaces 4 separate COUNT queries)
        $roomStats = DB::table('rooms')->selectRaw("
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) AS occupied,
            SUM(CASE WHEN status = 'vacant' THEN 1 ELSE 0 END) AS vacant,
            SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END) AS maintenance
        ")->first();

        $totalRooms = (int) ($roomStats->total ?? 0);
        $occupiedCount = (int) ($roomStats->occupied ?? 0);
        $vacantCount = (int) ($roomStats->vacant ?? 0);
        $maintenanceCount = (int) ($roomStats->maintenance ?? 0);
        $occupancyRate = $totalRooms > 0 ? round(($occupiedCount / $totalRooms) * 100, 1) : 0;

        // Query 2: Single grouped 12-month payment aggregation (replaces 14 separate SUM/COUNT queries!)
        $driver = DB::getDriverName();
        $monthExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', payment_date)"
            : "DATE_FORMAT(payment_date, '%Y-%m')";

        $monthlyRows = DB::table('payments')
            ->selectRaw("{$monthExpr} AS ym, SUM(amount_received) AS total_collected, COUNT(*) AS receipts_count")
            ->where('payment_date', '>=', $twelveMonthsAgo)
            ->groupByRaw($monthExpr)
            ->get()
            ->keyBy('ym');

        $currentYm = $now->format('Y-m');
        $collectedThisMonth = (int) ($monthlyRows->get($currentYm)->total_collected ?? 0);
        $receiptsThisMonth = (int) ($monthlyRows->get($currentYm)->receipts_count ?? 0);

        $monthlyComparison = [];
        for ($i = 11; $i >= 0; $i--) {
            $monthDate = $now->copy()->subMonths($i);
            $ym = $monthDate->format('Y-m');
            $monthlyComparison[] = [
                'month' => $monthDate->format('M Y'),
                'collected' => (int) ($monthlyRows->get($ym)->total_collected ?? 0),
            ];
        }

        // Query 3: Single joined block revenue aggregation for current month (replaces 4 separate queries)
        $blockRevenueRows = DB::table('payments')
            ->join('rooms', 'payments.room_id', '=', 'rooms.id')
            ->join('blocks', 'rooms.block_id', '=', 'blocks.id')
            ->selectRaw('blocks.code, blocks.name, SUM(payments.amount_received) AS total')
            ->whereBetween('payments.payment_date', [$startOfMonth, $endOfMonth])
            ->groupBy('blocks.id', 'blocks.code', 'blocks.name')
            ->get();

        $block1Revenue = 0;
        $block2Revenue = 0;
        foreach ($blockRevenueRows as $row) {
            $code = strtoupper((string) ($row->code ?? ''));
            $name = strtolower((string) ($row->name ?? ''));
            if ($code === 'A' || $code === 'B1' || str_contains($name, 'block a')) {
                $block1Revenue += (int) $row->total;
            } else {
                $block2Revenue += (int) $row->total;
            }
        }

        $donutChart = [
            'occupancy' => [
                'occupied' => $occupiedCount,
                'vacant' => $vacantCount,
                'maintenance' => $maintenanceCount,
            ],
            'blockShare' => [
                'block1' => $block1Revenue,
                'block2' => $block2Revenue,
            ],
        ];

        // Query 4 (+ eager-loaded rooms/blocks): Single lightweight tenant fetch (no payments relation needed here)
        $allTenants = Tenant::select([
                'id', 'room_id', 'full_name', 'whatsapp_number', 'avatar_path',
                'rent_due_date', 'status', 'current_balance',
            ])
            ->with([
                'room:id,block_id,room_number,floor_number,base_price,custom_price',
                'room.block:id,name,code,default_monthly_price',
            ])
            ->orderByDesc('id')
            ->get();

        $activeTenantsCount = $allTenants->count();

        // Derive Imminent Rent Due Watchlist in memory (0 extra SQL queries!)
        $sevenDaysAhead = $now->copy()->addDays(7)->endOfDay();
        $imminentTenants = $allTenants
            ->filter(fn ($t) => $t->rent_due_date && Carbon::parse($t->rent_due_date)->lte($sevenDaysAhead))
            ->sortBy('rent_due_date')
            ->take(10)
            ->values();

        return Inertia::render('Dashboard', [
            'kpis' => [
                'collectedThisMonth' => $collectedThisMonth,
                'receiptsThisMonth' => $receiptsThisMonth,
                'totalRooms' => $totalRooms,
                'occupiedCount' => $occupiedCount,
                'vacantCount' => $vacantCount,
                'maintenanceCount' => $maintenanceCount,
                'activeTenantsCount' => $activeTenantsCount,
                'occupancyRate' => $occupancyRate,
            ],
            'donutChart' => $donutChart,
            'monthlyComparison' => $monthlyComparison,
            'imminentTenants' => $imminentTenants,
            'allTenants' => $allTenants->take(50)->values(),
        ]);
    }
}

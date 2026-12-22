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
use Inertia\Inertia;
use Inertia\Response;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request, NotificationService $notificationService, BackupService $backupService): Response
    {
        // Render Free Plan fallback: automatically run 3-day rent reminders once per day when Dashboard is opened
        try {
            $cacheKey = 'rent_reminders_ran_' . Carbon::today()->toDateString();
            if (Cache::add($cacheKey, true, Carbon::now()->endOfDay())) {
                $notificationService->sendThreeDayRentReminders();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Dashboard daily rent reminder check skipped: ' . $e->getMessage());
        }

        // Render Free Plan fallback: trigger daily Gmail backup once per day (deduplicated)
        try {
            $backupService->runDailyBackupIfDue();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Dashboard daily backup check skipped: ' . $e->getMessage());
        }

        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth()->toDateString();
        $endOfMonth = $now->copy()->endOfMonth()->toDateString();

        // 1. KPI Cards
        // Card 1: Total Revenue Collected This Month
        $collectedThisMonth = (int) Payment::whereBetween('payment_date', [$startOfMonth, $endOfMonth])
            ->sum('amount_received');

        $receiptsThisMonth = Payment::whereBetween('payment_date', [$startOfMonth, $endOfMonth])->count();

        // Card 2: Occupancy Snapshot
        $totalRooms = Room::count();
        $occupiedCount = Room::where('status', 'occupied')->count();
        $vacantCount = Room::where('status', 'vacant')->count();
        $maintenanceCount = Room::where('status', 'maintenance')->count();
        $activeTenantsCount = Tenant::count();
        $occupancyRate = $totalRooms > 0 ? round(($occupiedCount / $totalRooms) * 100, 1) : 0;

        // 2. Visualizations
        // Donut Chart: Occupancy & Block Revenue Share
        $block1 = Block::where('code', 'A')->orWhere('code', 'B1')->orWhere('name', 'Block A')->orWhere('id', 1)->first();
        $block2 = Block::where('code', 'B')->orWhere('code', 'B2')->orWhere('name', 'Block B')->orWhere('id', 2)->first();

        $block1Revenue = (int) Payment::whereHas('room', fn($q) => $q->where('block_id', $block1?->id))
            ->whereBetween('payment_date', [$startOfMonth, $endOfMonth])
            ->sum('amount_received');

        $block2Revenue = (int) Payment::whereHas('room', fn($q) => $q->where('block_id', $block2?->id))
            ->whereBetween('payment_date', [$startOfMonth, $endOfMonth])
            ->sum('amount_received');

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

        // 12-Month Collected Revenue Trend (Bar Chart)
        $monthlyComparison = [];
        for ($i = 11; $i >= 0; $i--) {
            $monthDate = $now->copy()->subMonths($i);
            $mStart = $monthDate->copy()->startOfMonth()->toDateString();
            $mEnd = $monthDate->copy()->endOfMonth()->toDateString();
            $monthLabel = $monthDate->format('M Y');

            $actualCollected = (int) Payment::whereBetween('payment_date', [$mStart, $mEnd])
                ->sum('amount_received');

            $monthlyComparison[] = [
                'month' => $monthLabel,
                'collected' => $actualCollected,
            ];
        }

        // 3. Imminent Due Date Watchlist (leases expiring within the next 7 days)
        $sevenDaysAhead = $now->copy()->addDays(7)->toDateString();
        $imminentTenants = Tenant::with(['room.block'])
            ->where('rent_due_date', '<=', $sevenDaysAhead)
            ->orderBy('rent_due_date', 'asc')
            ->take(10)
            ->get();

        // 4. All Registered Tenants (permanent list so admin always sees all tenants on Dashboard)
        $allTenants = Tenant::with(['room.block', 'payments'])
            ->orderByDesc('id')
            ->get();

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
            'allTenants' => $allTenants,
        ]);
    }
}

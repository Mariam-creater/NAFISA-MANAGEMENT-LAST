<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\Block;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    /**
     * Display the dynamic room inventory & registry manager
     */
    public function index(Request $request): Response
    {
        // Ensure default blocks exist so admin can immediately register rooms on a fresh database
        if (Block::count() === 0) {
            Block::create([
                'name' => 'Block A',
                'code' => 'A',
                'description' => 'Cyclemat Hostel Block A',
                'total_floors' => 6,
                'default_monthly_price' => 420000,
            ]);
            Block::create([
                'name' => 'Block B',
                'code' => 'B',
                'description' => 'Cyclemat Hostel Block B',
                'total_floors' => 6,
                'default_monthly_price' => 1000000,
            ]);
        }

        $blocks = Block::with([
            'rooms' => function ($query) {
                $query->with(['activeTenant'])
                    ->orderBy('floor_number')
                    ->orderBy('room_number');
            }
        ])->orderBy('id')->get();

        // Single aggregated query for room status counts (replaces 4 separate COUNT queries)
        $agg = DB::table('rooms')->selectRaw("
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'vacant' THEN 1 ELSE 0 END) AS vacant,
            SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) AS occupied,
            SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END) AS maintenance
        ")->first();

        $stats = [
            'total' => (int) ($agg->total ?? 0),
            'vacant' => (int) ($agg->vacant ?? 0),
            'occupied' => (int) ($agg->occupied ?? 0),
            'maintenance' => (int) ($agg->maintenance ?? 0),
        ];

        return Inertia::render('Rooms/Index', [
            'blocks' => $blocks,
            'stats' => $stats,
        ]);
    }

    /**
     * Register a single new room
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'block_id' => 'required|exists:blocks,id',
            'floor_number' => 'required|integer|min:1|max:50',
            'room_number' => 'required|string|max:50',
            'base_price' => 'required|integer|min:0',
            'custom_price' => 'nullable|integer|min:0',
            'status' => 'nullable|in:vacant,occupied,maintenance',
            'notes' => 'nullable|string|max:1000',
        ]);

        $roomNumber = trim($validated['room_number']);
        $exists = Room::where('block_id', $validated['block_id'])
            ->where('room_number', $roomNumber)
            ->exists();

        if ($exists) {
            return redirect()->back()->withErrors([
                'room_number' => "Room {$roomNumber} already exists in this block.",
            ]);
        }

        Room::create([
            'block_id' => $validated['block_id'],
            'floor_number' => $validated['floor_number'],
            'room_number' => $roomNumber,
            'base_price' => $validated['base_price'],
            'custom_price' => $validated['custom_price'] ?? null,
            'status' => $validated['status'] ?? 'vacant',
            'notes' => $validated['notes'] ?? null,
        ]);

        $desc = "Room {$roomNumber} registered successfully.";
        return redirect()->back()->with([
            'success' => $desc,
            'flash' => [
                'type' => 'success',
                'title' => 'Room Registered',
                'message' => $desc,
            ],
        ]);
    }

    /**
     * Bulk register multiple rooms at once (range or comma-separated list)
     */
    public function bulkStore(Request $request)
    {
        $validated = $request->validate([
            'block_id' => 'required|exists:blocks,id',
            'floor_number' => 'required|integer|min:1|max:50',
            'mode' => 'required|in:range,list',
            'prefix' => 'nullable|string|max:20',
            'start_number' => 'nullable|integer|min:1',
            'count' => 'nullable|integer|min:1|max:100',
            'room_numbers' => 'nullable|string|max:2000',
            'base_price' => 'required|integer|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $numbers = [];
        if ($validated['mode'] === 'list') {
            $raw = preg_split('/[\s,;]+/', (string) ($validated['room_numbers'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            $numbers = array_values(array_unique(array_map('trim', $raw)));
        } else {
            $start = (int) ($validated['start_number'] ?? 101);
            $count = (int) ($validated['count'] ?? 1);
            $prefix = trim((string) ($validated['prefix'] ?? ''));
            for ($i = 0; $i < $count; $i++) {
                $numbers[] = $prefix . ($start + $i);
            }
        }

        if (empty($numbers)) {
            return redirect()->back()->withErrors([
                'room_numbers' => 'Please provide at least one room number to register.',
            ]);
        }

        $createdCount = 0;
        $skippedCount = 0;

        DB::transaction(function () use ($validated, $numbers, &$createdCount, &$skippedCount) {
            foreach ($numbers as $num) {
                $exists = Room::where('block_id', $validated['block_id'])
                    ->where('room_number', $num)
                    ->exists();

                if ($exists) {
                    $skippedCount++;
                    continue;
                }

                Room::create([
                    'block_id' => $validated['block_id'],
                    'floor_number' => $validated['floor_number'],
                    'room_number' => $num,
                    'base_price' => $validated['base_price'],
                    'custom_price' => null,
                    'status' => 'vacant',
                    'notes' => $validated['notes'] ?? null,
                ]);
                $createdCount++;
            }
        });

        $desc = "{$createdCount} room(s) registered successfully" . ($skippedCount > 0 ? " ({$skippedCount} duplicate(s) skipped)." : '.');
        return redirect()->back()->with([
            'success' => $desc,
            'flash' => [
                'type' => 'success',
                'title' => 'Bulk Registration Complete',
                'message' => $desc,
            ],
        ]);
    }

    /**
     * Update room details, status, pricing, or notes
     */
    public function update(Request $request, Room $room)
    {
        $validated = $request->validate([
            'block_id' => 'sometimes|exists:blocks,id',
            'floor_number' => 'sometimes|integer|min:1|max:50',
            'room_number' => 'sometimes|string|max:50',
            'base_price' => 'sometimes|integer|min:0',
            'status' => 'required|in:vacant,occupied,maintenance',
            'custom_price' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (isset($validated['room_number'])) {
            $validated['room_number'] = trim($validated['room_number']);
            $targetBlockId = $validated['block_id'] ?? $room->block_id;
            $duplicate = Room::where('block_id', $targetBlockId)
                ->where('room_number', $validated['room_number'])
                ->where('id', '!=', $room->id)
                ->exists();
            if ($duplicate) {
                return redirect()->back()->withErrors([
                    'room_number' => "Room {$validated['room_number']} already exists in this block.",
                ]);
            }
        }

        $room->update($validated);

        return redirect()->back()->with('success', "Room {$room->room_number} updated successfully.");
    }

    /**
     * Delete a vacant room from the registry
     */
    public function destroy(Room $room)
    {
        if ($room->activeTenant()->exists() || $room->status === 'occupied') {
            return redirect()->back()->with('error', "Cannot delete Room {$room->room_number} while it is occupied. Check out or reassign the tenant first.");
        }

        $num = $room->room_number;
        $room->delete();

        return redirect()->back()->with('success', "Room {$num} removed from the registry.");
    }
}

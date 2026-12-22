<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Room;
use App\Models\Block;
use App\Services\NotificationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Carbon\Carbon;

class TenantController extends Controller
{
    /**
     * Display a listing of active and archived tenants with filters.
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search');
        $blockId = $request->input('block_id');
        $floorNumber = $request->input('floor_number');
        $occupation = $request->input('occupation');
        $dueFilter = $request->input('due_status'); // 'overdue', 'due_soon', 'upcoming'

        // All registered (non-deleted) tenants — lightweight eager loading (no heavy full payments list)
        $activeQuery = Tenant::with([
            'room:id,block_id,room_number,floor_number,base_price,custom_price,status',
            'room.block:id,name,code,default_monthly_price',
        ]);

        if ($search) {
            $activeQuery->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('whatsapp_number', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($blockId) {
            $activeQuery->whereHas('room', fn($q) => $q->where('block_id', $blockId));
        }

        if ($floorNumber) {
            $activeQuery->whereHas('room', fn($q) => $q->where('floor_number', $floorNumber));
        }

        if ($occupation) {
            $activeQuery->where('occupation', $occupation);
        }

        // Push due_status filter into SQL so pagination & queries stay fast
        if ($dueFilter === 'overdue') {
            $activeQuery->whereDate('rent_due_date', '<', Carbon::today()->toDateString());
        } elseif ($dueFilter === 'due_soon') {
            $activeQuery->whereBetween('rent_due_date', [
                Carbon::today()->toDateString(),
                Carbon::today()->addDays(3)->toDateString(),
            ]);
        } elseif ($dueFilter === 'upcoming') {
            $activeQuery->whereDate('rent_due_date', '>', Carbon::today()->addDays(3)->toDateString());
        }

        $activeTenants = $activeQuery->orderByDesc('id')->paginate(25)->withQueryString();

        // Archived (soft-deleted) tenants with lightweight payment count instead of loading all payment rows
        $archivedTenants = Tenant::onlyTrashed()
            ->withCount('payments')
            ->orderByDesc('deleted_at')
            ->limit(50)
            ->get();

        // Vacant rooms available for assignment
        $vacantRooms = Room::select(['id', 'block_id', 'floor_number', 'room_number', 'base_price', 'custom_price', 'status'])
            ->with('block:id,name,code,default_monthly_price')
            ->where('status', 'vacant')
            ->orderBy('block_id')
            ->orderBy('floor_number')
            ->orderBy('room_number')
            ->get();

        $blocks = Block::select(['id', 'name', 'code', 'default_monthly_price'])->get();

        return Inertia::render('Tenants/Index', [
            'activeTenants' => $activeTenants,
            'archivedTenants' => $archivedTenants,
            'vacantRooms' => $vacantRooms,
            'blocks' => $blocks,
            'filters' => [
                'search' => $search,
                'block_id' => $blockId,
                'floor_number' => $floorNumber,
                'occupation' => $occupation,
                'due_status' => $dueFilter,
            ],
        ]);
    }

    /**
     * Store a newly registered tenant.
     */
    public function store(Request $request)
    {
        // Default rent_due_date to check_in_date + 30 days if not set
        if (empty($request->input('rent_due_date')) && !empty($request->input('check_in_date'))) {
            $request->merge([
                'rent_due_date' => Carbon::parse($request->input('check_in_date'))->addDays(30)->toDateString()
            ]);
        }

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'age' => 'required|numeric|min:16',
            'email' => 'required|email|max:255',
            'whatsapp_number' => 'required|string|max:50',
            'occupation' => 'required|string',
            'room_id' => 'nullable|exists:rooms,id',
            'room_number' => 'nullable|string|max:50',
            'block_id' => 'nullable|exists:blocks,id',
            'check_in_date' => 'required|date',
            'rent_due_date' => 'required|date',
            'emergency_name' => 'required|string|max:255',
            'emergency_phone' => 'required|string|max:50',
            'emergency_relationship' => 'required|string|max:100',
            'avatar' => 'nullable|image|max:5120',
            'id_document' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        if (empty($validated['room_id']) && empty(trim((string) ($validated['room_number'] ?? '')))) {
            return redirect()->back()->withErrors([
                'room_id' => 'Please select a vacant room or enter a room number.',
            ]);
        }

        DB::transaction(function () use ($request, $validated) {
            $roomId = $this->resolveOrCreateRoom($validated);

            $avatarPath = $request->hasFile('avatar')
                ? $request->file('avatar')->store('tenants/avatars', 'public')
                : null;

            $idDocPath = $request->hasFile('id_document')
                ? $request->file('id_document')->store('tenants/documents', 'public')
                : null;

            Tenant::create([
                'room_id' => $roomId,
                'full_name' => $validated['full_name'],
                'age' => $validated['age'],
                'email' => $validated['email'],
                'whatsapp_number' => $validated['whatsapp_number'],
                'occupation' => $validated['occupation'],
                'emergency_name' => $validated['emergency_name'],
                'emergency_phone' => $validated['emergency_phone'],
                'emergency_relationship' => $validated['emergency_relationship'],
                'check_in_date' => $validated['check_in_date'],
                'rent_due_date' => $validated['rent_due_date'],
                'status' => 'active',
                'current_balance' => 0,
                'avatar_path' => $avatarPath,
                'id_document_path' => $idDocPath,
            ]);

            if ($roomId) {
                Room::where('id', $roomId)->update([
                    'status' => 'occupied',
                ]);
            }
        });

        return redirect()->back()
            ->with('success', 'New resident record created and room assigned.')
            ->with('flash', [
                'type' => 'success',
                'title' => 'Resident Registered Successfully',
                'message' => 'New resident record created and room assigned.'
            ]);
    }

    /**
     * Update existing tenant profile.
     */
    public function update(Request $request, Tenant $tenant)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'age' => 'required|numeric|min:16',
            'email' => 'required|email|max:255',
            'whatsapp_number' => 'required|string|max:50',
            'occupation' => 'required|string',
            'emergency_name' => 'required|string|max:255',
            'emergency_phone' => 'required|string|max:50',
            'emergency_relationship' => 'required|string|max:100',
            'room_id' => 'nullable|exists:rooms,id',
            'room_number' => 'nullable|string|max:50',
            'block_id' => 'nullable|exists:blocks,id',
            'check_in_date' => 'required|date',
            'rent_due_date' => 'required|date',
            'status' => 'required|in:active,inactive',
            'avatar' => 'nullable|image|max:5120',
            'id_document' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        // Handle room changes (supports selecting from dropdown OR typing room number directly)
        $oldRoomId = $tenant->room_id;

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('tenants/avatars', 'public');
            $validated['avatar_path'] = $path;
        }

        if ($request->hasFile('id_document')) {
            $path = $request->file('id_document')->store('tenants/documents', 'public');
            $validated['id_document_path'] = $path;
        }

        DB::transaction(function () use ($tenant, $validated, $oldRoomId) {
            $newRoomId = $this->resolveOrCreateRoom($validated);
            $validated['room_id'] = $newRoomId;
            unset($validated['room_number'], $validated['block_id']);

            if ($oldRoomId != $newRoomId) {
                if ($oldRoomId) {
                    Room::where('id', $oldRoomId)->update(['status' => 'vacant']);
                }
                if ($newRoomId) {
                    Room::where('id', $newRoomId)->update(['status' => 'occupied']);
                }
            }
            $tenant->update($validated);
        });

        $desc = 'Resident information has been saved successfully.';
        return redirect()->back()->with([
            'success' => $desc,
            'flash' => [
                'type' => 'success',
                'title' => 'Resident Details Updated',
                'description' => $desc,
                'message' => $desc,
            ],
        ]);
    }

    /**
     * Checkout lease (Soft Deletes tenant record into 1-Year Retention Archive).
     */
    public function destroy(Tenant $tenant)
    {
        $tenant->loadMissing('room');
        $name = $tenant->full_name;
        $roomNumber = $tenant->room ? "Room {$tenant->room->room_number}" : 'Assigned Unit';

        DB::transaction(function () use ($tenant) {
            // Release room to vacant
            if ($tenant->room_id) {
                Room::where('id', $tenant->room_id)->update(['status' => 'vacant']);
            }

            $tenant->update([
                'status' => 'inactive',
                'room_id' => null,
            ]);

            $tenant->delete(); // Soft delete into 1-year archive
        });

        $desc = "{$name} has been archived. {$roomNumber} is now vacant.";
        return redirect()->back()->with([
            'success' => $desc,
            'flash' => [
                'type' => 'success',
                'title' => 'Resident Checked Out',
                'description' => $desc,
                'message' => $desc,
            ],
        ]);
    }

    /**
     * Restore soft-deleted tenant.
     */
    public function restore($id)
    {
        $tenant = Tenant::onlyTrashed()->findOrFail($id);
        
        DB::transaction(function () use ($tenant) {
            $tenant->restore();
            $tenant->update(['status' => 'active']);
        });

        $desc = "{$tenant->full_name} has been restored to active residents.";
        return redirect()->back()->with([
            'success' => $desc,
            'flash' => [
                'type' => 'success',
                'title' => 'Resident Restored',
                'description' => $desc,
                'message' => $desc,
            ],
        ]);
    }

    /**
     * Permanently prune tenant record.
     */
    public function forceDelete($id)
    {
        $tenant = Tenant::withTrashed()->findOrFail($id);

        DB::transaction(function () use ($tenant) {
            if ($tenant->room_id) {
                Room::where('id', $tenant->room_id)->update(['status' => 'vacant']);
            }
            if ($tenant->avatar_path) Storage::disk('public')->delete($tenant->avatar_path);
            if ($tenant->id_document_path) Storage::disk('public')->delete($tenant->id_document_path);

            $tenant->forceDelete();
        });

        return redirect()->back()->with('success', 'Tenant record permanently deleted and assigned room released.');
    }

    /**
     * Trigger instant rent alert reminder for a tenant.
     */
    public function sendReminder(Tenant $tenant, NotificationService $notificationService)
    {
        $notificationService->dispatchRentDueReminder($tenant, $tenant->remaining_due_days, ['email', 'whatsapp', 'sms']);

        return redirect()->back()->with('success', "Rent reminders dispatched to {$tenant->full_name} via Email, WhatsApp & SMS.");
    }

    /**
     * Export Historical Dossier PDF for a tenant.
     */
    public function dossier($id)
    {
        $tenant = Tenant::withTrashed()->with(['payments.room.block'])->findOrFail($id);

        $pdf = Pdf::loadView('tenants.dossier', [
            'tenant' => $tenant,
            'payments' => $tenant->payments,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("Cyclemat_Tenant_Dossier_{$tenant->id}.pdf");
    }

    /**
     * Resolve room_id from either selected room_id or typed room_number (auto-creating room if needed).
     */
    protected function resolveOrCreateRoom(array $validated): ?int
    {
        if (!empty($validated['room_id'])) {
            return (int) $validated['room_id'];
        }

        $rawRoomNumber = trim((string) ($validated['room_number'] ?? ''));
        if ($rawRoomNumber === '') {
            return null;
        }

        // Clean optional prefixes like "Rm " or "Room "
        $cleanNumber = trim(preg_replace('/^(room|rm\.?)\s*/i', '', $rawRoomNumber));
        if ($cleanNumber === '') {
            $cleanNumber = $rawRoomNumber;
        }

        $query = Room::where('room_number', $cleanNumber);
        if (!empty($validated['block_id'])) {
            $query->where('block_id', $validated['block_id']);
        }
        $existing = $query->first() ?? Room::where('room_number', $cleanNumber)->first();

        if ($existing) {
            return $existing->id;
        }

        // Auto-create room in selected or default block so typing a new room never fails
        $block = !empty($validated['block_id'])
            ? Block::find($validated['block_id'])
            : Block::orderBy('id')->first();

        if (!$block) {
            $block = Block::create([
                'name' => 'Block A',
                'code' => 'A',
                'description' => 'Cyclemat Hostel Block A',
                'total_floors' => 6,
                'default_monthly_price' => 420000,
            ]);
        }

        $inferredFloor = 1;
        if (preg_match('/^(\d)/', $cleanNumber, $matches)) {
            $inferredFloor = max(1, min(20, (int) $matches[1]));
        }

        $room = Room::create([
            'block_id' => $block->id,
            'floor_number' => $inferredFloor,
            'room_number' => $cleanNumber,
            'base_price' => $block->default_monthly_price ?? 420000,
            'custom_price' => null,
            'status' => 'occupied',
            'notes' => 'Auto-created during tenant registration.',
        ]);

        return $room->id;
    }
}

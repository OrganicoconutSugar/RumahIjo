<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\TenantProfile;
use App\Models\User;
use App\Services\PortalActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OwnerTenantController extends Controller
{
    public function index(): Response
    {
        $tenants = User::where('role', 'tenant')->orderByDesc('id')->get();
        $profiles = TenantProfile::whereIn('user_id', $tenants->pluck('id'))->get()->keyBy('user_id');
        $tenancies = DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->whereIn('tenancies.user_id', $tenants->pluck('id'))
            ->whereIn('tenancies.status', ['active', 'pending'])
            ->orderByDesc('tenancies.id')
            ->select('tenancies.*', 'rooms.number as room_number')
            ->get()
            ->groupBy('user_id')
            ->map(fn ($items) => $items->first());

        $mapped = $tenants->map(function (User $tenant) use ($profiles, $tenancies): array {
            /** @var TenantProfile|null $profile */
            $profile = $profiles->get($tenant->id);
            $tenancy = $tenancies->get($tenant->id);

            return [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'email' => $tenant->email,
                'phone' => $tenant->phone,
                'is_active' => (bool) $tenant->is_active,
                'must_change_password' => (bool) $tenant->must_change_password,
                'avatar_url' => $tenant->avatar_path ? '/pemilik/berkas/foto/'.$tenant->id.'?v='.substr(hash('sha256', $tenant->avatar_path), 0, 12) : null,
                'completion' => $profile ? $profile->completion($tenant) : ($tenant->phone ? (int) round(1 / 12 * 100) : 0),
                'has_ktp' => (bool) $profile?->ktp_path,
                'room_number' => $tenancy?->room_number,
                'tenancy_status' => $tenancy?->status,
                'tenancy_end' => $tenancy?->end_date,
            ];
        });

        return Inertia::render('Owner/Tenants', [
            'tenants' => $mapped,
            'availableRooms' => $this->availableRooms(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'room_id' => 'nullable|integer|exists:rooms,id',
            'start_date' => 'required_with:room_id|nullable|date',
            'end_date' => 'required_with:room_id|nullable|date|after_or_equal:start_date',
            'due_day' => 'required_with:room_id|nullable|integer|min:1|max:31',
            'monthly_price' => 'required_with:room_id|nullable|integer|min:1000|max:50000000',
            'deposit_amount' => 'nullable|integer|min:0|max:50000000',
        ]);

        $temporaryPassword = $this->generateTemporaryPassword();

        $tenant = DB::transaction(function () use ($request, $data, $temporaryPassword): User {
            $roomId = ! empty($data['room_id']) ? (int) $data['room_id'] : null;
            if ($roomId !== null) {
                $room = DB::table('rooms')->where('id', $roomId)->where('is_active', true)->lockForUpdate()->first();
                if (! $room || DB::table('tenancies')->where('room_id', $roomId)->where('status', 'active')->exists()) {
                    throw ValidationException::withMessages(['room_id' => 'Kamar yang dipilih tidak tersedia atau sudah memiliki kontrak aktif.']);
                }
            }

            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($temporaryPassword),
                'role' => 'tenant',
                'locale' => 'id',
                'theme' => 'system',
                'is_active' => true,
                'must_change_password' => true,
            ])->save();

            PortalActivity::audit($request->user()->id, 'tenant.created', 'user', $user->id, ['name', 'email', 'phone', 'must_change_password']);

            if ($roomId !== null) {
                $tenancyId = DB::table('tenancies')->insertGetId([
                    'user_id' => $user->id,
                    'room_id' => $roomId,
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'],
                    'due_day' => (int) $data['due_day'],
                    'monthly_price' => (int) $data['monthly_price'],
                    'deposit_amount' => (int) ($data['deposit_amount'] ?? 0),
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('rooms')->where('id', $roomId)->update(['status' => 'occupied', 'updated_at' => now()]);
                PortalActivity::audit($request->user()->id, 'tenancy.created', 'tenancy', $tenancyId, ['room_id', 'start_date', 'end_date', 'monthly_price', 'status']);
            }

            return $user;
        });

        return redirect('/pemilik/penyewa/'.$tenant->id)
            ->with('success', 'Akun penyewa berhasil dibuat. Salin password sementara di bawah untuk diserahkan ke penyewa.')
            ->with('temporary_password', [
                'name' => $tenant->name,
                'email' => $tenant->email,
                'password' => $temporaryPassword,
            ]);
    }

    public function show(User $user): Response
    {
        abort_unless($user->role === 'tenant', 404);

        $model = TenantProfile::where('user_id', $user->id)->first();
        $profile = null;
        if ($model) {
            $profile = $model->toArray();
            $nik = $model->nik;
            $profile['has_nik'] = (bool) $nik;
            $profile['nik_masked'] = $nik ? substr($nik, 0, 4).'••••••••'.substr($nik, -4) : null;
            $profile['ktp_url'] = $model->ktp_path
                ? URL::temporarySignedRoute('owner.ktp', now()->addMinutes(10), ['profile' => $model->id])
                : null;
            $profile['ktp_is_image'] = $model->ktp_path && in_array(strtolower(pathinfo($model->ktp_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true);
        }

        $tenancies = DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->where('tenancies.user_id', $user->id)
            ->orderByDesc('tenancies.id')
            ->select('tenancies.*', 'rooms.number as room_number', 'rooms.floor', 'room_types.name as room_type')
            ->get();

        $invoices = DB::table('invoices')
            ->join('tenancies', 'tenancies.id', '=', 'invoices.tenancy_id')
            ->where('tenancies.user_id', $user->id)
            ->orderByDesc('invoices.due_date')
            ->select('invoices.*')
            ->limit(20)
            ->get();

        return Inertia::render('Owner/TenantDetail', [
            'tenant' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_active' => (bool) $user->is_active,
                'must_change_password' => (bool) $user->must_change_password,
                'avatar_url' => $user->avatar_path ? '/pemilik/berkas/foto/'.$user->id.'?v='.substr(hash('sha256', $user->avatar_path), 0, 12) : null,
            ],
            'profile' => $profile,
            'completion' => $model ? $model->completion($user) : ($user->phone ? (int) round(1 / 12 * 100) : 0),
            'tenancies' => $tenancies,
            'invoices' => $invoices,
            'availableRooms' => $this->availableRooms(),
        ]);
    }

    public function updateProfile(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'tenant', 404);
        $profile = TenantProfile::firstOrNew(['user_id' => $user->id]);

        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'gender' => 'required|in:male,female',
            'birth_place' => 'required|string|max:255',
            'birth_date' => 'required|date|before:today',
            'nik' => ($profile->nik ? 'nullable' : 'required').'|digits:16',
            'phone' => 'required|string|max:30',
            'occupation' => 'required|string|max:255',
            'institution' => 'nullable|string|max:255',
            'origin_address' => 'required|string|max:2000',
            'emergency_name' => 'required|string|max:255',
            'emergency_relation' => 'required|string|max:255',
            'emergency_phone' => 'required|string|max:30',
        ]);

        $phone = $data['phone'];
        unset($data['phone']);
        if (empty($data['nik'])) {
            unset($data['nik']);
        }

        DB::transaction(function () use ($request, $user, $profile, $data, $phone): void {
            $user->forceFill([
                'name' => $data['full_name'],
                'phone' => $phone,
            ])->save();
            $profile->fill($data);
            $changed = array_keys($profile->getDirty());
            $profile->consent_at ??= now();
            $profile->completed_at = $profile->completion($user) === 100 ? ($profile->completed_at ?? now()) : null;
            $profile->save();
            if ($changed !== []) {
                PortalActivity::audit($request->user()->id, 'profile.updated', 'profile', $profile->id, $changed);
            }
        });

        return back()->with('success', 'Biodata penyewa berhasil disimpan.');
    }

    public function uploadKtp(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'tenant', 404);
        $request->validate(['ktp' => 'required|file|mimes:jpg,jpeg,png,pdf|max:3072']);

        $profile = TenantProfile::firstOrNew(['user_id' => $user->id]);
        $oldPath = $profile->ktp_path;
        $path = $request->file('ktp')->store('ktp', 'local');

        try {
            DB::transaction(function () use ($request, $user, $profile, $path): void {
                $profile->ktp_path = $path;
                $profile->consent_at ??= now();
                $profile->completed_at = $profile->completion($user) === 100 ? ($profile->completed_at ?? now()) : null;
                $profile->save();
                PortalActivity::audit($request->user()->id, 'profile.ktp_uploaded', 'profile', $profile->id, ['ktp_path']);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return back()->with('success', 'Salinan KTP penyewa berhasil disimpan secara privat.');
    }

    public function ktp(TenantProfile $profile): StreamedResponse
    {
        abort_unless($profile->ktp_path && Storage::disk('local')->exists($profile->ktp_path), 404);

        return Storage::disk('local')->response(
            $profile->ktp_path,
            'ktp-'.$profile->user_id.'.'.pathinfo($profile->ktp_path, PATHINFO_EXTENSION),
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']
        );
    }

    public function avatar(User $user): StreamedResponse
    {
        abort_unless($user->role === 'tenant' && $user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

        return Storage::disk('local')->response(
            $user->avatar_path,
            null,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']
        );
    }

    public function storeTenancy(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'tenant', 404);
        $data = $request->validate([
            'room_id' => 'required|integer|exists:rooms,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'due_day' => 'required|integer|min:1|max:31',
            'monthly_price' => 'required|integer|min:1000|max:50000000',
            'deposit_amount' => 'nullable|integer|min:0|max:50000000',
            'status' => 'required|in:active,pending',
        ]);

        DB::transaction(function () use ($request, $user, $data): void {
            $roomId = (int) $data['room_id'];
            $room = DB::table('rooms')->where('id', $roomId)->where('is_active', true)->lockForUpdate()->first();
            abort_unless($room !== null, 404);

            if ($data['status'] === 'active') {
                if (DB::table('tenancies')->where('user_id', $user->id)->where('status', 'active')->exists()) {
                    throw ValidationException::withMessages(['status' => 'Penyewa ini masih memiliki kontrak aktif. Akhiri kontrak sebelumnya terlebih dahulu.']);
                }
                if (DB::table('tenancies')->where('room_id', $roomId)->where('status', 'active')->exists()) {
                    throw ValidationException::withMessages(['room_id' => 'Kamar '.$room->number.' masih ditempati kontrak aktif lain.']);
                }
            }

            $tenancyId = DB::table('tenancies')->insertGetId([
                'user_id' => $user->id,
                'room_id' => $roomId,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'due_day' => (int) $data['due_day'],
                'monthly_price' => (int) $data['monthly_price'],
                'deposit_amount' => (int) ($data['deposit_amount'] ?? 0),
                'status' => $data['status'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($data['status'] === 'active') {
                DB::table('rooms')->where('id', $roomId)->update(['status' => 'occupied', 'updated_at' => now()]);
            }

            PortalActivity::audit($request->user()->id, 'tenancy.created', 'tenancy', $tenancyId, ['room_id', 'start_date', 'end_date', 'monthly_price', 'status']);
        });

        return back()->with('success', 'Kontrak sewa berhasil ditambahkan.');
    }

    public function updateTenancy(Request $request, int $tenancy): RedirectResponse
    {
        $existing = DB::table('tenancies')->where('id', $tenancy)->first();
        abort_unless($existing !== null, 404);

        $data = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'due_day' => 'required|integer|min:1|max:31',
            'monthly_price' => 'required|integer|min:1000|max:50000000',
            'deposit_amount' => 'nullable|integer|min:0|max:50000000',
            'status' => 'required|in:active,pending,ended',
        ]);

        DB::transaction(function () use ($request, $tenancy, $data): void {
            $locked = DB::table('tenancies')->where('id', $tenancy)->lockForUpdate()->first();
            abort_unless($locked !== null, 404);

            if ($data['status'] === 'active' && $locked->status !== 'active') {
                if (DB::table('tenancies')->where('user_id', $locked->user_id)->where('status', 'active')->where('id', '!=', $tenancy)->exists()) {
                    throw ValidationException::withMessages(['status' => 'Penyewa ini masih memiliki kontrak aktif lain.']);
                }
                if (DB::table('tenancies')->where('room_id', $locked->room_id)->where('status', 'active')->where('id', '!=', $tenancy)->exists()) {
                    throw ValidationException::withMessages(['status' => 'Kamar ini sudah memiliki kontrak aktif lain.']);
                }
            }

            DB::table('tenancies')->where('id', $tenancy)->update([
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'due_day' => (int) $data['due_day'],
                'monthly_price' => (int) $data['monthly_price'],
                'deposit_amount' => (int) ($data['deposit_amount'] ?? 0),
                'status' => $data['status'],
                'updated_at' => now(),
            ]);

            if ($data['status'] === 'active') {
                DB::table('rooms')->where('id', $locked->room_id)->update(['status' => 'occupied', 'updated_at' => now()]);
            } elseif ($locked->status === 'active' || $data['status'] === 'ended') {
                $stillOccupied = DB::table('tenancies')->where('room_id', $locked->room_id)->where('status', 'active')->exists();
                if (! $stillOccupied) {
                    DB::table('rooms')->where('id', $locked->room_id)->update(['status' => 'available', 'updated_at' => now()]);
                }
            }

            PortalActivity::audit($request->user()->id, 'tenancy.updated', 'tenancy', $tenancy, ['start_date', 'end_date', 'due_day', 'monthly_price', 'deposit_amount', 'status']);
        });

        return back()->with('success', 'Kontrak sewa berhasil diperbarui.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'tenant', 404);
        $temporaryPassword = $this->generateTemporaryPassword();

        DB::transaction(function () use ($request, $user, $temporaryPassword): void {
            $user->forceFill([
                'password' => Hash::make($temporaryPassword),
                'must_change_password' => true,
            ])->save();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            PortalActivity::audit($request->user()->id, 'tenant.password_reset', 'user', $user->id, ['password', 'must_change_password']);
        });

        return back()
            ->with('success', 'Password sementara baru berhasil dibuat. Penyewa wajib mengganti password saat login pertama.')
            ->with('temporary_password', [
                'name' => $user->name,
                'email' => $user->email,
                'password' => $temporaryPassword,
            ]);
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'tenant', 404);
        $data = $request->validate(['is_active' => 'required|boolean']);

        DB::transaction(function () use ($request, $user, $data): void {
            $isActive = (bool) $data['is_active'];
            $user->forceFill(['is_active' => $isActive])->save();
            if (! $isActive && Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            PortalActivity::audit($request->user()->id, 'tenant.status_updated', 'user', $user->id, ['is_active']);
        });

        return back()->with('success', $data['is_active'] ? 'Akun penyewa diaktifkan kembali.' : 'Akun penyewa dinonaktifkan.');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function availableRooms()
    {
        return DB::table('rooms')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->where('rooms.is_active', true)
            ->where('rooms.status', 'available')
            ->orderBy('rooms.number')
            ->select('rooms.id', 'rooms.number', 'rooms.floor', 'room_types.name as room_type', 'room_types.price_monthly')
            ->get()
            ->map(fn (object $r): array => [
                'id' => (int) $r->id,
                'number' => $r->number,
                'floor' => (int) $r->floor,
                'room_type' => $r->room_type,
                'price_monthly' => (int) $r->price_monthly,
            ]);
    }

    private function generateTemporaryPassword(): string
    {
        return 'Rij#'.Str::password(8, letters: true, numbers: true, symbols: false);
    }
}

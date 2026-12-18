<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\TenantProfile;
use App\Models\User;
use App\Services\PortalActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class OwnerTenantController extends Controller
{
    public function index(): JsonResponse
    {
        $tenants = User::query()
            ->where('role', 'tenant')
            ->orderBy('name')
            ->get();

        $activeTenancies = DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->where('tenancies.status', 'active')
            ->select('tenancies.user_id', 'tenancies.id as tenancy_id', 'tenancies.end_date', 'tenancies.monthly_price', 'rooms.number as room_number')
            ->get()
            ->keyBy('user_id');

        $data = $tenants->map(function (User $tenant) use ($activeTenancies): array {
            $tenancy = $activeTenancies->get($tenant->id);

            return [
                ...(new UserResource($tenant))->resolve(),
                'active_tenancy' => $tenancy ? [
                    'id' => (int) $tenancy->tenancy_id,
                    'room_number' => $tenancy->room_number,
                    'monthly_price' => (int) $tenancy->monthly_price,
                    'end_date' => $tenancy->end_date,
                ] : null,
            ];
        })->values();

        return response()->json([
            'data' => $data,
        ]);
    }

    public function show(User $user): JsonResponse
    {
        abort_unless($user->role === 'tenant', 404);

        $profile = TenantProfile::query()->where('user_id', $user->id)->first();
        $tenancies = DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->where('tenancies.user_id', $user->id)
            ->orderByDesc('tenancies.id')
            ->select('tenancies.id', 'tenancies.status', 'tenancies.start_date', 'tenancies.end_date', 'tenancies.due_day', 'tenancies.monthly_price', 'tenancies.deposit_amount', 'rooms.number as room_number')
            ->get();

        $maskedNik = null;
        if ($profile && is_string($profile->nik) && strlen($profile->nik) >= 8) {
            $maskedNik = substr($profile->nik, 0, 4).str_repeat('*', max(0, strlen($profile->nik) - 8)).substr($profile->nik, -4);
        }

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'profile' => $profile ? [
                    'full_name' => $profile->full_name,
                    'gender' => $profile->gender,
                    'birth_place' => $profile->birth_place,
                    'birth_date' => $profile->birth_date,
                    'nik_masked' => $maskedNik,
                    'occupation' => $profile->occupation,
                    'institution' => $profile->institution,
                    'origin_address' => $profile->origin_address,
                    'emergency_name' => $profile->emergency_name,
                    'emergency_relation' => $profile->emergency_relation,
                    'emergency_phone' => $profile->emergency_phone,
                    'has_ktp' => (bool) $profile->getRawOriginal('ktp_path'),
                    'completion' => $profile->completion($user),
                ] : null,
                'tenancies' => $tenancies,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', Password::min(8)],
        ]);

        $tenant = DB::transaction(function () use ($request, $data): User {
            $created = new User;
            $created->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'role' => 'tenant',
                'is_active' => true,
                'must_change_password' => true,
            ])->save();

            PortalActivity::audit($request->user()->id, 'tenant.created', 'user', $created->id, ['name', 'email', 'phone']);

            return $created;
        });

        return response()->json([
            'message' => 'Akun penyewa berhasil dibuat.',
            'data' => new UserResource($tenant),
        ], 201);
    }
}

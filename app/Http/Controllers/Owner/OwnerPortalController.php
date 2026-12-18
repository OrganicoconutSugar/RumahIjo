<?php

namespace App\Http\Controllers\Owner;

use App\Console\Commands\RemindInvoices;
use App\Console\Commands\SendOwnerBillingDigest;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\PortalActivity;
use App\Services\PortalSettings;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class OwnerPortalController extends Controller
{
    public function dashboard(): Response
    {
        $roomStats = DB::table('rooms')
            ->where('is_active', true)
            ->selectRaw("
                count(*) as total,
                sum(case when status = 'occupied' then 1 else 0 end) as occupied,
                sum(case when status = 'available' then 1 else 0 end) as available,
                sum(case when status = 'maintenance' then 1 else 0 end) as maintenance
            ")
            ->first();

        $invoiceStats = DB::table('invoices')
            ->whereIn('status', ['unpaid', 'overdue', 'pending'])
            ->selectRaw("
                count(*) as count,
                coalesce(sum(amount), 0) as total,
                sum(case when status = 'overdue' then 1 else 0 end) as overdue_count
            ")
            ->first();

        $pendingModels = Payment::with(['invoice', 'invoices'])
            ->where('status', 'pending')
            ->latest('id')
            ->limit(5)
            ->get();

        $tenancyContext = DB::table('tenancies')
            ->join('users', 'users.id', '=', 'tenancies.user_id')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->select('tenancies.id', 'users.name as tenant_name', 'rooms.number as room_number')
            ->get()
            ->keyBy('id');

        $pendingPayments = $pendingModels->map(function (Payment $p) use ($tenancyContext): array {
            $covered = $p->invoices->isNotEmpty() ? $p->invoices : collect([$p->invoice])->filter();
            $first = $covered->first();
            $ctx = $first ? $tenancyContext->get($first->tenancy_id) : null;

            return [
                'id' => $p->id,
                'gross_amount' => (int) $p->gross_amount,
                'tenant_name' => $ctx?->tenant_name ?? 'Penyewa',
                'room_number' => $ctx?->room_number,
                'invoice_count' => $covered->count(),
                'numbers' => $covered->pluck('number')->implode(', '),
                'submitted_at' => ($p->submitted_at ?? $p->created_at)?->toIso8601String(),
            ];
        });

        $recentTickets = DB::table('tickets')
            ->join('users', 'users.id', '=', 'tickets.user_id')
            ->whereIn('tickets.status', ['open', 'in_progress'])
            ->orderByDesc('tickets.last_message_at')
            ->limit(5)
            ->select('tickets.id', 'tickets.subject', 'tickets.category', 'tickets.priority', 'tickets.status', 'tickets.last_message_at', 'users.name as tenant_name')
            ->get();

        $recentAudits = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->orderByDesc('audit_logs.id')
            ->limit(8)
            ->select('audit_logs.*', 'users.name as actor_name')
            ->get()
            ->map(fn (object $log): array => [
                'id' => (int) $log->id,
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => (int) $log->subject_id,
                'actor_name' => $log->actor_name ?? 'Sistem',
                'changed_fields' => json_decode($log->changed_fields ?? '[]', true) ?: [],
                'created_at' => $log->created_at,
            ]);

        return Inertia::render('Owner/Dashboard', [
            'metrics' => [
                'rooms_total' => (int) ($roomStats->total ?? 0),
                'rooms_occupied' => (int) ($roomStats->occupied ?? 0),
                'rooms_available' => (int) ($roomStats->available ?? 0),
                'rooms_maintenance' => (int) ($roomStats->maintenance ?? 0),
                'pending_payments_count' => Payment::where('status', 'pending')->count(),
                'pending_payments_total' => (int) Payment::where('status', 'pending')->sum('gross_amount'),
                'outstanding_count' => (int) ($invoiceStats->count ?? 0),
                'outstanding_total' => (int) ($invoiceStats->total ?? 0),
                'overdue_count' => (int) ($invoiceStats->overdue_count ?? 0),
                'active_tickets_count' => DB::table('tickets')->whereIn('status', ['open', 'in_progress'])->count(),
            ],
            'pendingPayments' => $pendingPayments,
            'recentTickets' => $recentTickets,
            'recentAudits' => $recentAudits,
        ]);
    }

    public function announcements(): Response
    {
        $items = DB::table('announcements')
            ->join('users', 'users.id', '=', 'announcements.author_id')
            ->orderByDesc('announcements.published_at')
            ->orderByDesc('announcements.id')
            ->select('announcements.*', 'users.name as author_name')
            ->get();

        return Inertia::render('Owner/Announcements', ['announcements' => $items]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'body' => 'required|string|max:5000',
            'expires_at' => 'nullable|date|after:today',
        ]);

        DB::transaction(function () use ($request, $data): void {
            $id = DB::table('announcements')->insertGetId([
                'author_id' => $request->user()->id,
                'title' => $data['title'],
                'body' => $data['body'],
                'published_at' => now(),
                'expires_at' => ! empty($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            PortalActivity::audit($request->user()->id, 'announcement.created', 'announcement', $id, ['title', 'body', 'expires_at']);
        });

        return back()->with('success', 'Pengumuman berhasil dipublikasikan ke dashboard penyewa.');
    }

    public function destroyAnnouncement(Request $request, int $announcement): RedirectResponse
    {
        $existing = DB::table('announcements')->where('id', $announcement)->first();
        abort_unless($existing !== null, 404);

        DB::transaction(function () use ($request, $announcement): void {
            DB::table('announcements')->where('id', $announcement)->delete();
            PortalActivity::audit($request->user()->id, 'announcement.deleted', 'announcement', $announcement, []);
        });

        return back()->with('success', 'Pengumuman berhasil dihapus.');
    }

    public function audit(Request $request): Response
    {
        $prefix = preg_replace('/[^a-z0-9_-]/i', '', trim((string) $request->query('filter', ''))) ?? '';
        $query = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->orderByDesc('audit_logs.id')
            ->select('audit_logs.*', 'users.name as actor_name', 'users.role as actor_role');

        if ($prefix !== '' && $prefix !== 'all') {
            $query->where('audit_logs.action', 'like', $prefix.'.%');
        }

        $logs = $query->limit(150)->get()->map(fn (object $log): array => [
            'id' => (int) $log->id,
            'action' => $log->action,
            'subject_type' => $log->subject_type,
            'subject_id' => (int) $log->subject_id,
            'actor_name' => $log->actor_name ?? 'Sistem',
            'actor_role' => $log->actor_role,
            'changed_fields' => json_decode($log->changed_fields ?? '[]', true) ?: [],
            'created_at' => $log->created_at,
        ]);

        return Inertia::render('Owner/Audit', [
            'logs' => $logs,
            'activeFilter' => $prefix !== '' ? $prefix : 'all',
        ]);
    }

    public function settings(Request $request): Response
    {
        return Inertia::render('Owner/Settings', [
            'user' => $request->user()->portalData(),
            'reminderSettings' => PortalSettings::reminderConfig(),
            'schedulerStatus' => PortalSettings::schedulerStatus(),
            'mailDriver' => (string) config('mail.default', 'log'),
            'ownerEmailNotifications' => (bool) $request->user()->email_invoice_notifications,
        ]);
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reminder_enabled' => 'required|boolean',
            'owner_digest_enabled' => 'required|boolean',
            'email_invoice_notifications' => 'required|boolean',
            'reminder_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'reminder_days_before' => 'present|array|max:15',
            'reminder_days_before.*' => 'integer|min:0|max:30',
            'overdue_reminder_days' => 'present|array|max:15',
            'overdue_reminder_days.*' => 'integer|min:1|max:60',
        ]);

        DB::transaction(function () use ($request, $data): void {
            PortalSettings::saveReminderConfig($data);
            $request->user()->forceFill([
                'email_invoice_notifications' => (bool) $data['email_invoice_notifications'],
            ])->save();
            PortalActivity::audit(
                $request->user()->id,
                'settings.notifications_updated',
                'setting',
                1,
                ['reminder_enabled', 'owner_digest_enabled', 'email_invoice_notifications', 'reminder_time', 'reminder_days_before', 'overdue_reminder_days']
            );
        });

        return back()->with('success', 'Pengaturan notifikasi & jadwal cron berhasil disimpan.');
    }

    public function runRemindersNow(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => 'nullable|in:send,dry_run',
        ]);
        $mode = $data['mode'] ?? 'send';

        if ($mode === 'dry_run') {
            $overdueToMark = Invoice::where('status', 'unpaid')->whereDate('due_date', '<', today())->count();
            $reminders = RemindInvoices::collectReminders();
            $digest = SendOwnerBillingDigest::preview($request->user()->id);

            return back()
                ->with('success', 'Simulasi selesai diperiksa — tidak ada notifikasi yang dikirim.')
                ->with('simulation_result', [
                    'checked_at' => now()->toIso8601String(),
                    'overdue_to_mark' => $overdueToMark,
                    'reminders' => $reminders,
                    'owner_digest' => $digest,
                ]);
        }

        Artisan::call('invoices:mark-overdue');
        Artisan::call('invoices:remind', ['--force' => true]);
        Artisan::call('invoices:owner-digest', ['--force' => true]);

        PortalActivity::audit($request->user()->id, 'billing.reminders_run_manually', 'setting', 1, ['mark_overdue', 'remind', 'owner_digest']);

        return back()->with('success', 'Pengecekan jatuh tempo dan pengingat berhasil dijalankan.');
    }

    public function readNotification(Request $request, string $notification): RedirectResponse
    {
        $item = $request->user()->notifications()->where('id', $notification)->firstOrFail();
        $item->markAsRead();

        return back();
    }

    public function theme(Request $request): RedirectResponse
    {
        $data = $request->validate(['theme' => 'required|in:light,dark,system']);
        $request->user()->forceFill($data)->save();

        return back()->with('success', 'Preferensi tema diperbarui.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), 'different:current_password'],
        ]);

        DB::transaction(function () use ($request, $data): void {
            $request->user()->forceFill([
                'password' => Hash::make($data['password']),
                'must_change_password' => false,
            ])->save();
            PortalActivity::audit($request->user()->id, 'account.password_changed', 'user', $request->user()->id, ['password']);
        });

        $request->session()->regenerate();

        return back()->with('success', 'Password akun pemilik berhasil diperbarui.');
    }
}

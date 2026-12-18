<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PortalActivity;
use App\Services\PortalSettings;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendOwnerBillingDigest extends Command
{
    protected $signature = 'invoices:owner-digest
        {--dry-run : Tampilkan ringkasan tanpa mengirim notifikasi}
        {--force : Jalankan meskipun ringkasan pemilik sedang dinonaktifkan di pengaturan}';

    protected $description = 'Kirim 1 ringkasan harian ke pemilik bila ada tagihan jatuh tempo hari ini atau terlambat';

    /**
     * @return array{
     *     overdue_count: int,
     *     due_today_count: int,
     *     total_amount: int,
     *     title: string,
     *     body: string,
     *     event_key: string,
     *     already_sent: bool
     * }|null
     */
    public static function preview(?int $ownerId = null): ?array
    {
        $today = today();

        $dueInvoices = DB::table('invoices')
            ->whereIn('invoices.status', ['unpaid', 'overdue'])
            ->whereDate('invoices.due_date', '<=', $today)
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('payments')
                    ->leftJoin('invoice_payment', 'invoice_payment.payment_id', '=', 'payments.id')
                    ->where('payments.status', 'pending')
                    ->where(function ($match): void {
                        $match->whereColumn('payments.invoice_id', 'invoices.id')
                            ->orWhereColumn('invoice_payment.invoice_id', 'invoices.id');
                    });
            })
            ->select('invoices.id', 'invoices.amount', 'invoices.due_date')
            ->get();

        if ($dueInvoices->isEmpty()) {
            return null;
        }

        $overdueCount = 0;
        $dueTodayCount = 0;
        $totalAmount = 0;

        foreach ($dueInvoices as $invoice) {
            $dueDate = Carbon::parse($invoice->due_date)->startOfDay();
            if ($dueDate->lt($today)) {
                $overdueCount++;
            } else {
                $dueTodayCount++;
            }
            $totalAmount += (int) $invoice->amount;
        }

        $parts = [];
        if ($overdueCount > 0) {
            $parts[] = $overdueCount.' tagihan terlambat';
        }
        if ($dueTodayCount > 0) {
            $parts[] = $dueTodayCount.' tagihan jatuh tempo hari ini';
        }

        $eventKey = 'owner-billing-digest-'.$today->toDateString();
        $alreadySent = $ownerId !== null && DB::table('notification_deliveries')
            ->where('user_id', $ownerId)
            ->where('event_key', $eventKey)
            ->exists();

        return [
            'overdue_count' => $overdueCount,
            'due_today_count' => $dueTodayCount,
            'total_amount' => $totalAmount,
            'title' => 'Ringkasan tenggat tagihan harian',
            'body' => 'Terdapat '.implode(' dan ', $parts).' dengan total Rp'.number_format($totalAmount, 0, ',', '.').'.',
            'event_key' => $eventKey,
            'already_sent' => $alreadySent,
        ];
    }

    public function handle(): int
    {
        $config = PortalSettings::reminderConfig();
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        if (! $config['owner_digest_enabled'] && ! $force && ! $dryRun) {
            $this->info('Ringkasan harian pemilik sedang dinonaktifkan di pengaturan.');

            return self::SUCCESS;
        }

        $digest = self::preview();
        if ($digest === null) {
            $summary = 'Tidak ada tagihan jatuh tempo hari ini atau terlambat.';
            if (! $dryRun) {
                PortalSettings::recordTaskRun('owner_digest', $summary);
            }
            $this->info($summary);

            return self::SUCCESS;
        }

        $owners = User::where('role', 'owner')->where('is_active', true)->pluck('id');

        if ($dryRun) {
            $this->line("[DRY-RUN] {$owners->count()} pemilik · {$digest['title']} — {$digest['body']}");

            return self::SUCCESS;
        }

        foreach ($owners as $ownerId) {
            PortalActivity::notify((int) $ownerId, $digest['event_key'], $digest['title'], $digest['body'], '/pemilik/pembayaran');
        }

        $summary = 'Ringkasan harian diproses untuk '.$owners->count().' pemilik.';
        PortalSettings::recordTaskRun('owner_digest', $summary);
        $this->info($summary);

        return self::SUCCESS;
    }
}

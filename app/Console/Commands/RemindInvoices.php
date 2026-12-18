<?php

namespace App\Console\Commands;

use App\Services\PortalActivity;
use App\Services\PortalSettings;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RemindInvoices extends Command
{
    protected $signature = 'invoices:remind
        {--dry-run : Tampilkan daftar pengingat tanpa mengirim notifikasi}
        {--force : Jalankan meskipun pengingat otomatis sedang dinonaktifkan di pengaturan}';

    protected $description = 'Kirim pengingat tagihan bertahap berdasarkan sisa hari menuju jatuh tempo dan keterlambatan';

    /**
     * @param  array<string, mixed>|null  $overrideConfig
     * @return list<array{
     *     invoice_id: int,
     *     number: string,
     *     room_number: ?string,
     *     tenant_name: string,
     *     user_id: int,
     *     amount: int,
     *     due_date: string,
     *     days_until_due: int,
     *     stage_label: string,
     *     event_key: string,
     *     title: string,
     *     body: string,
     *     already_sent: bool
     * }>
     */
    public static function collectReminders(?array $overrideConfig = null): array
    {
        $config = $overrideConfig ?? PortalSettings::reminderConfig();
        $daysBefore = array_map('intval', (array) ($config['reminder_days_before'] ?? [5, 3, 1, 0]));
        $overdueDays = array_map('intval', (array) ($config['overdue_reminder_days'] ?? [1, 3, 7]));
        $today = today();

        $candidates = DB::table('invoices')
            ->join('tenancies', 'tenancies.id', '=', 'invoices.tenancy_id')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->join('users', 'users.id', '=', 'tenancies.user_id')
            ->whereIn('invoices.status', ['unpaid', 'overdue'])
            ->where('users.is_active', true)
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
            ->orderBy('invoices.due_date')
            ->orderBy('invoices.id')
            ->select(
                'invoices.id',
                'invoices.number',
                'invoices.amount',
                'invoices.due_date',
                'invoices.status',
                'tenancies.user_id',
                'rooms.number as room_number',
                'users.name as tenant_name'
            )
            ->get();

        $deliveries = DB::table('notification_deliveries')
            ->whereIn('user_id', $candidates->pluck('user_id')->unique()->values())
            ->select('user_id', 'event_key')
            ->get()
            ->mapWithKeys(fn (object $d): array => [$d->user_id.'|'.$d->event_key => true]);

        $items = [];

        foreach ($candidates as $invoice) {
            $dueDate = Carbon::parse($invoice->due_date)->startOfDay();
            $daysUntilDue = (int) $today->diffInDays($dueDate, false);
            $amountLabel = 'Rp'.number_format((int) $invoice->amount, 0, ',', '.');
            $dueFormatted = $dueDate->format('d-m-Y');
            $roomSuffix = $invoice->room_number ? ' (Kamar '.$invoice->room_number.')' : '';

            $key = null;
            $title = null;
            $body = null;
            $stageLabel = null;
            $alreadySent = false;

            if ($invoice->status === 'unpaid' && $daysUntilDue >= 0 && in_array($daysUntilDue, $daysBefore, true)) {
                $key = 'invoice-reminder-'.$invoice->id.'-before-'.$daysUntilDue;
                $alreadySent = isset($deliveries[$invoice->user_id.'|'.$key]);

                if ($daysUntilDue > 1) {
                    $stageLabel = 'H-'.$daysUntilDue;
                    $title = 'Pengingat tagihan · Sisa '.$daysUntilDue.' hari';
                    $body = 'Tagihan '.$invoice->number.$roomSuffix.' sebesar '.$amountLabel.' jatuh tempo '.$daysUntilDue.' hari lagi pada '.$dueFormatted.'.';
                } elseif ($daysUntilDue === 1) {
                    $stageLabel = 'H-1';
                    $title = 'Besok jatuh tempo';
                    $body = 'Tagihan '.$invoice->number.$roomSuffix.' sebesar '.$amountLabel.' jatuh tempo besok ('.$dueFormatted.'). Segera selesaikan pembayaran via QRIS.';
                } else {
                    $stageLabel = 'Hari H';
                    $title = 'Jatuh tempo hari ini';
                    $body = 'Hari ini batas akhir pembayaran tagihan '.$invoice->number.$roomSuffix.' sebesar '.$amountLabel.'.';
                }
            } elseif ($daysUntilDue < 0) {
                $daysOverdue = abs($daysUntilDue);
                if (in_array($daysOverdue, $overdueDays, true)) {
                    $key = 'invoice-reminder-'.$invoice->id.'-overdue-'.$daysOverdue;
                    $alreadySent = isset($deliveries[$invoice->user_id.'|'.$key])
                        || ($daysOverdue === 1 && isset($deliveries[$invoice->user_id.'|invoice-overdue-'.$invoice->id]));

                    $stageLabel = 'H+'.$daysOverdue;
                    $title = 'Tagihan terlambat '.$daysOverdue.' hari';
                    $body = 'Tagihan '.$invoice->number.$roomSuffix.' sebesar '.$amountLabel.' telah melewati jatuh tempo '.$daysOverdue.' hari ('.$dueFormatted.').';
                }
            }

            if ($key === null || $title === null || $body === null || $stageLabel === null) {
                continue;
            }

            $items[] = [
                'invoice_id' => (int) $invoice->id,
                'number' => (string) $invoice->number,
                'room_number' => $invoice->room_number ? (string) $invoice->room_number : null,
                'tenant_name' => (string) $invoice->tenant_name,
                'user_id' => (int) $invoice->user_id,
                'amount' => (int) $invoice->amount,
                'due_date' => $dueDate->toDateString(),
                'days_until_due' => $daysUntilDue,
                'stage_label' => $stageLabel,
                'event_key' => $key,
                'title' => $title,
                'body' => $body,
                'already_sent' => $alreadySent,
            ];
        }

        return $items;
    }

    public function handle(): int
    {
        $config = PortalSettings::reminderConfig();
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        if (! $config['reminder_enabled'] && ! $force && ! $dryRun) {
            $this->info('Pengingat otomatis sedang dinonaktifkan di pengaturan pemilik.');

            return self::SUCCESS;
        }

        $items = self::collectReminders($config);
        $sent = 0;

        foreach ($items as $item) {
            if ($item['already_sent']) {
                if ($dryRun) {
                    $this->line("[SUDAH TERKIRIM] {$item['tenant_name']} ({$item['stage_label']}) · {$item['title']}");
                }

                continue;
            }

            if ($dryRun) {
                $this->line("[DRY-RUN] {$item['tenant_name']} ({$item['stage_label']}) · {$item['title']} — {$item['body']}");
                $sent++;

                continue;
            }

            PortalActivity::notify($item['user_id'], $item['event_key'], $item['title'], $item['body'], '/penyewa/pembayaran/'.$item['invoice_id']);
            $sent++;
        }

        $summary = $sent.' pengingat tagihan '.($dryRun ? 'terdeteksi (dry-run).' : 'dikirim.');
        if (! $dryRun) {
            PortalSettings::recordTaskRun('remind', $summary);
        }

        $this->info($summary);

        return self::SUCCESS;
    }
}

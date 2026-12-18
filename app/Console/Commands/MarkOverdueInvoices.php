<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\PortalActivity;
use App\Services\PortalSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MarkOverdueInvoices extends Command
{
    protected $signature = 'invoices:mark-overdue';

    protected $description = 'Tandai tagihan belum dibayar yang melewati jatuh tempo';

    public function handle(): int
    {
        $marked = 0;

        foreach (Invoice::where('status', 'unpaid')->whereDate('due_date', '<', today())->get() as $invoice) {
            DB::transaction(function () use ($invoice, &$marked): void {
                $item = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
                if (! $item || $item->status !== 'unpaid' || $item->hasPendingPayment()) {
                    return;
                }

                $item->status = 'overdue';
                $item->save();
                $marked++;

                $context = DB::table('tenancies')
                    ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
                    ->where('tenancies.id', $item->tenancy_id)
                    ->select('tenancies.user_id', 'rooms.number as room_number')
                    ->first();

                if (! $context) {
                    return;
                }

                $amountLabel = 'Rp'.number_format((int) $item->amount, 0, ',', '.');
                $dueFormatted = $item->due_date->format('d-m-Y');
                $roomSuffix = $context->room_number ? ' (Kamar '.$context->room_number.')' : '';

                PortalActivity::notify(
                    (int) $context->user_id,
                    'invoice-overdue-'.$item->id,
                    'Tagihan terlambat',
                    'Tagihan '.$item->number.$roomSuffix.' sebesar '.$amountLabel.' sudah melewati jatuh tempo ('.$dueFormatted.').',
                    '/penyewa/pembayaran/'.$item->id
                );
            });
        }

        $summary = $marked.' tagihan ditandai terlambat.';
        PortalSettings::recordTaskRun('mark_overdue', $summary);
        $this->info($summary);

        return self::SUCCESS;
    }
}

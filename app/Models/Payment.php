<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class Payment extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['proof_path', 'raw_notification'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(Invoice::class, 'invoice_payment')->withPivot('amount')->withTimestamps();
    }

    /** @return list<int> */
    public function coveredInvoiceIds(): array
    {
        $ids = DB::table('invoice_payment')
            ->where('payment_id', $this->id)
            ->orderBy('invoice_id')
            ->pluck('invoice_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($ids !== []) {
            return $ids;
        }

        return $this->invoice_id ? [(int) $this->invoice_id] : [];
    }

    protected function casts(): array
    {
        return [
            'is_simulation' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'gross_amount' => 'integer',
            'raw_notification' => 'array',
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'paid_at' => 'datetime:Y-m-d H:i:s',
            'amount' => 'integer',
            'rent_amount' => 'integer',
            'water_amount' => 'integer',
            'water_usage_m3' => 'float',
            'electricity_amount' => 'integer',
            'electricity_usage_kwh' => 'float',
            'late_fee_amount' => 'integer',
        ];
    }

    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(Payment::class, 'invoice_payment')->withPivot('amount')->withTimestamps();
    }

    public function hasPendingPayment(): bool
    {
        return Payment::query()
            ->where('status', 'pending')
            ->where(fn ($q) => $q->where('invoice_id', $this->id)->orWhereHas('invoices', fn ($iq) => $iq->whereKey($this->id)))
            ->exists();
    }

    /** @return Collection<int, Payment> */
    public function relatedPayments(): Collection
    {
        return Payment::query()
            ->withCount('invoices')
            ->where(fn ($q) => $q->where('invoice_id', $this->id)->orWhereHas('invoices', fn ($iq) => $iq->whereKey($this->id)))
            ->latest('id')
            ->get();
    }

    public function tenantId(): ?int
    {
        return DB::table('tenancies')->where('id', $this->tenancy_id)->value('user_id');
    }
}

<?php

namespace App\Http\Resources\V1;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'tenancy_id' => (int) $this->tenancy_id,
            'number' => $this->number,
            'type' => $this->type,
            'period_start' => $this->period_start?->format('Y-m-d'),
            'period_end' => $this->period_end?->format('Y-m-d'),
            'due_date' => $this->due_date?->format('Y-m-d'),
            'amount' => (int) $this->amount,
            'rent_amount' => (int) ($this->rent_amount ?? 0),
            'water_amount' => (int) ($this->water_amount ?? 0),
            'water_usage_m3' => $this->water_usage_m3 !== null ? (float) $this->water_usage_m3 : null,
            'electricity_amount' => (int) ($this->electricity_amount ?? 0),
            'electricity_usage_kwh' => $this->electricity_usage_kwh !== null ? (float) $this->electricity_usage_kwh : null,
            'late_fee_amount' => (int) ($this->late_fee_amount ?? 0),
            'status' => $this->status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources\V1;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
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
            'invoice_id' => $this->invoice_id ? (int) $this->invoice_id : null,
            'order_id' => $this->order_id,
            'gateway' => $this->gateway,
            'payment_type' => $this->payment_type,
            'gross_amount' => (int) $this->gross_amount,
            'status' => $this->status,
            'is_simulation' => (bool) $this->is_simulation,
            'review_note' => $this->review_note,
            'has_proof' => (bool) $this->getRawOriginal('proof_path'),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->role === 'owner';
    }

    /**
     * @return array<string, array<int, string>|string>
     */
    public function rules(): array
    {
        return [
            'tenancy_id' => ['required', 'integer', 'exists:tenancies,id'],
            'type' => ['required', 'in:rent,water,electricity,deposit'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'due_date' => ['required', 'date'],
            'rent_amount' => ['nullable', 'integer', 'min:0', 'max:50000000'],
            'water_amount' => ['nullable', 'integer', 'min:0', 'max:50000000'],
            'water_usage_m3' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'electricity_amount' => ['nullable', 'integer', 'min:0', 'max:50000000'],
            'electricity_usage_kwh' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'late_fee_amount' => ['nullable', 'integer', 'min:0', 'max:50000000'],
            'deposit_total' => ['nullable', 'integer', 'min:0', 'max:50000000'],
        ];
    }
}

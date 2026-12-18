<?php

namespace App\Http\Requests\Api;

use App\Models\ComputerComponent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateComputerComponentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('patch') ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$presence, 'string', 'min:2', 'max:150'],
            'type' => [...$presence, 'string', Rule::in(ComputerComponent::TYPES)],
            'price' => [...$presence, 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama komponen wajib diisi.',
            'name.min' => 'Nama komponen minimal 2 karakter.',
            'name.max' => 'Nama komponen maksimal 150 karakter.',
            'type.required' => 'Tipe komponen wajib diisi.',
            'type.in' => 'Tipe komponen harus salah satu dari: '.implode(', ', ComputerComponent::TYPES).'.',
            'price.required' => 'Harga komponen wajib diisi.',
            'price.integer' => 'Harga komponen harus berupa bilangan bulat.',
            'price.min' => 'Harga komponen tidak boleh bernilai negatif.',
        ];
    }
}

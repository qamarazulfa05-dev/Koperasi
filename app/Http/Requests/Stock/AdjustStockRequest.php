<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

final class AdjustStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quantity_change' => [
                'required',
                'integer',
                'not_in:0',
                'min:-1000000',
                'max:1000000',
            ],
            'note' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantity_change.not_in' => 'Jumlah koreksi tidak boleh nol.',
            'note.required' => 'Alasan koreksi wajib diisi.',
        ];
    }
}

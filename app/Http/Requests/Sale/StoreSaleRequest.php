<?php

namespace App\Http\Requests\Sale;

use Illuminate\Foundation\Http\FormRequest;

final class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Merge the optional header into the payload so both transports share the
     * same validation rules. The header wins when both are present.
     */
    protected function prepareForValidation(): void
    {
        $headerKey = $this->header('X-Idempotency-Key');

        if (is_array($headerKey)) {
            $headerKey = $headerKey[0] ?? null;
        }

        if (is_string($headerKey) && trim($headerKey) !== '') {
            $this->merge(['idempotency_key' => $headerKey]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'paid_amount' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Keranjang wajib berisi minimal satu barang.',
            'items.min' => 'Keranjang wajib berisi minimal satu barang.',
            'items.max' => 'Keranjang maksimal berisi 20 jenis barang.',
            'items.*.product_id.exists' => 'Barang yang dipilih tidak ditemukan.',
            'items.*.quantity.min' => 'Quantity harus lebih dari nol.',
            'paid_amount.required' => 'Jumlah pembayaran wajib diisi.',
        ];
    }
}

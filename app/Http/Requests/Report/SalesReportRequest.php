<?php

namespace App\Http\Requests\Report;

use App\Http\Requests\RemovesEmptyDateFilters;
use Illuminate\Foundation\Http\FormRequest;

final class SalesReportRequest extends FormRequest
{
    use RemovesEmptyDateFilters;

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
            'from' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ];
    }
}

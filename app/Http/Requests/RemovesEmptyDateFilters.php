<?php

namespace App\Http\Requests;

trait RemovesEmptyDateFilters
{
    /**
     * Date filter inputs are optional. Browsers submit cleared date fields as
     * an empty string (normalised to null by ConvertEmptyStringsToNull), so
     * those keys must be removed before validation data is resolved.
     *
     * Mutating the request bags directly is not reliable here because the
     * input source is rebuilt for the real HTTP request lifecycle; filtering
     * validation data keeps `sometimes` semantics intact in every case.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        $data = parent::validationData();

        foreach (['from', 'to', 'date'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];

            if ($value === null || (is_string($value) && trim($value) === '')) {
                unset($data[$key]);
            }
        }

        return $data;
    }
}

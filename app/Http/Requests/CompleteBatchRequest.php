<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CompleteBatchRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'storage_location_id' => 'required|integer|exists:storage_locations,id',
            'notes'               => 'nullable|string|max:1000',
        ];
    }
}

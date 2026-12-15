<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FinishCuttingRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'qty_out'   => 'required|numeric|min:0|max:99999999',
            'waste_qty' => 'required|numeric|min:0|max:99999999',
            'notes'     => 'nullable|string|max:1000',
        ];
    }
}

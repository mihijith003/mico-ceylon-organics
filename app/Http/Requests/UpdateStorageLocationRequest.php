<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStorageLocationRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'        => 'required|string|max:150',
            'type'        => 'required|in:cold_room,dry_store,finished_goods',
            'description' => 'nullable|string',
        ];
    }
}

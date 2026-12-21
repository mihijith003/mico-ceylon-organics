<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGradeRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'code'        => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/', Rule::unique('grades', 'code')->ignore($id)],
            'name'        => ['required', 'string', 'max:100', Rule::unique('grades', 'name')->ignore($id)->whereNull('deleted_at')],
            'description' => 'nullable|string|max:1000',
            'sort_order'  => 'required|integer|min:0|max:65535',
            // A grade is either saleable stock or reject (waste): never both, never neither.
            'type'        => 'required|in:sellable,reject',
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'The code may use letters, digits and dashes only, for example GRD-A.',
            'type.in'    => 'Choose Sellable or Reject.',
        ];
    }

    /** Model attributes: the single "type" choice becomes the two flags. */
    public function gradeData(): array
    {
        $data = $this->safe()->except('type');
        $reject = $this->input('type') === 'reject';

        return $data + ['is_reject' => $reject, 'is_sellable' => ! $reject];
    }
}

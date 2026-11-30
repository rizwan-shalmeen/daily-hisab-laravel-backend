<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGroupExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'payer_member_id' => 'nullable|uuid',
            'expense_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
            'items' => 'nullable|array|min:1',
            'items.*.id' => 'nullable|uuid',
            'items.*.purpose' => 'required_with:items|string|max:255',
            'items.*.price' => 'required_with:items|numeric|min:0.01',
        ];
    }
}

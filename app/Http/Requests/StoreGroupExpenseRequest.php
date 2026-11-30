<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreGroupExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => 'nullable|uuid',
            'payer_member_id' => 'required|uuid',
            'expense_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|uuid',
            'items.*.purpose' => 'required|string|max:255',
            'items.*.price' => 'required|numeric|min:0.01',
        ];
    }
}

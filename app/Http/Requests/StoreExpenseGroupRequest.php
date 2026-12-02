<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreExpenseGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => 'nullable|uuid',
            'name' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'members' => 'required|array|min:1',
            'members.*.id' => 'nullable|uuid',
            'members.*.member_name' => 'required_with:members|string|max:255',
            'members.*.phone' => 'nullable|string|max:50',
        ];
    }
}

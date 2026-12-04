<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SyncPushRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'device_id' => ['required', 'string', 'max:255'],
            'customers' => ['nullable', 'array'],
            'customers.*.id' => ['required', 'uuid'],
            'customers.*.name' => ['required', 'string', 'max:255'],
            'customers.*.phone_number' => ['nullable', 'string'],
            'customers.*.address' => ['nullable', 'string'],
            'customers.*.is_archived' => ['nullable', 'boolean'],
            'customers.*.version' => ['nullable', 'integer'],
            'customers.*.created_at' => ['required', 'string'],
            'customers.*.updated_at' => ['required', 'string'],
            'customers.*.deleted_at' => ['nullable', 'string'],

            'customer_transactions' => ['nullable', 'array'],
            'customer_transactions.*.id' => ['required', 'uuid'],
            'customer_transactions.*.customer_id' => ['required', 'uuid'],
            'customer_transactions.*.type' => ['required', 'string', 'in:credit_given,payment_received'],
            'customer_transactions.*.amount' => ['required', 'numeric', 'gt:0'],
            'customer_transactions.*.transaction_date' => ['required', 'date_format:Y-m-d'],
            'customer_transactions.*.description' => ['nullable', 'string'],
            'customer_transactions.*.idempotency_key' => ['nullable', 'string'],
            'customer_transactions.*.version' => ['nullable', 'integer'],
            'customer_transactions.*.created_at' => ['required', 'string'],
            'customer_transactions.*.updated_at' => ['required', 'string'],
            'customer_transactions.*.deleted_at' => ['nullable', 'string'],

            'incomes' => ['nullable', 'array'],
            'incomes.*.id' => ['required', 'uuid'],
            'incomes.*.category_id' => ['nullable', 'uuid'],
            'incomes.*.amount' => ['required', 'numeric', 'gt:0'],
            'incomes.*.transaction_date' => ['required', 'date_format:Y-m-d'],
            'incomes.*.description' => ['nullable', 'string'],
            'incomes.*.idempotency_key' => ['nullable', 'string'],
            'incomes.*.version' => ['nullable', 'integer'],
            'incomes.*.created_at' => ['required', 'string'],
            'incomes.*.updated_at' => ['required', 'string'],
            'incomes.*.deleted_at' => ['nullable', 'string'],

            'expenses' => ['nullable', 'array'],
            'expenses.*.id' => ['required', 'uuid'],
            'expenses.*.category_id' => ['nullable', 'uuid'],
            'expenses.*.amount' => ['required', 'numeric', 'gt:0'],
            'expenses.*.transaction_date' => ['required', 'date_format:Y-m-d'],
            'expenses.*.description' => ['nullable', 'string'],
            'expenses.*.idempotency_key' => ['nullable', 'string'],
            'expenses.*.version' => ['nullable', 'integer'],
            'expenses.*.created_at' => ['required', 'string'],
            'expenses.*.updated_at' => ['required', 'string'],
            'expenses.*.deleted_at' => ['nullable', 'string'],
            'expenses.*.items' => ['nullable', 'array'],
            'expenses.*.items.*.id' => ['nullable', 'uuid'],
            'expenses.*.items.*.purpose' => ['required_with:expenses.*.items', 'string', 'max:255'],
            'expenses.*.items.*.price' => ['required_with:expenses.*.items', 'numeric', 'gt:0'],

            'expense_groups' => ['nullable', 'array'],
            'expense_groups.*.id' => ['required', 'uuid'],
            'expense_groups.*.name' => ['required', 'string', 'max:255'],
            'expense_groups.*.description' => ['nullable', 'string'],
            'expense_groups.*.status' => ['nullable', 'string', 'max:30'],
            'expense_groups.*.version' => ['nullable', 'integer'],
            'expense_groups.*.created_at' => ['required', 'string'],
            'expense_groups.*.updated_at' => ['required', 'string'],
            'expense_groups.*.deleted_at' => ['nullable', 'string'],
            'expense_groups.*.members' => ['nullable', 'array'],
            'expense_groups.*.members.*.id' => ['required', 'uuid'],
            'expense_groups.*.members.*.member_name' => ['required', 'string', 'max:255'],
            'expense_groups.*.members.*.phone' => ['nullable', 'string', 'max:50'],
            'expense_groups.*.members.*.status' => ['nullable', 'string', 'max:30'],
            'expense_groups.*.members.*.is_creator' => ['nullable'],
            'expense_groups.*.members.*.joined_at' => ['nullable', 'string'],

            'group_expenses' => ['nullable', 'array'],
            'group_expenses.*.id' => ['required', 'uuid'],
            'group_expenses.*.group_id' => ['required', 'uuid'],
            'group_expenses.*.payer_member_id' => ['required', 'uuid'],
            'group_expenses.*.expense_date' => ['required', 'date_format:Y-m-d'],
            'group_expenses.*.total_amount' => ['nullable', 'numeric', 'gt:0'],
            'group_expenses.*.notes' => ['nullable', 'string'],
            'group_expenses.*.version' => ['nullable', 'integer'],
            'group_expenses.*.created_at' => ['required', 'string'],
            'group_expenses.*.updated_at' => ['required', 'string'],
            'group_expenses.*.deleted_at' => ['nullable', 'string'],
            'group_expenses.*.items' => ['nullable', 'array'],
            'group_expenses.*.items.*.id' => ['nullable', 'uuid'],
            'group_expenses.*.items.*.purpose' => ['required_with:group_expenses.*.items', 'string', 'max:255'],
            'group_expenses.*.items.*.price' => ['required_with:group_expenses.*.items', 'numeric', 'gt:0'],
        ];
    }
}

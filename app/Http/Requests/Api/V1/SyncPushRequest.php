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
        ];
    }
}

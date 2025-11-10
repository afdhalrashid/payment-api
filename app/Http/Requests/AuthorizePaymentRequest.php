<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AuthorizePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['sometimes', 'string', 'size:3'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.required' => 'Order ID is required',
            'order_id.exists' => 'Order does not exist',
            'amount.required' => 'Amount is required',
            'amount.integer' => 'Amount must be in minor units (integer)',
            'amount.min' => 'Amount must be greater than 0',
            'currency.size' => 'Currency must be a 3-letter code',
        ];
    }

    protected function prepareForValidation()
    {
        if (!$this->has('currency')) {
            $this->merge(['currency' => 'MYR']);
        }
    }
}

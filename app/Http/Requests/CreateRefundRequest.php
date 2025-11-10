<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'payment_id' => ['required', 'integer', 'exists:payments,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['sometimes', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'payment_id.required' => 'Payment ID is required',
            'payment_id.exists' => 'Payment does not exist',
            'amount.required' => 'Amount is required',
            'amount.integer' => 'Amount must be in minor units (integer)',
            'amount.min' => 'Amount must be greater than 0',
            'reason.max' => 'Reason cannot exceed 255 characters',
        ];
    }
}

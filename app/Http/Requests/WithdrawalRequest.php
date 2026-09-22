<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WithdrawalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'wallet_id' => [
                'required',
                'integer',
                'exists:wallets,id',
            ],

            'amount' => [
                'required',
                'string',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],

            'currency' => [
                'required',
                'string',
                'size:3',
                'in:TZS',
            ],

            'phone_number' => [
                'required',
                'string',
                'regex:/^255\d{9}$/',
            ],

            'provider' => [
                'required',
                'string',
                Rule::in([
                    'azampay',
                    'clickpesa',
                    'selcom',
                    'mockpay',
                ]),
            ],

            'operator' => [
                'required',
                'string',
                Rule::in([
                    'vodacom',
                    'airtel',
                    'tigo',
                    'halotel',
                    'azampesa',
                ]),
            ],

            'description' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'wallet_id.required' =>
                'Wallet is required.',

            'wallet_id.exists' =>
                'Wallet not found.',

            'amount.required' =>
                'Withdrawal amount is required.',

            'amount.regex' =>
                'Amount must be a valid monetary value.',

            'currency.required' =>
                'Currency is required.',

            'currency.size' =>
                'Currency must contain exactly 3 characters.',

            'currency.in' =>
                'Only TZS withdrawals are currently supported.',

            'phone_number.required' =>
                'Recipient phone number is required.',

            'phone_number.regex' =>
                'Phone number must use format 255XXXXXXXXX.',

            'provider.required' =>
                'Payment provider is required.',

            'provider.in' =>
                'Unsupported payment provider.',

            'operator.required' =>
                'Mobile money operator is required.',

            'operator.in' =>
                'Unsupported mobile money operator.',

            'description.max' =>
                'Description may not exceed 500 characters.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => strtoupper(
                (string) $this->input('currency')
            ),

            'provider' => strtolower(
                (string) $this->input('provider')
            ),

            'operator' => strtolower(
                (string) $this->input('operator')
            ),
        ]);
    }
}
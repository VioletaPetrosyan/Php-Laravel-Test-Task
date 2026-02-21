<?php

namespace App\Http\Requests;

use App\Enums\CryptoCurrency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WithdrawalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'currency' => ['required', 'string', Rule::enum(CryptoCurrency::class)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'to_address' => ['required', 'string', 'max:255'],
            'memo' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}

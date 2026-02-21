<?php

namespace App\Http\Requests;

use App\Enums\CryptoCurrency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepositRequest extends FormRequest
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
            'tx_hash' => ['required', 'string', 'max:255'],
            'from_address' => ['required', 'string', 'max:255'],
            'confirmations' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}

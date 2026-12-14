<?php

namespace App\Http\Requests\User\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterUserRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'phone' => ['nullable', 'string', 'max:30'],
            'account_type' => ['nullable', Rule::enum(UserRole::class)],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function accountType(): UserRole
    {
        return $this->enum('account_type', UserRole::class) ?? UserRole::Customer;
    }
}

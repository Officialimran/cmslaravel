<?php

namespace App\Http\Requests\Admin;

use App\Enums\AuthGuard;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Create (POST) or update (PUT/PATCH) a role. A role's guard is fixed at
 * creation time; its permissions must belong to that same guard.
 */
class SaveRoleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $guard = $this->targetGuard();

        /** @var Role|null $role */
        $role = $this->route('role');

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'name')->where('guard_name', $guard)->ignore($role),
            ],
            'guard_name' => [$role ? 'prohibited' : 'sometimes', Rule::enum(AuthGuard::class)],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::exists('permissions', 'name')->where('guard_name', $guard)],
        ];
    }

    /**
     * The guard the role belongs to (existing role's guard, or the requested one, defaulting to admin).
     */
    public function targetGuard(): string
    {
        /** @var Role|null $role */
        $role = $this->route('role');

        if ($role) {
            return $role->guard_name;
        }

        return $this->enum('guard_name', AuthGuard::class)?->value ?? AuthGuard::Admin->value;
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminPermission;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Apply one action to several products. Deleting requires products.delete; the other
 * actions require products.update (checked here because the route allows either).
 */
class BulkProductRequest extends FormRequest
{
    public const ACTIONS = ['activate', 'deactivate', 'feature', 'unfeature', 'delete'];

    public function authorize(): bool
    {
        $permission = $this->input('action') === 'delete' ? AdminPermission::ProductsDelete : AdminPermission::ProductsUpdate;

        return (bool) $this->user()?->can($permission->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(self::ACTIONS)],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct', Rule::exists(Product::class, 'id')->withoutTrashed()],
        ];
    }
}

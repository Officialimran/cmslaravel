<?php

namespace App\Http\Requests\Admin;

use App\Models\Menu;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Assign menus to website locations: `locations` maps a location key to a menu id, or null to clear it.
 */
class AssignMenuLocationsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = ['locations' => ['required', 'array:'.implode(',', array_keys(config('navigation.locations')))]];

        foreach (array_keys(config('navigation.locations')) as $location) {
            $rules["locations.{$location}"] = ['nullable', 'integer', Rule::exists(Menu::class, 'id')];
        }

        return $rules;
    }
}

<?php

namespace App\Http\Requests\Concerns;

/**
 * Rules for a postal address (saved customer address or checkout address).
 */
trait ValidatesAddress
{
    /**
     * @param  string  $prefix  e.g. "billing." for nested input, "" for top-level fields.
     * @param  string  $presence  "required", or a conditional rule such as "required_if:ship_to_billing,false".
     * @return array<string, array<int, string>>
     */
    protected function addressRules(string $prefix = '', string $presence = 'required', bool $withEmail = false): array
    {
        return [
            "{$prefix}first_name" => [$presence, 'nullable', 'string', 'max:100'],
            "{$prefix}last_name" => ['nullable', 'string', 'max:100'],
            "{$prefix}company" => ['nullable', 'string', 'max:255'],
            "{$prefix}phone" => [$presence, 'nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            "{$prefix}email" => $withEmail ? ['nullable', 'email', 'max:255'] : ['prohibited'],
            "{$prefix}address_line_1" => [$presence, 'nullable', 'string', 'max:255'],
            "{$prefix}address_line_2" => ['nullable', 'string', 'max:255'],
            "{$prefix}city" => [$presence, 'nullable', 'string', 'max:100'],
            "{$prefix}state" => ['nullable', 'string', 'max:100'],
            "{$prefix}postcode" => ['nullable', 'string', 'max:20'],
            "{$prefix}country" => ['nullable', 'string', 'size:2', 'alpha'],
        ];
    }

    /**
     * Readable names for address fields in error messages.
     *
     * @return array<string, string>
     */
    protected function addressAttributes(string $prefix = '', string $label = ''): array
    {
        $label = $label !== '' ? "{$label} " : '';

        return [
            "{$prefix}first_name" => "{$label}first name",
            "{$prefix}last_name" => "{$label}last name",
            "{$prefix}phone" => "{$label}phone",
            "{$prefix}email" => "{$label}email",
            "{$prefix}address_line_1" => "{$label}address",
            "{$prefix}address_line_2" => "{$label}address line 2",
            "{$prefix}city" => "{$label}city",
            "{$prefix}state" => "{$label}state / district",
            "{$prefix}postcode" => "{$label}postcode",
            "{$prefix}country" => "{$label}country",
        ];
    }
}

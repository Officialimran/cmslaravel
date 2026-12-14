<?php

namespace App\Http\Requests\Admin;

use App\Services\SiteOptionService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Update the global site options. Every field is optional: only the options sent are changed,
 * and `social_links` / `notification_emails` (when sent) replace the whole list in the given order.
 *
 * Sent as multipart/form-data so images can be attached; use POST with `_method=PUT`
 * because PHP does not parse multipart bodies on real PUT requests.
 */
class SaveSiteOptionsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $logo = File::image()->types(['jpeg', 'png', 'webp'])->max(2 * 1024)
            ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000));

        return [
            'primary_logo' => ['sometimes', 'nullable', $logo],
            'secondary_logo' => ['sometimes', 'nullable', $logo],
            'footer_logo' => ['sometimes', 'nullable', $logo],
            'favicon' => ['sometimes', 'nullable', File::types(['png', 'ico', 'webp'])->max(512)],
            'remove_primary_logo' => ['sometimes', 'boolean'],
            'remove_secondary_logo' => ['sometimes', 'boolean'],
            'remove_footer_logo' => ['sometimes', 'boolean'],
            'remove_favicon' => ['sometimes', 'boolean'],

            'footer_content' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'copyright_text' => ['sometimes', 'nullable', 'string', 'max:255'],

            'phone_1' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^[0-9+()\-.\s\/]+$/'],
            'phone_2' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^[0-9+()\-.\s\/]+$/'],
            'email_1' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'email_2' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],

            'notification_emails' => ['sometimes', 'nullable', 'array', 'max:'.config('site-options.max_notification_emails')],
            'notification_emails.*' => ['required', 'string', 'email', 'max:255', 'distinct:ignore_case'],
            'general_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'office_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'corporate_office_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'google_maps_address' => ['sometimes', 'nullable', 'string', 'max:2000', $this->mapAddressRule()],

            'social_links' => ['sometimes', 'nullable', 'array', 'max:'.config('site-options.max_social_links')],
            'social_links.*' => ['array'],
            'social_links.*.id' => ['nullable', 'string', 'uuid', 'distinct'],
            'social_links.*.platform' => ['required', 'string', Rule::in(array_keys(config('site-options.social_platforms')))],
            'social_links.*.label' => ['nullable', 'string', 'max:50'],
            'social_links.*.url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'social_links.*.is_active' => ['sometimes', 'boolean'],
            'social_links.*.icon' => ['nullable', File::image()->types(['jpeg', 'png', 'webp'])->max(512)],
            'social_links.*.remove_icon' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone_*.regex' => 'The :attribute may only contain digits, spaces and + ( ) - . /',
            'notification_emails.*.required' => 'Enter an email address or remove the empty row.',
            'notification_emails.*.distinct' => 'This email address is already in the list.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'phone_1' => 'phone number 1',
            'phone_2' => 'phone number 2',
            'email_1' => 'email 1',
            'email_2' => 'email 2',
            'notification_emails.*' => 'notification email',
            'google_maps_address' => 'Google Maps address',
            'social_links.*.platform' => 'platform',
            'social_links.*.label' => 'display name',
            'social_links.*.url' => 'URL',
            'social_links.*.icon' => 'icon',
        ];
    }

    /**
     * Accept a pasted Google Maps "Embed a map" <iframe> snippet by keeping only its link.
     */
    protected function prepareForValidation(): void
    {
        $map = $this->input('google_maps_address');

        if (is_string($map) && stripos($map, '<iframe') !== false && preg_match('/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $map, $match)) {
            $this->merge(['google_maps_address' => html_entity_decode($match[1])]);
        }
    }

    /**
     * Links must be Google Maps embed links; anything else is treated as an address.
     */
    private function mapAddressRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && preg_match('#^https?://#i', $value) && ! SiteOptionService::isMapEmbedUrl($value)) {
                $fail('Enter a street address, or a Google Maps embed link (Share → Embed a map).');
            }
        };
    }
}

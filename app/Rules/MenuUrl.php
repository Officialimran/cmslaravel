<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A link safe to render in an `href`: http(s), mailto, tel, a site-relative path or an in-page anchor.
 * Anything else that carries a scheme (javascript:, data:, …) is refused.
 */
class MenuUrl implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isSafe($value)) {
            $fail('The link must be a web address (https://…), a site path starting with "/", an anchor starting with "#", or a mailto:/tel: link.');
        }
    }

    public static function isSafe(string $url): bool
    {
        if ($url !== trim($url) || preg_match('/[\x00-\x20<>"\'`\\\\]/', $url)) {
            return false;
        }

        if (str_starts_with($url, '//')) {
            return false;
        }

        if (preg_match('/^[\/#?]/', $url)) {
            return true;
        }

        if (preg_match('/^https?:\/\//i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) !== false;
        }

        return (bool) preg_match('/^(mailto:[^@\s]+@[^@\s]+|tel:\+?[0-9().-]+)$/i', $url);
    }
}

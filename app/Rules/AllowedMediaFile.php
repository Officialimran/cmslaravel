<?php

namespace App\Rules;

use App\Enums\MediaType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * An upload the Media Library accepts (config/media-library.php):
 *
 * - its extension is on the allow-list,
 * - its real content (detected from the bytes, not the client-supplied type)
 *   matches that extension, so a script renamed to ".jpg" is refused,
 * - it is within the size limit of its type.
 */
class AllowedMediaFile implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('The file could not be uploaded.');

            return;
        }

        $extension = Str::lower($value->getClientOriginalExtension());
        $type = MediaType::forExtension($extension);

        if ($type === null) {
            $fail('This file type is not allowed. Allowed types: '.implode(', ', MediaType::allowedExtensions()).'.');

            return;
        }

        if (! in_array($value->getMimeType(), $type->mimeTypesFor($extension), true)) {
            $fail("The file's content does not match its .{$extension} extension.");

            return;
        }

        if ($value->getSize() > $type->maxKilobytes() * 1024) {
            $fail("{$type->label()} files may not be larger than ".self::readableSize($type->maxKilobytes()).'.');
        }
    }

    private static function readableSize(int $kilobytes): string
    {
        return $kilobytes >= 1024 ? round($kilobytes / 1024, 1).' MB' : $kilobytes.' KB';
    }
}

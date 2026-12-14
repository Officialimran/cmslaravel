<?php

namespace App\Http\Requests\Admin;

use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\MediaLibraryService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Change a media file. Every field is optional so one endpoint serves the
 * three actions of the panel:
 *
 * - `name`: rename (display name only; the URL is untouched).
 * - `folder_id`: move to a folder, or null for the library root.
 * - `path`: customise the URL. Relative to the library root and without the
 *   extension (e.g. "brochures/company-profile"); the extension cannot change.
 */
class UpdateMediaFileRequest extends FormRequest
{
    /**
     * Lowercase segments of letters and numbers joined by "-" or "_", separated by "/".
     * Dots are refused so a path can never traverse ("..") or fake a second extension.
     */
    private const PATH_PATTERN = '/^[a-z0-9]+(?:[-_][a-z0-9]+)*(?:\/[a-z0-9]+(?:[-_][a-z0-9]+)*)*$/';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'folder_id' => ['sometimes', 'nullable', 'integer', Rule::exists(MediaFolder::class, 'id')],
            'path' => ['sometimes', 'required', 'string', 'max:180', 'regex:'.self::PATH_PATTERN],
        ];
    }

    /**
     * A customised URL must not collide with another file.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(MediaLibraryService $library): array
    {
        return [
            function (Validator $validator) use ($library): void {
                if (! $this->has('path') || $validator->errors()->has('path')) {
                    return;
                }

                $file = $this->mediaFile();
                $path = MediaLibraryService::fullPath($this->string('path')->toString(), $file->extension);

                if ($path !== $file->path && $library->pathIsTaken($file->disk, $path)) {
                    $validator->errors()->add('path', 'This URL is already used by another file.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'path.regex' => 'The URL may only contain lowercase letters, numbers, hyphens and underscores, with "/" between folders.',
            'folder_id.exists' => 'The selected folder no longer exists.',
        ];
    }

    /**
     * Accept a URL path typed with surrounding slashes, capitals or the file's own extension.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('path'))) {
            $path = Str::of($this->input('path'))->trim()->lower()->trim('/')->chopEnd('.'.$this->mediaFile()->extension);

            $this->merge(['path' => $path->toString()]);
        }
    }

    private function mediaFile(): MediaFile
    {
        return $this->route('mediaFile');
    }
}

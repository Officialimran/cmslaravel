<?php

namespace App\Http\Requests\Admin;

use App\Models\MediaFolder;
use App\Rules\AllowedMediaFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Upload one file to the Media Library, optionally straight into a folder.
 */
class StoreMediaFileRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', new AllowedMediaFile],
            'folder_id' => ['nullable', 'integer', Rule::exists(MediaFolder::class, 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Choose a file to upload.',
            'file.uploaded' => 'The file could not be uploaded. It may be larger than the server allows.',
            'folder_id.exists' => 'The selected folder no longer exists.',
        ];
    }
}

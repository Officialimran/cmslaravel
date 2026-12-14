<?php

namespace App\Http\Requests\Admin;

use App\Models\MediaFolder;
use App\Services\MediaLibraryService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create a media folder, or rename / move an existing one.
 * On update `parent_id` may be omitted to keep the folder where it is.
 */
class SaveMediaFolderRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $folder = $this->folder();
        $parentId = $this->targetParentId();

        return [
            'name' => [
                'required', 'string', 'max:100', 'not_regex:/[\/\\\\]/',
                Rule::unique(MediaFolder::class)
                    ->where(fn (Builder $query) => $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId))
                    ->ignore($folder),
            ],
            'parent_id' => [$folder ? 'sometimes' : 'present', 'nullable', 'integer', Rule::exists(MediaFolder::class, 'id')],
        ];
    }

    /**
     * A folder cannot become its own ancestor.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(MediaLibraryService $library): array
    {
        return [
            function (Validator $validator) use ($library): void {
                $folder = $this->folder();
                $parentId = $this->targetParentId();

                if ($folder === null || $parentId === null || $validator->errors()->has('parent_id')) {
                    return;
                }

                if ($parentId === $folder->id || in_array($parentId, $library->descendantIds($folder), true)) {
                    $validator->errors()->add('parent_id', 'A folder cannot be moved into itself or one of its own subfolders.');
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
            'name.unique' => 'A folder with this name already exists here.',
            'name.not_regex' => 'The folder name may not contain slashes.',
            'parent_id.exists' => 'The selected parent folder no longer exists.',
        ];
    }

    /**
     * A missing parent means the library root when creating a folder.
     */
    protected function prepareForValidation(): void
    {
        if ($this->folder() === null && ! $this->has('parent_id')) {
            $this->merge(['parent_id' => null]);
        }
    }

    /**
     * The parent the folder will have after this request (null = library root).
     */
    private function targetParentId(): ?int
    {
        if (! $this->has('parent_id')) {
            return $this->folder()?->parent_id;
        }

        $parentId = $this->input('parent_id');

        return is_numeric($parentId) ? (int) $parentId : null;
    }

    private function folder(): ?MediaFolder
    {
        return $this->route('mediaFolder');
    }
}

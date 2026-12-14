<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\MediaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMediaFileRequest;
use App\Http\Requests\Admin\UpdateMediaFileRequest;
use App\Http\Resources\MediaFileResource;
use App\Models\MediaFile;
use App\Services\MediaLibraryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Media Library files. Route-level permissions: media.{view,create,update,delete}.
 * Served to API clients (token) and to the admin panel's media browser (session).
 */
class MediaFileController extends Controller
{
    /**
     * Relations every file response carries.
     *
     * @var list<string>
     */
    private const RELATIONS = ['folder:id,name', 'uploader:id,name'];

    public function __construct(private readonly MediaLibraryService $library) {}

    /**
     * Paginated files. `folder` is "root" or a folder id (omit it for every folder);
     * `search` matches the name or filename; `type` and `sort` narrow and order the list.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(MediaType::class)],
            'folder' => ['nullable', 'regex:/^(root|\d+)$/'],
            'sort' => ['nullable', Rule::in(MediaFile::SORTS)],
        ]);

        $files = MediaFile::query()
            ->with(self::RELATIONS)
            ->filter($filters)
            ->paginate($this->perPage($request, 40))
            ->withQueryString();

        return MediaFileResource::collection($files);
    }

    public function store(StoreMediaFileRequest $request): JsonResponse
    {
        $file = $this->library->upload(
            $request->file('file'),
            $request->filled('folder_id') ? $request->integer('folder_id') : null,
            $request->user(),
        );

        return (new MediaFileResource($file->load(self::RELATIONS)))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(MediaFile $mediaFile): MediaFileResource
    {
        return new MediaFileResource($mediaFile->load(self::RELATIONS));
    }

    public function update(UpdateMediaFileRequest $request, MediaFile $mediaFile): MediaFileResource
    {
        $file = $this->library->update($mediaFile, $request->validated());

        return new MediaFileResource($file->load(self::RELATIONS));
    }

    public function destroy(MediaFile $mediaFile): Response
    {
        $this->library->delete($mediaFile);

        return response()->noContent();
    }
}

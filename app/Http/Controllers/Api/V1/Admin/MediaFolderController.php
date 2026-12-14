<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\MediaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMediaFolderRequest;
use App\Http\Resources\MediaFolderResource;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\MediaLibraryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Media Library folders. Route-level permissions: media.{view,create,update,delete}.
 */
class MediaFolderController extends Controller
{
    /**
     * Every folder as a flat list (the tree is described by `parent_id`), with
     * the library totals and the upload limits the browser needs to start.
     */
    public function index(): AnonymousResourceCollection
    {
        $folders = MediaFolder::query()->withCount('files')->orderBy('name')->orderBy('id')->get();

        return MediaFolderResource::collection($folders)->additional([
            'meta' => [
                'root_files_count' => MediaFile::query()->whereNull('folder_id')->count(),
                'total_files_count' => MediaFile::query()->count(),
                'upload_rules' => MediaType::uploadRules(),
            ],
        ]);
    }

    public function store(SaveMediaFolderRequest $request): JsonResponse
    {
        $folder = MediaFolder::create($request->validated());

        return (new MediaFolderResource($folder->loadCount('files')))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(SaveMediaFolderRequest $request, MediaFolder $mediaFolder): MediaFolderResource
    {
        $mediaFolder->update($request->validated());

        return new MediaFolderResource($mediaFolder->loadCount('files'));
    }

    /**
     * Delete the folder and its subfolders; their files move to the parent folder.
     */
    public function destroy(MediaFolder $mediaFolder, MediaLibraryService $library): Response
    {
        $library->deleteFolder($mediaFolder);

        return response()->noContent();
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadContentImageRequest;
use App\Services\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Image uploads for the rich text editor (route permission: any of posts.create,
 * posts.update, blogs.create, blogs.update)
 * and for navigation menu items.
 */
class MediaController extends Controller
{
    /**
     * Store an image inserted into a post or blog body and return its public URL.
     */
    public function storeContentImage(UploadContentImageRequest $request): JsonResponse
    {
        return $this->storeImage($request, 'posts/content');
    }

    /**
     * Store an image attached to a navigation menu item (mega menu tile).
     * Route permission: menus.create OR menus.update.
     */
    public function storeMenuImage(UploadContentImageRequest $request): JsonResponse
    {
        return $this->storeImage($request, 'menus');
    }

    private function storeImage(UploadContentImageRequest $request, string $directory): JsonResponse
    {
        $disk = config('cms.media_disk');
        $path = MediaStorage::store($request->file('image'), $directory.'/'.now()->format('Y/m'));

        return response()->json([
            'data' => [
                'path' => $path,
                'url' => Storage::disk($disk)->url($path),
            ],
        ], Response::HTTP_CREATED);
    }
}

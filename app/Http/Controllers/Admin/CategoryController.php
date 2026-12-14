<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Category management page. Route permissions: categories.{view,create,update,delete}.
 */
class CategoryController extends Controller
{
    use FlashesToasts;

    public function index(Request $request): Response
    {
        $categories = Category::query()
            ->with('parent')
            ->withCount('posts')
            ->filter($request->only(['search']))
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Categories/Index', [
            'categories' => CategoryResource::collection($categories),
            'filters' => $request->only(['search']),
            'parentOptions' => Category::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(SaveCategoryRequest $request): RedirectResponse
    {
        Category::create($request->validated());
        $this->toast('Category created.');

        return back();
    }

    public function update(SaveCategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());
        $this->toast('Category updated.');

        return back();
    }

    public function destroy(Category $category): RedirectResponse
    {
        $category->delete();
        $this->toast('Category deleted.');

        return back();
    }
}

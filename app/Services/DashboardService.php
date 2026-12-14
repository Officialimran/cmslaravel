<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\AuthGuard;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Dashboard summary for an admin. Each section is only included when the
 * admin may view that module, so no data leaks past their permissions.
 *
 * Resource collections are resolved to plain arrays so the payload is identical
 * whether it is returned as JSON (API) or as an Inertia prop (panel).
 */
class DashboardService
{
    /**
     * @return array{stats: array<string, mixed>, recent: array<string, mixed>}
     */
    public function summaryFor(Admin $admin): array
    {
        $stats = [];
        $recent = [];

        if ($admin->can(AdminPermission::AdminsView->value)) {
            $stats['admins'] = [
                'total' => Admin::count(),
                'active' => Admin::where('is_active', true)->count(),
            ];
        }

        if ($admin->can(AdminPermission::UsersView->value)) {
            $stats['users'] = [
                'total' => User::count(),
                'by_status' => User::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
                'new_this_week' => User::where('created_at', '>=', now()->subWeek())->count(),
            ];
            $recent['users'] = UserResource::collection(User::with('roles')->latest('id')->limit(5)->get())->resolve();
        }

        if ($admin->can(AdminPermission::PostsView->value)) {
            $stats['posts'] = [
                'total' => Post::count(),
                'by_status' => Post::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            ];
            $recent['posts'] = PostResource::collection(
                Post::with(['categories:id,name,slug', 'author:id,name'])->latest('id')->limit(5)->get()
            )->resolve();
        }

        if ($admin->can(AdminPermission::CategoriesView->value)) {
            $stats['categories'] = ['total' => Category::count()];
        }

        if ($admin->can(AdminPermission::RolesView->value)) {
            $stats['roles'] = [
                'admin' => Role::where('guard_name', AuthGuard::Admin->value)->count(),
                'user' => Role::where('guard_name', AuthGuard::User->value)->count(),
            ];
        }

        return ['stats' => $stats, 'recent' => $recent];
    }
}

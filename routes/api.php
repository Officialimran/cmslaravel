<?php

use App\Enums\AuthGuard;
use App\Enums\UserPermission;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Controllers\Api\V1\Admin\Auth\AuthController as AdminAuthController;
use App\Http\Controllers\Api\V1\Admin\Auth\ProfileController as AdminProfileController;
use App\Http\Controllers\Api\V1\Admin\BlogCategoryController;
use App\Http\Controllers\Api\V1\Admin\BlogController;
use App\Http\Controllers\Api\V1\Admin\BrandController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\CouponController;
use App\Http\Controllers\Api\V1\Admin\CustomerController;
use App\Http\Controllers\Api\V1\Admin\CustomerGroupController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\EcommerceDashboardController;
use App\Http\Controllers\Api\V1\Admin\InventoryController;
use App\Http\Controllers\Api\V1\Admin\InvoiceController;
use App\Http\Controllers\Api\V1\Admin\MediaController;
use App\Http\Controllers\Api\V1\Admin\MediaFileController;
use App\Http\Controllers\Api\V1\Admin\MediaFolderController;
use App\Http\Controllers\Api\V1\Admin\MenuController;
use App\Http\Controllers\Api\V1\Admin\OrderController;
use App\Http\Controllers\Api\V1\Admin\PaymentController;
use App\Http\Controllers\Api\V1\Admin\PermissionController;
use App\Http\Controllers\Api\V1\Admin\PostController;
use App\Http\Controllers\Api\V1\Admin\ProductCategoryController;
use App\Http\Controllers\Api\V1\Admin\ProductController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\ReturnController;
use App\Http\Controllers\Api\V1\Admin\ReviewController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\ServiceCategoryController;
use App\Http\Controllers\Api\V1\Admin\ServiceController;
use App\Http\Controllers\Api\V1\Admin\ShipmentController;
use App\Http\Controllers\Api\V1\Admin\SiteOptionController;
use App\Http\Controllers\Api\V1\Admin\StockMovementController;
use App\Http\Controllers\Api\V1\Admin\StockTransferController;
use App\Http\Controllers\Api\V1\Admin\TemplateController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\WarehouseController;
use App\Http\Controllers\Api\V1\Admin\WidgetTypeController;
use App\Http\Controllers\Api\V1\PublicBlogCategoryController;
use App\Http\Controllers\Api\V1\PublicBlogController;
use App\Http\Controllers\Api\V1\PublicBrandController;
use App\Http\Controllers\Api\V1\PublicNavigationController;
use App\Http\Controllers\Api\V1\PublicPostController;
use App\Http\Controllers\Api\V1\PublicProductCategoryController;
use App\Http\Controllers\Api\V1\PublicProductController;
use App\Http\Controllers\Api\V1\PublicServiceCategoryController;
use App\Http\Controllers\Api\V1\PublicServiceController;
use App\Http\Controllers\Api\V1\PublicSiteOptionController;
use App\Http\Controllers\Api\V1\PublicTemplateController;
use App\Http\Controllers\Api\V1\PublicWidgetTypeController;
use App\Http\Controllers\Api\V1\ShopCartController;
use App\Http\Controllers\Api\V1\ShopCheckoutController;
use App\Http\Controllers\Api\V1\ShopOrderController;
use App\Http\Controllers\Api\V1\ShopPaymentController;
use App\Http\Controllers\Api\V1\ShopReviewController;
use App\Http\Controllers\Api\V1\User\AddressController;
use App\Http\Controllers\Api\V1\User\Auth\AuthController as UserAuthController;
use App\Http\Controllers\Api\V1\User\Auth\ProfileController as UserProfileController;
use App\Http\Controllers\Api\V1\User\NotificationController as UserNotificationController;
use App\Http\Controllers\Api\V1\User\OrderController as UserOrderController;
use App\Http\Controllers\Api\V1\User\ReturnController as UserReturnController;
use App\Http\Controllers\Api\V1\User\ReviewController as UserReviewController;
use App\Http\Middleware\EnsureAccountIsActive;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;

/**
 * Admin-guard permission middleware for a module action, e.g. can('posts', 'view').
 */
$can = fn (string $module, string $action): string => PermissionMiddleware::using("{$module}.{$action}", 'admin');

/**
 * Register an API resource whose actions map to "{module}.{view|create|update|delete}" permissions.
 *
 * @param  list<string>  $only
 */
$permissionResource = function (string $module, string $controller, array $only = ['index', 'store', 'show', 'update', 'destroy']) use ($can): void {
    Route::apiResource($module, $controller)
        ->only($only)
        ->middlewareFor(['index', 'show'], $can($module, 'view'))
        ->middlewareFor('store', $can($module, 'create'))
        ->middlewareFor('update', $can($module, 'update'))
        ->middlewareFor('destroy', $can($module, 'delete'));
};

Route::prefix('v1')->name('api.v1.')->group(function () use ($can, $permissionResource): void {

    /*
    |--------------------------------------------------------------------------
    | Public content
    |--------------------------------------------------------------------------
    */
    Route::get('posts', [PublicPostController::class, 'index'])->name('public.posts.index');
    Route::get('posts/{slug}', [PublicPostController::class, 'show'])->name('public.posts.show');

    Route::get('blog-categories', [PublicBlogCategoryController::class, 'index'])->name('public.blog-categories.index');
    Route::get('blog-categories/{slug}', [PublicBlogCategoryController::class, 'show'])->name('public.blog-categories.show');

    Route::get('blogs', [PublicBlogController::class, 'index'])->name('public.blogs.index');
    Route::get('blogs/{slug}', [PublicBlogController::class, 'show'])->name('public.blogs.show');

    Route::get('service-categories', [PublicServiceCategoryController::class, 'index'])->name('public.service-categories.index');
    Route::get('service-categories/{slug}', [PublicServiceCategoryController::class, 'show'])->name('public.service-categories.show');

    Route::get('services', [PublicServiceController::class, 'index'])->name('public.services.index');
    Route::get('services/{slug}', [PublicServiceController::class, 'show'])->name('public.services.show');

    Route::get('templates', [PublicTemplateController::class, 'index'])->name('public.templates.index');
    Route::get('templates/{slug}', [PublicTemplateController::class, 'show'])->name('public.templates.show');

    Route::get('widget-types', [PublicWidgetTypeController::class, 'index'])->name('public.widget-types.index');
    Route::get('widget-types/{key}', [PublicWidgetTypeController::class, 'show'])->name('public.widget-types.show');

    Route::get('navigation', [PublicNavigationController::class, 'index'])->name('public.navigation.index');
    Route::get('navigation/{location}', [PublicNavigationController::class, 'show'])->name('public.navigation.show');
    Route::get('menus/{slug}', [PublicNavigationController::class, 'menu'])->name('public.menus.show');

    Route::get('siteoption', PublicSiteOptionController::class)->name('public.siteoption');

    /*
    |--------------------------------------------------------------------------
    | Public storefront catalog
    |--------------------------------------------------------------------------
    */
    Route::prefix('shop')->name('public.shop.')->group(function (): void {
        Route::get('products', [PublicProductController::class, 'index'])->name('products.index');
        Route::get('products/{slug}', [PublicProductController::class, 'show'])->name('products.show');
        Route::get('categories', [PublicProductCategoryController::class, 'index'])->name('categories.index');
        Route::get('categories/{slug}', [PublicProductCategoryController::class, 'show'])->name('categories.show');
        Route::get('brands', [PublicBrandController::class, 'index'])->name('brands.index');
        Route::get('brands/{slug}', [PublicBrandController::class, 'show'])->name('brands.show');

        Route::get('cart', [ShopCartController::class, 'show'])->name('cart.show');
        Route::delete('cart', [ShopCartController::class, 'clear'])->name('cart.clear');
        Route::post('cart/items', [ShopCartController::class, 'storeItem'])->name('cart.items.store');
        Route::patch('cart/items/{item}', [ShopCartController::class, 'updateItem'])->whereNumber('item')->name('cart.items.update');
        Route::delete('cart/items/{item}', [ShopCartController::class, 'destroyItem'])->whereNumber('item')->name('cart.items.destroy');
        Route::post('cart/coupon', [ShopCartController::class, 'applyCoupon'])->middleware('throttle:checkout')->name('cart.coupon.store');
        Route::delete('cart/coupon', [ShopCartController::class, 'removeCoupon'])->name('cart.coupon.destroy');
        Route::post('checkout', ShopCheckoutController::class)->middleware('throttle:checkout')->name('checkout');
        Route::get('orders/{orderNumber}', [ShopOrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{orderNumber}/invoices/{invoiceNumber}', [ShopOrderController::class, 'invoice'])->name('orders.invoices.show');
        Route::get('products/{slug}/reviews', [ShopReviewController::class, 'index'])->name('products.reviews.index');
        Route::post('orders/{orderNumber}/payments', [ShopPaymentController::class, 'submitReference'])->middleware('throttle:checkout')->name('orders.payments.store');
        Route::get('payment-methods', [ShopPaymentController::class, 'methods'])->name('payment-methods.index');
        Route::post('payments/{method}/callback', [ShopPaymentController::class, 'callback'])->name('payments.callback');
    });

    /*
    |--------------------------------------------------------------------------
    | Admin API  (guard: admin  ·  table: admins)
    |--------------------------------------------------------------------------
    */
    Route::prefix('admin')->name('admin.')->group(function () use ($can, $permissionResource): void {
        Route::middleware('throttle:auth')->prefix('auth')->name('auth.')->group(function (): void {
            Route::post('login', [AdminAuthController::class, 'login'])->name('login');
            Route::post('register', [AdminAuthController::class, 'register'])->name('register');
        });

        Route::middleware(['auth:admin', EnsureAccountIsActive::class.':admin'])->group(function () use ($can, $permissionResource): void {
            Route::get('auth/me', [AdminAuthController::class, 'me'])->name('auth.me');
            Route::post('auth/logout', [AdminAuthController::class, 'logout'])->name('auth.logout');
            Route::put('profile', [AdminProfileController::class, 'update'])->name('profile.update');
            Route::put('profile/password', [AdminProfileController::class, 'password'])->name('profile.password');

            Route::get('dashboard', DashboardController::class)->middleware($can('dashboard', 'view'))->name('dashboard');
            Route::get('ecommerce/dashboard', EcommerceDashboardController::class)->middleware($can('ecommerce-dashboard', 'view'))->name('ecommerce.dashboard');
            Route::get('reports', [ReportController::class, 'index'])->middleware($can('reports', 'view'))->name('reports.index');
            Route::get('reports/{report}', [ReportController::class, 'show'])->middleware($can('reports', 'view'))->where('report', '[a-z-]+')->name('reports.show');
            Route::get('reports/{report}/export', [ReportController::class, 'export'])->middleware($can('reports', 'export'))->where('report', '[a-z-]+')->name('reports.export');

            $permissionResource('admins', AdminController::class);
            $permissionResource('users', UserController::class);
            $permissionResource('roles', RoleController::class);
            $permissionResource('permissions', PermissionController::class, ['index', 'store', 'destroy']);
            $permissionResource('categories', CategoryController::class);
            $permissionResource('posts', PostController::class);
            $permissionResource('blog-categories', BlogCategoryController::class);
            $permissionResource('blogs', BlogController::class);
            $permissionResource('service-categories', ServiceCategoryController::class);
            $permissionResource('services', ServiceController::class);
            $permissionResource('templates', TemplateController::class);

            Route::post('products/bulk', [ProductController::class, 'bulk'])
                ->middleware(PermissionMiddleware::using(['products.update', 'products.delete'], 'admin'))
                ->name('products.bulk');
            $permissionResource('products', ProductController::class);
            $permissionResource('product-categories', ProductCategoryController::class);
            $permissionResource('brands', BrandController::class);

            $permissionResource('warehouses', WarehouseController::class);
            Route::get('orders', [OrderController::class, 'index'])->middleware($can('orders', 'view'))->name('orders.index');
            Route::get('orders/{order}', [OrderController::class, 'show'])->middleware($can('orders', 'view'))->name('orders.show');
            Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->middleware($can('orders', 'update'))->name('orders.status');
            Route::post('orders/{order}/notes', [OrderController::class, 'storeNote'])->middleware($can('orders', 'update'))->name('orders.notes.store');
            Route::post('orders/{order}/payments', [PaymentController::class, 'store'])->middleware($can('payments', 'create'))->name('orders.payments.store');
            Route::post('orders/{order}/refunds', [PaymentController::class, 'refund'])->middleware($can('payments', 'refund'))->name('orders.refunds.store');
            Route::post('orders/{order}/shipments', [ShipmentController::class, 'store'])->middleware($can('shipments', 'create'))->name('orders.shipments.store');
            Route::get('payments', [PaymentController::class, 'index'])->middleware($can('payments', 'view'))->name('payments.index');
            Route::post('payments/{payment}/confirm', [PaymentController::class, 'confirm'])->middleware($can('payments', 'create'))->name('payments.confirm');
            Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->middleware($can('payments', 'create'))->name('payments.reject');
            Route::get('shipments', [ShipmentController::class, 'index'])->middleware($can('shipments', 'view'))->name('shipments.index');
            Route::get('shipments/{shipment}', [ShipmentController::class, 'show'])->middleware($can('shipments', 'view'))->name('shipments.show');
            Route::put('shipments/{shipment}', [ShipmentController::class, 'update'])->middleware($can('shipments', 'update'))->name('shipments.update');
            Route::post('shipments/{shipment}/events', [ShipmentController::class, 'track'])->middleware($can('shipments', 'update'))->name('shipments.events.store');
            Route::delete('shipments/{shipment}', [ShipmentController::class, 'destroy'])->middleware($can('shipments', 'delete'))->name('shipments.destroy');
            $permissionResource('coupons', CouponController::class);

            Route::get('invoices', [InvoiceController::class, 'index'])->middleware($can('invoices', 'view'))->name('invoices.index');
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->middleware($can('invoices', 'view'))->name('invoices.show');
            Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->middleware($can('invoices', 'view'))->name('invoices.pdf');
            Route::post('orders/{order}/invoices', [InvoiceController::class, 'store'])->middleware($can('invoices', 'create'))->name('orders.invoices.store');
            Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->middleware($can('invoices', 'create'))->name('invoices.void');

            Route::get('returns', [ReturnController::class, 'index'])->middleware($can('returns', 'view'))->name('returns.index');
            Route::get('returns/{return}', [ReturnController::class, 'show'])->middleware($can('returns', 'view'))->name('returns.show');
            Route::post('orders/{order}/returns', [ReturnController::class, 'store'])->middleware($can('returns', 'create'))->name('orders.returns.store');
            foreach (['approve', 'reject', 'receive', 'complete', 'cancel'] as $action) {
                Route::post("returns/{return}/{$action}", [ReturnController::class, $action])->middleware($can('returns', 'update'))->name("returns.{$action}");
            }

            Route::get('reviews', [ReviewController::class, 'index'])->middleware($can('reviews', 'view'))->name('reviews.index');
            Route::post('reviews/bulk', [ReviewController::class, 'bulk'])->middleware($can('reviews', 'update'))->name('reviews.bulk');
            Route::put('reviews/{review}/reply', [ReviewController::class, 'reply'])->middleware($can('reviews', 'update'))->name('reviews.reply');
            Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->middleware($can('reviews', 'delete'))->name('reviews.destroy');
            $permissionResource('customers', CustomerController::class);
            $permissionResource('customer-groups', CustomerGroupController::class);

            Route::get('inventory', [InventoryController::class, 'index'])->middleware($can('inventory', 'view'))->name('inventory.index');
            Route::get('stock-movements', [StockMovementController::class, 'index'])->middleware($can('inventory', 'view'))->name('stock-movements.index');
            Route::post('stock-movements', [StockMovementController::class, 'store'])->middleware($can('inventory', 'adjust'))->name('stock-movements.store');
            Route::get('stock-transfers', [StockTransferController::class, 'index'])->middleware($can('inventory', 'view'))->name('stock-transfers.index');
            Route::post('stock-transfers', [StockTransferController::class, 'store'])->middleware($can('inventory', 'transfer'))->name('stock-transfers.store');
            Route::get('stock-transfers/{stockTransfer}', [StockTransferController::class, 'show'])->middleware($can('inventory', 'view'))->name('stock-transfers.show');

            $permissionResource('widget-types', WidgetTypeController::class);

            Route::get('menu-locations', [MenuController::class, 'locations'])
                ->middleware($can('menus', 'view'))
                ->name('menu-locations.index');
            Route::put('menu-locations', [MenuController::class, 'assignLocations'])
                ->middleware($can('menus', 'update'))
                ->name('menu-locations.update');
            $permissionResource('menus', MenuController::class);

            Route::get('site-options', [SiteOptionController::class, 'show'])
                ->middleware($can('settings', 'view'))
                ->name('site-options.show');
            Route::put('site-options', [SiteOptionController::class, 'update'])
                ->middleware($can('settings', 'update'))
                ->name('site-options.update');

            Route::post('media/images', [MediaController::class, 'storeContentImage'])
                ->middleware(PermissionMiddleware::using(['posts.create', 'posts.update', 'blogs.create', 'blogs.update', 'services.create', 'services.update', 'products.create', 'products.update'], 'admin'))
                ->name('media.images.store');
            Route::post('media/menu-images', [MediaController::class, 'storeMenuImage'])
                ->middleware(PermissionMiddleware::using(['menus.create', 'menus.update'], 'admin'))
                ->name('media.menu-images.store');

            Route::prefix('media')->name('media.')->group(function () use ($can): void {
                Route::get('folders', [MediaFolderController::class, 'index'])->middleware($can('media', 'view'))->name('folders.index');
                Route::post('folders', [MediaFolderController::class, 'store'])->middleware($can('media', 'create'))->name('folders.store');
                Route::put('folders/{mediaFolder}', [MediaFolderController::class, 'update'])->middleware($can('media', 'update'))->name('folders.update');
                Route::delete('folders/{mediaFolder}', [MediaFolderController::class, 'destroy'])->middleware($can('media', 'delete'))->name('folders.destroy');

                Route::get('files', [MediaFileController::class, 'index'])->middleware($can('media', 'view'))->name('files.index');
                Route::post('files', [MediaFileController::class, 'store'])->middleware($can('media', 'create'))->name('files.store');
                Route::get('files/{mediaFile}', [MediaFileController::class, 'show'])->middleware($can('media', 'view'))->name('files.show');
                Route::put('files/{mediaFile}', [MediaFileController::class, 'update'])->middleware($can('media', 'update'))->name('files.update');
                Route::delete('files/{mediaFile}', [MediaFileController::class, 'destroy'])->middleware($can('media', 'delete'))->name('files.destroy');
            });
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Frontend user API  (guard: user  ·  table: users)
    |--------------------------------------------------------------------------
    */
    Route::prefix('user')->name('user.')->group(function (): void {
        Route::middleware('throttle:auth')->prefix('auth')->name('auth.')->group(function (): void {
            Route::post('login', [UserAuthController::class, 'login'])->name('login');
            Route::post('register', [UserAuthController::class, 'register'])->name('register');
        });

        Route::middleware(['auth:user', EnsureAccountIsActive::class.':user'])->group(function (): void {
            Route::get('auth/me', [UserAuthController::class, 'me'])->name('auth.me');
            Route::post('auth/logout', [UserAuthController::class, 'logout'])->name('auth.logout');
            Route::put('profile', [UserProfileController::class, 'update'])->name('profile.update');
            Route::put('profile/password', [UserProfileController::class, 'password'])->name('profile.password');

            Route::apiResource('addresses', AddressController::class)->except('show')->whereNumber('address');

            Route::get('notifications', [UserNotificationController::class, 'index'])->name('notifications.index');
            Route::post('notifications/read', [UserNotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::post('notifications/{notification}/read', [UserNotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');

            Route::get('reviews', [UserReviewController::class, 'index'])->name('reviews.index');
            Route::delete('reviews/{review}', [UserReviewController::class, 'destroy'])->whereNumber('review')->name('reviews.destroy');
            Route::get('products/{slug}/review', [UserReviewController::class, 'eligibility'])->name('products.review.show');
            Route::post('products/{slug}/review', [UserReviewController::class, 'store'])->middleware('throttle:checkout')->name('products.review.store');
            Route::middleware(PermissionMiddleware::using(UserPermission::OrdersView->value, AuthGuard::User->value))->group(function (): void {
                Route::get('orders', [UserOrderController::class, 'index'])->name('orders.index');
                Route::get('orders/{orderNumber}', [UserOrderController::class, 'show'])->name('orders.show');
                Route::post('orders/{orderNumber}/cancel', [UserOrderController::class, 'cancel'])->name('orders.cancel');
                Route::post('orders/{orderNumber}/payments', [UserOrderController::class, 'submitPayment'])->middleware('throttle:checkout')->name('orders.payments.store');
                Route::get('orders/{orderNumber}/invoices/{invoiceNumber}', [UserOrderController::class, 'invoice'])->name('orders.invoices.show');
                Route::get('orders/{orderNumber}/returns', [UserReturnController::class, 'options'])->name('orders.returns.options');
                Route::post('orders/{orderNumber}/returns', [UserReturnController::class, 'store'])->middleware('throttle:checkout')->name('orders.returns.store');
                Route::get('returns', [UserReturnController::class, 'index'])->name('returns.index');
                Route::get('returns/{returnNumber}', [UserReturnController::class, 'show'])->name('returns.show');
                Route::post('returns/{returnNumber}/cancel', [UserReturnController::class, 'cancel'])->name('returns.cancel');
            });
        });
    });
});

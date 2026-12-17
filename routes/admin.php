<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\RegisterController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CourierController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerGroupController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EcommerceDashboardController;
use App\Http\Controllers\Admin\HomeController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\MediaLibraryController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\MenuLocationController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\ProductCategoryController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReturnController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\ServiceCategoryController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\ShipmentController;
use App\Http\Controllers\Admin\ShippingClassController;
use App\Http\Controllers\Admin\ShippingZoneController;
use App\Http\Controllers\Admin\SiteOptionController;
use App\Http\Controllers\Admin\StockMovementController;
use App\Http\Controllers\Admin\StockTransferController;
use App\Http\Controllers\Admin\StoreSettingController;
use App\Http\Controllers\Admin\TaxController;
use App\Http\Controllers\Admin\TemplateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WarehouseController;
use App\Http\Controllers\Admin\WidgetTypeController;
use App\Http\Controllers\Api\V1\Admin\MediaController;
use App\Http\Controllers\Api\V1\Admin\MediaFileController;
use App\Http\Controllers\Api\V1\Admin\MediaFolderController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Admin;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;

/*
|--------------------------------------------------------------------------
| Admin panel (Inertia)  ·  guard: admin_web (session)  ·  table: admins
|--------------------------------------------------------------------------
|
| Loaded inside the `web` middleware group (sessions, cookies, CSRF).
| Permissions are the same admin-guard permissions the API uses.
|
*/

$can = fn (string|array $permission): string => PermissionMiddleware::using($permission, Admin::WEB_GUARD);

/**
 * Resource routes whose actions map to "{module}.{view|create|update|delete}" permissions.
 *
 * @param  list<string>  $only
 */
$permissionResource = function (string $module, string $controller, array $only) use ($can): void {
    Route::resource($module, $controller)
        ->only($only)
        ->middlewareFor(['index', 'show'], $can("{$module}.view"))
        ->middlewareFor(['create', 'store'], $can("{$module}.create"))
        ->middlewareFor(['edit', 'update'], $can("{$module}.update"))
        ->middlewareFor('destroy', $can("{$module}.delete"));
};

Route::prefix('admin')->name('admin.')->middleware(HandleInertiaRequests::class)->group(function () use ($can, $permissionResource): void {
    Route::middleware('guest:'.Admin::WEB_GUARD)->group(function (): void {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->middleware('throttle:auth')->name('login.store');
        Route::get('register', [RegisterController::class, 'create'])->name('register');
        Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:auth')->name('register.store');
    });

    Route::middleware([
        'auth:'.Admin::WEB_GUARD,
        AuthenticateSession::class,
        EnsureAccountIsActive::class.':'.Admin::WEB_GUARD.',admin.login',
    ])->group(function () use ($can, $permissionResource): void {
        Route::get('/', HomeController::class)->name('home');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifications/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');

        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('profile/password', [ProfileController::class, 'password'])->name('profile.password');

        Route::get('dashboard', DashboardController::class)->middleware($can('dashboard.view'))->name('dashboard');

        // Store dashboard and reports (each report also checks the module it reports on).
        Route::get('ecommerce', EcommerceDashboardController::class)->middleware($can('ecommerce-dashboard.view'))->name('ecommerce.dashboard');
        Route::get('reports', [ReportController::class, 'index'])->middleware($can('reports.view'))->name('reports.index');
        Route::get('reports/{report}', [ReportController::class, 'show'])->middleware($can('reports.view'))->where('report', '[a-z-]+')->name('reports.show');
        Route::get('reports/{report}/export/{format}', [ReportController::class, 'export'])->middleware($can('reports.export'))->where(['report' => '[a-z-]+', 'format' => 'csv|xlsx|pdf'])->name('reports.export');

        $permissionResource('posts', PostController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);
        $permissionResource('categories', CategoryController::class, ['index', 'store', 'update', 'destroy']);

        $permissionResource('blogs', BlogController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);
        $permissionResource('blog-categories', BlogCategoryController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);

        $permissionResource('services', ServiceController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);
        $permissionResource('service-categories', ServiceCategoryController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);

        $permissionResource('templates', TemplateController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);

        // eCommerce catalog.
        Route::get('products/search', [ProductController::class, 'search'])->middleware($can('products.view'))->name('products.search');
        Route::post('products/bulk', [ProductController::class, 'bulk'])->middleware($can(['products.update', 'products.delete']))->name('products.bulk');
        $permissionResource('products', ProductController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);
        $permissionResource('product-categories', ProductCategoryController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);
        $permissionResource('brands', BrandController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);

        // Inventory & warehouses.
        $permissionResource('warehouses', WarehouseController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::get('inventory', [InventoryController::class, 'index'])->middleware($can('inventory.view'))->name('inventory.index');
        Route::get('inventory/items', [InventoryController::class, 'items'])->middleware($can('inventory.view'))->name('inventory.items');
        Route::get('inventory/report', [InventoryController::class, 'report'])->middleware($can('inventory.view'))->name('inventory.report');
        Route::get('inventory/export', [InventoryController::class, 'export'])->middleware($can('inventory.view'))->name('inventory.export');
        Route::get('stock-movements', [StockMovementController::class, 'index'])->middleware($can('inventory.view'))->name('stock-movements.index');
        Route::get('stock-movements/create', [StockMovementController::class, 'create'])->middleware($can('inventory.adjust'))->name('stock-movements.create');
        Route::post('stock-movements', [StockMovementController::class, 'store'])->middleware($can('inventory.adjust'))->name('stock-movements.store');
        Route::get('stock-transfers', [StockTransferController::class, 'index'])->middleware($can('inventory.view'))->name('stock-transfers.index');
        Route::get('stock-transfers/create', [StockTransferController::class, 'create'])->middleware($can('inventory.transfer'))->name('stock-transfers.create');
        Route::post('stock-transfers', [StockTransferController::class, 'store'])->middleware($can('inventory.transfer'))->name('stock-transfers.store');
        Route::get('stock-transfers/{stockTransfer}', [StockTransferController::class, 'show'])->middleware($can('inventory.view'))->name('stock-transfers.show');

        // Sales: orders, customers and customer groups.
        Route::get('orders', [OrderController::class, 'index'])->middleware($can('orders.view'))->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->middleware($can('orders.view'))->name('orders.show');
        Route::get('orders/{order}/print', [OrderController::class, 'print'])->middleware($can('orders.view'))->name('orders.print');
        Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->middleware($can('orders.update'))->name('orders.status');
        Route::post('orders/{order}/notes', [OrderController::class, 'storeNote'])->middleware($can('orders.update'))->name('orders.notes.store');
        $permissionResource('customers', CustomerController::class, ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
        Route::post('customers/{customer}/addresses', [CustomerController::class, 'storeAddress'])->middleware($can('customers.update'))->name('customers.addresses.store');
        Route::put('customers/{customer}/addresses/{address}', [CustomerController::class, 'updateAddress'])->middleware($can('customers.update'))->name('customers.addresses.update');
        Route::delete('customers/{customer}/addresses/{address}', [CustomerController::class, 'destroyAddress'])->middleware($can('customers.update'))->name('customers.addresses.destroy');
        Route::post('customers/{customer}/notes', [CustomerController::class, 'storeNote'])->middleware($can('customers.update'))->name('customers.notes.store');
        Route::delete('customers/{customer}/notes/{note}', [CustomerController::class, 'destroyNote'])->middleware($can('customers.update'))->name('customers.notes.destroy');
        $permissionResource('customer-groups', CustomerGroupController::class, ['index', 'store', 'update', 'destroy']);

        // Payments, shipments and coupons.
        Route::get('payments', [PaymentController::class, 'index'])->middleware($can('payments.view'))->name('payments.index');
        Route::post('orders/{order}/payments', [PaymentController::class, 'store'])->middleware($can('payments.create'))->name('orders.payments.store');
        Route::post('orders/{order}/refunds', [PaymentController::class, 'refund'])->middleware($can('payments.refund'))->name('orders.refunds.store');
        Route::post('payments/{payment}/confirm', [PaymentController::class, 'confirm'])->middleware($can('payments.create'))->name('payments.confirm');
        Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->middleware($can('payments.create'))->name('payments.reject');

        Route::get('shipments', [ShipmentController::class, 'index'])->middleware($can('shipments.view'))->name('shipments.index');
        Route::post('orders/{order}/shipments', [ShipmentController::class, 'store'])->middleware($can('shipments.create'))->name('orders.shipments.store');
        Route::put('shipments/{shipment}', [ShipmentController::class, 'update'])->middleware($can('shipments.update'))->name('shipments.update');
        Route::post('shipments/{shipment}/events', [ShipmentController::class, 'track'])->middleware($can('shipments.update'))->name('shipments.events.store');
        Route::delete('shipments/{shipment}', [ShipmentController::class, 'destroy'])->middleware($can('shipments.delete'))->name('shipments.destroy');

        $permissionResource('coupons', CouponController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);

        // Invoices, returns and reviews.
        Route::get('invoices', [InvoiceController::class, 'index'])->middleware($can('invoices.view'))->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->middleware($can('invoices.view'))->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->middleware($can('invoices.view'))->name('invoices.pdf');
        Route::post('orders/{order}/invoices', [InvoiceController::class, 'store'])->middleware($can('invoices.create'))->name('orders.invoices.store');
        Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->middleware($can('invoices.create'))->name('invoices.void');

        Route::get('returns', [ReturnController::class, 'index'])->middleware($can('returns.view'))->name('returns.index');
        Route::get('returns/{return}', [ReturnController::class, 'show'])->middleware($can('returns.view'))->name('returns.show');
        Route::post('orders/{order}/returns', [ReturnController::class, 'store'])->middleware($can('returns.create'))->name('orders.returns.store');
        foreach (['approve', 'reject', 'receive', 'complete', 'cancel'] as $action) {
            Route::post("returns/{return}/{$action}", [ReturnController::class, $action])->middleware($can('returns.update'))->name("returns.{$action}");
        }

        Route::get('reviews', [ReviewController::class, 'index'])->middleware($can('reviews.view'))->name('reviews.index');
        Route::post('reviews/bulk', [ReviewController::class, 'bulk'])->middleware($can('reviews.update'))->name('reviews.bulk');
        Route::put('reviews/{review}/reply', [ReviewController::class, 'reply'])->middleware($can('reviews.update'))->name('reviews.reply');
        Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->middleware($can('reviews.delete'))->name('reviews.destroy');

        // Store setup: shipping, payment methods, tax and store settings.
        Route::resource('shipping-zones', ShippingZoneController::class)->except('show')
            ->middlewareFor('index', $can('shipping.view'))
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], $can('shipping.update'));
        Route::resource('shipping-classes', ShippingClassController::class)->only(['index', 'store', 'update', 'destroy'])
            ->middlewareFor('index', $can('shipping.view'))
            ->middlewareFor(['store', 'update', 'destroy'], $can('shipping.update'));
        Route::resource('couriers', CourierController::class)->only(['index', 'store', 'update', 'destroy'])
            ->middlewareFor('index', $can('shipping.view'))
            ->middlewareFor(['store', 'update', 'destroy'], $can('shipping.update'));
        Route::resource('payment-methods', PaymentMethodController::class)->only(['index', 'store', 'update'])
            ->middlewareFor('index', $can('payment-methods.view'))
            ->middlewareFor(['store', 'update'], $can('payment-methods.update'));

        Route::get('tax', [TaxController::class, 'index'])->middleware($can('tax.view'))->name('tax.index');
        Route::get('tax/report', [TaxController::class, 'report'])->middleware($can('tax.view'))->name('tax.report');
        Route::post('tax/classes', [TaxController::class, 'storeClass'])->middleware($can('tax.update'))->name('tax.classes.store');
        Route::put('tax/classes/{taxClass}', [TaxController::class, 'updateClass'])->middleware($can('tax.update'))->name('tax.classes.update');
        Route::delete('tax/classes/{taxClass}', [TaxController::class, 'destroyClass'])->middleware($can('tax.update'))->name('tax.classes.destroy');
        Route::post('tax/rates', [TaxController::class, 'storeRate'])->middleware($can('tax.update'))->name('tax.rates.store');
        Route::put('tax/rates/{taxRate}', [TaxController::class, 'updateRate'])->middleware($can('tax.update'))->name('tax.rates.update');
        Route::delete('tax/rates/{taxRate}', [TaxController::class, 'destroyRate'])->middleware($can('tax.update'))->name('tax.rates.destroy');

        Route::get('store-settings', [StoreSettingController::class, 'edit'])->middleware($can('store-settings.view'))->name('store-settings.edit');
        Route::put('store-settings', [StoreSettingController::class, 'update'])->middleware($can('store-settings.update'))->name('store-settings.update');

        $permissionResource('widget-types', WidgetTypeController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);

        $permissionResource('admins', AdminController::class, ['index', 'store', 'update', 'destroy']);
        $permissionResource('users', UserController::class, ['index', 'store', 'update', 'destroy']);
        $permissionResource('roles', RoleController::class, ['index', 'create', 'store', 'edit', 'update', 'destroy']);
        $permissionResource('permissions', PermissionController::class, ['index', 'store', 'destroy']);

        $permissionResource('menus', MenuController::class, ['index', 'store', 'edit', 'update', 'destroy']);
        Route::put('menu-locations', [MenuLocationController::class, 'update'])
            ->middleware($can('menus.update'))
            ->name('menu-locations.update');

        Route::get('site-options', [SiteOptionController::class, 'edit'])
            ->middleware($can('settings.view'))
            ->name('site-options.edit');
        Route::put('site-options', [SiteOptionController::class, 'update'])
            ->middleware($can('settings.update'))
            ->name('site-options.update');

        Route::post('media/images', [MediaController::class, 'storeContentImage'])
            ->middleware($can(['posts.create', 'posts.update', 'blogs.create', 'blogs.update', 'products.create', 'products.update']))
            ->name('media.images.store');
        Route::post('media/menu-images', [MediaController::class, 'storeMenuImage'])
            ->middleware($can(['menus.create', 'menus.update']))
            ->name('media.menu-images.store');

        // Media Library: the page, plus the JSON endpoints its browser (and the media picker) calls.
        Route::get('media', MediaLibraryController::class)->middleware($can('media.view'))->name('media.index');

        Route::prefix('media')->name('media.')->group(function () use ($can): void {
            Route::get('folders', [MediaFolderController::class, 'index'])->middleware($can('media.view'))->name('folders.index');
            Route::post('folders', [MediaFolderController::class, 'store'])->middleware($can('media.create'))->name('folders.store');
            Route::put('folders/{mediaFolder}', [MediaFolderController::class, 'update'])->middleware($can('media.update'))->name('folders.update');
            Route::delete('folders/{mediaFolder}', [MediaFolderController::class, 'destroy'])->middleware($can('media.delete'))->name('folders.destroy');

            Route::get('files', [MediaFileController::class, 'index'])->middleware($can('media.view'))->name('files.index');
            Route::post('files', [MediaFileController::class, 'store'])->middleware($can('media.create'))->name('files.store');
            Route::get('files/{mediaFile}', [MediaFileController::class, 'show'])->middleware($can('media.view'))->name('files.show');
            Route::put('files/{mediaFile}', [MediaFileController::class, 'update'])->middleware($can('media.update'))->name('files.update');
            Route::delete('files/{mediaFile}', [MediaFileController::class, 'destroy'])->middleware($can('media.delete'))->name('files.destroy');
        });
    });
});

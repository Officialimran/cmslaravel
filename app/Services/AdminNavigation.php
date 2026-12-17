<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Models\Admin;
use Illuminate\Http\Request;

/**
 * Permission-filtered sidebar navigation for the admin panel.
 *
 * Defined once here and shared with every Inertia page, so the menu, the
 * route permissions and the "home" redirect can never drift apart.
 */
class AdminNavigation
{
    /**
     * Sections with an icon render as collapsible dropdowns; the rest as plain headed lists.
     *
     * @var list<array{heading: string|null, icon?: string, items: list<array{label: string, route: string, active: string, icon: string, permission: AdminPermission}>}>
     */
    private const SECTIONS = [
        [
            'heading' => null,
            'items' => [
                ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'icon' => 'home', 'permission' => AdminPermission::DashboardView],
            ],
        ],
        [
            'heading' => 'Content',
            'items' => [
                ['label' => 'Widgets', 'route' => 'admin.widget-types.index', 'active' => 'admin.widget-types.*', 'icon' => 'squares', 'permission' => AdminPermission::WidgetTypesView],
                ['label' => 'Posts', 'route' => 'admin.posts.index', 'active' => 'admin.posts.*', 'icon' => 'document', 'permission' => AdminPermission::PostsView],
                ['label' => 'Categories', 'route' => 'admin.categories.index', 'active' => 'admin.categories.*', 'icon' => 'folder', 'permission' => AdminPermission::CategoriesView],
                ['label' => 'Blogs', 'route' => 'admin.blogs.index', 'active' => 'admin.blogs.*', 'icon' => 'newspaper', 'permission' => AdminPermission::BlogsView],
                ['label' => 'Blog Categories', 'route' => 'admin.blog-categories.index', 'active' => 'admin.blog-categories.*', 'icon' => 'tag', 'permission' => AdminPermission::BlogCategoriesView],
                ['label' => 'Services', 'route' => 'admin.services.index', 'active' => 'admin.services.*', 'icon' => 'grid', 'permission' => AdminPermission::ServicesView],
                ['label' => 'Service Categories', 'route' => 'admin.service-categories.index', 'active' => 'admin.service-categories.*', 'icon' => 'list', 'permission' => AdminPermission::ServiceCategoriesView],
                ['label' => 'Media Library', 'route' => 'admin.media.index', 'active' => 'admin.media.index', 'icon' => 'photo', 'permission' => AdminPermission::MediaView],
                ['label' => 'Templates', 'route' => 'admin.templates.index', 'active' => 'admin.templates.*', 'icon' => 'layout', 'permission' => AdminPermission::TemplatesView],
            ],
        ],
        [
            'heading' => 'Sales Management',
            'icon' => 'banknotes',
            'items' => [
                ['label' => 'Store Dashboard', 'route' => 'admin.ecommerce.dashboard', 'active' => 'admin.ecommerce.dashboard', 'icon' => 'presentation', 'permission' => AdminPermission::EcommerceDashboardView],
                ['label' => 'Reports', 'route' => 'admin.reports.index', 'active' => 'admin.reports.*', 'icon' => 'chart', 'permission' => AdminPermission::ReportsView],
                ['label' => 'Orders', 'route' => 'admin.orders.index', 'active' => 'admin.orders.*', 'icon' => 'receipt', 'permission' => AdminPermission::OrdersView],
                ['label' => 'Payments', 'route' => 'admin.payments.index', 'active' => 'admin.payments.*', 'icon' => 'creditCard', 'permission' => AdminPermission::PaymentsView],
                ['label' => 'Shipments', 'route' => 'admin.shipments.index', 'active' => 'admin.shipments.*', 'icon' => 'truck', 'permission' => AdminPermission::ShipmentsView],
                ['label' => 'Invoices', 'route' => 'admin.invoices.index', 'active' => 'admin.invoices.*', 'icon' => 'document', 'permission' => AdminPermission::InvoicesView],
                ['label' => 'Returns', 'route' => 'admin.returns.index', 'active' => 'admin.returns.*', 'icon' => 'returns', 'permission' => AdminPermission::ReturnsView],
                ['label' => 'Customers', 'route' => 'admin.customers.index', 'active' => 'admin.customers.*', 'icon' => 'users', 'permission' => AdminPermission::CustomersView],
                ['label' => 'Customer Groups', 'route' => 'admin.customer-groups.index', 'active' => 'admin.customer-groups.*', 'icon' => 'tag', 'permission' => AdminPermission::CustomerGroupsView],
                ['label' => 'Coupons', 'route' => 'admin.coupons.index', 'active' => 'admin.coupons.*', 'icon' => 'ticket', 'permission' => AdminPermission::CouponsView],
            ],
        ],
        [
            'heading' => 'Store Setup',
            'icon' => 'cog',
            'items' => [
                ['label' => 'Shipping Zones', 'route' => 'admin.shipping-zones.index', 'active' => 'admin.shipping-zones.*', 'icon' => 'globe', 'permission' => AdminPermission::ShippingView],
                ['label' => 'Shipping Classes', 'route' => 'admin.shipping-classes.index', 'active' => 'admin.shipping-classes.*', 'icon' => 'archive', 'permission' => AdminPermission::ShippingView],
                ['label' => 'Couriers', 'route' => 'admin.couriers.index', 'active' => 'admin.couriers.*', 'icon' => 'userGroup', 'permission' => AdminPermission::ShippingView],
                ['label' => 'Payment Methods', 'route' => 'admin.payment-methods.index', 'active' => 'admin.payment-methods.*', 'icon' => 'banknotes', 'permission' => AdminPermission::PaymentMethodsView],
                ['label' => 'Tax Rates', 'route' => 'admin.tax.index', 'active' => 'admin.tax.index', 'icon' => 'list', 'permission' => AdminPermission::TaxView],
                ['label' => 'Tax Report', 'route' => 'admin.tax.report', 'active' => 'admin.tax.report', 'icon' => 'chart', 'permission' => AdminPermission::TaxView],
                ['label' => 'Store Settings', 'route' => 'admin.store-settings.edit', 'active' => 'admin.store-settings.*', 'icon' => 'cog', 'permission' => AdminPermission::StoreSettingsView],
            ],
        ],
        [
            'heading' => 'eCommerce',
            'icon' => 'shoppingBag',
            'items' => [
                ['label' => 'Products', 'route' => 'admin.products.index', 'active' => 'admin.products.*', 'icon' => 'cube', 'permission' => AdminPermission::ProductsView],
                ['label' => 'Product Categories', 'route' => 'admin.product-categories.index', 'active' => 'admin.product-categories.*', 'icon' => 'folder', 'permission' => AdminPermission::ProductCategoriesView],
                ['label' => 'Brands', 'route' => 'admin.brands.index', 'active' => 'admin.brands.*', 'icon' => 'star', 'permission' => AdminPermission::BrandsView],
                ['label' => 'Reviews', 'route' => 'admin.reviews.index', 'active' => 'admin.reviews.*', 'icon' => 'chat', 'permission' => AdminPermission::ReviewsView],
            ],
        ],
        [
            'heading' => 'Inventory',
            'icon' => 'archive',
            'items' => [
                ['label' => 'Stock Levels', 'route' => 'admin.inventory.index', 'active' => 'admin.inventory.index', 'icon' => 'archive', 'permission' => AdminPermission::InventoryView],
                ['label' => 'Stock Movements', 'route' => 'admin.stock-movements.index', 'active' => 'admin.stock-movements.*', 'icon' => 'list', 'permission' => AdminPermission::InventoryView],
                ['label' => 'Stock Transfers', 'route' => 'admin.stock-transfers.index', 'active' => 'admin.stock-transfers.*', 'icon' => 'truck', 'permission' => AdminPermission::InventoryView],
                ['label' => 'Inventory Report', 'route' => 'admin.inventory.report', 'active' => 'admin.inventory.report', 'icon' => 'chart', 'permission' => AdminPermission::InventoryView],
                ['label' => 'Warehouses', 'route' => 'admin.warehouses.index', 'active' => 'admin.warehouses.*', 'icon' => 'globe', 'permission' => AdminPermission::WarehousesView],
            ],
        ],
        [
            'heading' => 'Appearance',
            'items' => [
                ['label' => 'Menus', 'route' => 'admin.menus.index', 'active' => 'admin.menus.*', 'icon' => 'navigation', 'permission' => AdminPermission::MenusView],
                ['label' => 'Site Options', 'route' => 'admin.site-options.edit', 'active' => 'admin.site-options.*', 'icon' => 'cog', 'permission' => AdminPermission::SettingsView],
            ],
        ],
        [
            'heading' => 'Accounts',
            'items' => [
                ['label' => 'Admins', 'route' => 'admin.admins.index', 'active' => 'admin.admins.*', 'icon' => 'shield', 'permission' => AdminPermission::AdminsView],
                ['label' => 'Users', 'route' => 'admin.users.index', 'active' => 'admin.users.*', 'icon' => 'users', 'permission' => AdminPermission::UsersView],
            ],
        ],
        [
            'heading' => 'Access Control',
            'items' => [
                ['label' => 'Roles', 'route' => 'admin.roles.index', 'active' => 'admin.roles.*', 'icon' => 'key', 'permission' => AdminPermission::RolesView],
                ['label' => 'Permissions', 'route' => 'admin.permissions.index', 'active' => 'admin.permissions.*', 'icon' => 'lock', 'permission' => AdminPermission::PermissionsView],
            ],
        ],
    ];

    /**
     * Sections visible to the admin; items they cannot open and empty sections are removed.
     *
     * @return list<array{heading: string|null, icon: string|null, collapsible: bool, items: list<array{label: string, href: string, icon: string, active: bool}>}>
     */
    public function for(Admin $admin, Request $request): array
    {
        $sections = [];

        foreach (self::SECTIONS as $section) {
            $items = [];

            foreach ($section['items'] as $item) {
                if ($admin->can($item['permission']->value)) {
                    $items[] = [
                        'label' => $item['label'],
                        'href' => route($item['route']),
                        'icon' => $item['icon'],
                        'active' => $request->routeIs($item['active']),
                    ];
                }
            }

            if ($items !== []) {
                $sections[] = [
                    'heading' => $section['heading'],
                    'icon' => $section['icon'] ?? null,
                    'collapsible' => isset($section['icon']),
                    'items' => $items,
                ];
            }
        }

        return $sections;
    }

    /**
     * Route name of the first page the admin may open (profile when they have no module access).
     */
    public function homeRouteFor(Admin $admin): string
    {
        foreach (self::SECTIONS as $section) {
            foreach ($section['items'] as $item) {
                if ($admin->can($item['permission']->value)) {
                    return $item['route'];
                }
            }
        }

        return 'admin.profile.edit';
    }
}

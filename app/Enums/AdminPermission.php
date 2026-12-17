<?php

namespace App\Enums;

/**
 * Catalogue of permissions available to the `admin` guard.
 *
 * Naming convention: "{module}.{action}". The module prefix is used to group
 * permissions in the admin panel's permission matrix.
 */
enum AdminPermission: string
{
    case DashboardView = 'dashboard.view';

    case AdminsView = 'admins.view';
    case AdminsCreate = 'admins.create';
    case AdminsUpdate = 'admins.update';
    case AdminsDelete = 'admins.delete';

    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDelete = 'users.delete';

    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesUpdate = 'roles.update';
    case RolesDelete = 'roles.delete';

    case PermissionsView = 'permissions.view';
    case PermissionsCreate = 'permissions.create';
    case PermissionsDelete = 'permissions.delete';

    case CategoriesView = 'categories.view';
    case CategoriesCreate = 'categories.create';
    case CategoriesUpdate = 'categories.update';
    case CategoriesDelete = 'categories.delete';

    case PostsView = 'posts.view';
    case PostsCreate = 'posts.create';
    case PostsUpdate = 'posts.update';
    case PostsDelete = 'posts.delete';
    case PostsPublish = 'posts.publish';

    case BlogCategoriesView = 'blog-categories.view';
    case BlogCategoriesCreate = 'blog-categories.create';
    case BlogCategoriesUpdate = 'blog-categories.update';
    case BlogCategoriesDelete = 'blog-categories.delete';

    case BlogsView = 'blogs.view';
    case BlogsCreate = 'blogs.create';
    case BlogsUpdate = 'blogs.update';
    case BlogsDelete = 'blogs.delete';

    case ServiceCategoriesView = 'service-categories.view';
    case ServiceCategoriesCreate = 'service-categories.create';
    case ServiceCategoriesUpdate = 'service-categories.update';
    case ServiceCategoriesDelete = 'service-categories.delete';

    case ServicesView = 'services.view';
    case ServicesCreate = 'services.create';
    case ServicesUpdate = 'services.update';
    case ServicesDelete = 'services.delete';

    case TemplatesView = 'templates.view';
    case TemplatesCreate = 'templates.create';
    case TemplatesUpdate = 'templates.update';
    case TemplatesDelete = 'templates.delete';

    case WidgetTypesView = 'widget-types.view';
    case WidgetTypesCreate = 'widget-types.create';
    case WidgetTypesUpdate = 'widget-types.update';
    case WidgetTypesDelete = 'widget-types.delete';

    case MediaView = 'media.view';
    case MediaCreate = 'media.create';
    case MediaUpdate = 'media.update';
    case MediaDelete = 'media.delete';

    case MenusView = 'menus.view';
    case MenusCreate = 'menus.create';
    case MenusUpdate = 'menus.update';
    case MenusDelete = 'menus.delete';

    case ProductCategoriesView = 'product-categories.view';
    case ProductCategoriesCreate = 'product-categories.create';
    case ProductCategoriesUpdate = 'product-categories.update';
    case ProductCategoriesDelete = 'product-categories.delete';

    case BrandsView = 'brands.view';
    case BrandsCreate = 'brands.create';
    case BrandsUpdate = 'brands.update';
    case BrandsDelete = 'brands.delete';

    case ProductsView = 'products.view';
    case ProductsCreate = 'products.create';
    case ProductsUpdate = 'products.update';
    case ProductsDelete = 'products.delete';

    case WarehousesView = 'warehouses.view';
    case WarehousesCreate = 'warehouses.create';
    case WarehousesUpdate = 'warehouses.update';
    case WarehousesDelete = 'warehouses.delete';

    case InventoryView = 'inventory.view';
    case InventoryAdjust = 'inventory.adjust';
    case InventoryTransfer = 'inventory.transfer';

    case OrdersView = 'orders.view';
    case OrdersUpdate = 'orders.update';

    case CustomersView = 'customers.view';
    case CustomersCreate = 'customers.create';
    case CustomersUpdate = 'customers.update';
    case CustomersDelete = 'customers.delete';

    case CustomerGroupsView = 'customer-groups.view';
    case CustomerGroupsCreate = 'customer-groups.create';
    case CustomerGroupsUpdate = 'customer-groups.update';
    case CustomerGroupsDelete = 'customer-groups.delete';

    case PaymentsView = 'payments.view';
    case PaymentsCreate = 'payments.create';
    case PaymentsRefund = 'payments.refund';

    case ShipmentsView = 'shipments.view';
    case ShipmentsCreate = 'shipments.create';
    case ShipmentsUpdate = 'shipments.update';
    case ShipmentsDelete = 'shipments.delete';

    case CouponsView = 'coupons.view';
    case CouponsCreate = 'coupons.create';
    case CouponsUpdate = 'coupons.update';
    case CouponsDelete = 'coupons.delete';

    case ShippingView = 'shipping.view';
    case ShippingUpdate = 'shipping.update';

    case PaymentMethodsView = 'payment-methods.view';
    case PaymentMethodsUpdate = 'payment-methods.update';

    case TaxView = 'tax.view';
    case TaxUpdate = 'tax.update';

    case InvoicesView = 'invoices.view';
    case InvoicesCreate = 'invoices.create';

    case ReturnsView = 'returns.view';
    case ReturnsCreate = 'returns.create';
    case ReturnsUpdate = 'returns.update';

    case ReviewsView = 'reviews.view';
    case ReviewsUpdate = 'reviews.update';
    case ReviewsDelete = 'reviews.delete';

    case EcommerceDashboardView = 'ecommerce-dashboard.view';

    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';

    case StoreSettingsView = 'store-settings.view';
    case StoreSettingsUpdate = 'store-settings.update';

    case SettingsView = 'settings.view';
    case SettingsUpdate = 'settings.update';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

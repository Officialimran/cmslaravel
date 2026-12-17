<?php

namespace App\Enums;

/**
 * System roles for the `admin` guard. System roles cannot be renamed or deleted.
 */
enum AdminRole: string
{
    case SuperAdmin = 'Super Admin';
    case Admin = 'Admin';
    case Manager = 'Manager';
    case Editor = 'Editor';
    case InventoryManager = 'Inventory Manager';
    case OrderManager = 'Order Manager';
    case Staff = 'Staff';

    /**
     * The permissions granted to this role by default when seeding.
     *
     * @return list<string>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::SuperAdmin => AdminPermission::values(),
            self::Admin => array_values(array_diff(AdminPermission::values(), [
                AdminPermission::PermissionsCreate->value,
                AdminPermission::PermissionsDelete->value,
                AdminPermission::RolesDelete->value,
            ])),
            self::Manager => array_values(array_unique([
                AdminPermission::DashboardView->value,
                AdminPermission::AdminsView->value,
                AdminPermission::RolesView->value,
                AdminPermission::UsersView->value,
                AdminPermission::UsersCreate->value,
                AdminPermission::UsersUpdate->value,
                AdminPermission::UsersDelete->value,
                AdminPermission::CategoriesView->value,
                AdminPermission::CategoriesCreate->value,
                AdminPermission::CategoriesUpdate->value,
                AdminPermission::CategoriesDelete->value,
                AdminPermission::PostsView->value,
                AdminPermission::PostsCreate->value,
                AdminPermission::PostsUpdate->value,
                AdminPermission::PostsDelete->value,
                AdminPermission::PostsPublish->value,
                AdminPermission::BlogCategoriesView->value,
                AdminPermission::BlogCategoriesCreate->value,
                AdminPermission::BlogCategoriesUpdate->value,
                AdminPermission::BlogCategoriesDelete->value,
                AdminPermission::BlogsView->value,
                AdminPermission::BlogsCreate->value,
                AdminPermission::BlogsUpdate->value,
                AdminPermission::BlogsDelete->value,
                AdminPermission::ServiceCategoriesView->value,
                AdminPermission::ServiceCategoriesCreate->value,
                AdminPermission::ServiceCategoriesUpdate->value,
                AdminPermission::ServiceCategoriesDelete->value,
                AdminPermission::ServicesView->value,
                AdminPermission::ServicesCreate->value,
                AdminPermission::ServicesUpdate->value,
                AdminPermission::ServicesDelete->value,
                AdminPermission::TemplatesView->value,
                AdminPermission::TemplatesCreate->value,
                AdminPermission::TemplatesUpdate->value,
                AdminPermission::TemplatesDelete->value,
                AdminPermission::WidgetTypesView->value,
                AdminPermission::WidgetTypesCreate->value,
                AdminPermission::WidgetTypesUpdate->value,
                AdminPermission::WidgetTypesDelete->value,
                AdminPermission::MediaView->value,
                AdminPermission::MediaCreate->value,
                AdminPermission::MediaUpdate->value,
                AdminPermission::MediaDelete->value,
                AdminPermission::MenusView->value,
                AdminPermission::MenusCreate->value,
                AdminPermission::MenusUpdate->value,
                AdminPermission::MenusDelete->value,
                AdminPermission::SettingsView->value,
                AdminPermission::SettingsUpdate->value,
                ...self::catalogPermissions(),
                ...self::inventoryPermissions(),
                ...self::salesPermissions(),
                ...self::storeSetupPermissions(),
                ...self::analyticsPermissions(),
            ])),
            self::Editor => [
                AdminPermission::DashboardView->value,
                AdminPermission::CategoriesView->value,
                AdminPermission::PostsView->value,
                AdminPermission::PostsCreate->value,
                AdminPermission::PostsUpdate->value,
                AdminPermission::BlogCategoriesView->value,
                AdminPermission::BlogsView->value,
                AdminPermission::BlogsCreate->value,
                AdminPermission::BlogsUpdate->value,
                AdminPermission::ServiceCategoriesView->value,
                AdminPermission::ServicesView->value,
                AdminPermission::ServicesCreate->value,
                AdminPermission::ServicesUpdate->value,
                AdminPermission::TemplatesView->value,
                AdminPermission::TemplatesCreate->value,
                AdminPermission::TemplatesUpdate->value,
                AdminPermission::MediaView->value,
                AdminPermission::MediaCreate->value,
                AdminPermission::MediaUpdate->value,
            ],
            self::InventoryManager => [
                AdminPermission::DashboardView->value,
                AdminPermission::MediaView->value,
                AdminPermission::MediaCreate->value,
                AdminPermission::ProductCategoriesView->value,
                AdminPermission::BrandsView->value,
                AdminPermission::ProductsView->value,
                AdminPermission::ProductsUpdate->value,
                AdminPermission::ReportsView->value,
                AdminPermission::ReportsExport->value,
                ...self::inventoryPermissions(),
            ],
            self::OrderManager => [
                AdminPermission::DashboardView->value,
                AdminPermission::ProductCategoriesView->value,
                AdminPermission::BrandsView->value,
                AdminPermission::ProductsView->value,
                AdminPermission::WarehousesView->value,
                AdminPermission::InventoryView->value,
                ...self::salesPermissions(),
                ...self::analyticsPermissions(),
            ],
            self::Staff => [
                AdminPermission::DashboardView->value,
                AdminPermission::ProductCategoriesView->value,
                AdminPermission::BrandsView->value,
                AdminPermission::ProductsView->value,
                AdminPermission::InventoryView->value,
                AdminPermission::OrdersView->value,
                AdminPermission::CustomersView->value,
                AdminPermission::PaymentsView->value,
                AdminPermission::ShipmentsView->value,
                AdminPermission::InvoicesView->value,
                AdminPermission::ReturnsView->value,
                AdminPermission::ReviewsView->value,
            ],
        };
    }

    /**
     * The store dashboard and reports. Each report also needs access to the module it reports on
     * (an inventory manager sees the stock reports, not the sales ones).
     *
     * @return list<string>
     */
    private static function analyticsPermissions(): array
    {
        return [
            AdminPermission::EcommerceDashboardView->value,
            AdminPermission::ReportsView->value,
            AdminPermission::ReportsExport->value,
        ];
    }

    /**
     * Coupons, shipping, payment methods, tax and store settings.
     *
     * @return list<string>
     */
    private static function storeSetupPermissions(): array
    {
        return [
            AdminPermission::CouponsView->value,
            AdminPermission::CouponsCreate->value,
            AdminPermission::CouponsUpdate->value,
            AdminPermission::CouponsDelete->value,
            AdminPermission::ShippingView->value,
            AdminPermission::ShippingUpdate->value,
            AdminPermission::PaymentMethodsView->value,
            AdminPermission::PaymentMethodsUpdate->value,
            AdminPermission::TaxView->value,
            AdminPermission::TaxUpdate->value,
            AdminPermission::StoreSettingsView->value,
            AdminPermission::StoreSettingsUpdate->value,
        ];
    }

    /**
     * Full sales management: orders, customers, customer groups, payments, refunds, shipments,
     * invoices and returns, with read access to reviews, coupons and the store setup they work with.
     *
     * @return list<string>
     */
    private static function salesPermissions(): array
    {
        return [
            AdminPermission::OrdersView->value,
            AdminPermission::OrdersUpdate->value,
            AdminPermission::CustomersView->value,
            AdminPermission::CustomersCreate->value,
            AdminPermission::CustomersUpdate->value,
            AdminPermission::CustomersDelete->value,
            AdminPermission::CustomerGroupsView->value,
            AdminPermission::CustomerGroupsCreate->value,
            AdminPermission::CustomerGroupsUpdate->value,
            AdminPermission::CustomerGroupsDelete->value,
            AdminPermission::PaymentsView->value,
            AdminPermission::PaymentsCreate->value,
            AdminPermission::PaymentsRefund->value,
            AdminPermission::ShipmentsView->value,
            AdminPermission::ShipmentsCreate->value,
            AdminPermission::ShipmentsUpdate->value,
            AdminPermission::ShipmentsDelete->value,
            AdminPermission::InvoicesView->value,
            AdminPermission::InvoicesCreate->value,
            AdminPermission::ReturnsView->value,
            AdminPermission::ReturnsCreate->value,
            AdminPermission::ReturnsUpdate->value,
            AdminPermission::ReviewsView->value,
            AdminPermission::CouponsView->value,
            AdminPermission::ShippingView->value,
            AdminPermission::PaymentMethodsView->value,
            AdminPermission::TaxView->value,
        ];
    }

    /**
     * Full inventory management: warehouses, stock levels, stock entries and transfers.
     *
     * @return list<string>
     */
    private static function inventoryPermissions(): array
    {
        return [
            AdminPermission::WarehousesView->value,
            AdminPermission::WarehousesCreate->value,
            AdminPermission::WarehousesUpdate->value,
            AdminPermission::WarehousesDelete->value,
            AdminPermission::InventoryView->value,
            AdminPermission::InventoryAdjust->value,
            AdminPermission::InventoryTransfer->value,
        ];
    }

    /**
     * Full catalog management: products, product categories, brands and product reviews.
     *
     * @return list<string>
     */
    private static function catalogPermissions(): array
    {
        return [
            AdminPermission::ProductCategoriesView->value,
            AdminPermission::ProductCategoriesCreate->value,
            AdminPermission::ProductCategoriesUpdate->value,
            AdminPermission::ProductCategoriesDelete->value,
            AdminPermission::BrandsView->value,
            AdminPermission::BrandsCreate->value,
            AdminPermission::BrandsUpdate->value,
            AdminPermission::BrandsDelete->value,
            AdminPermission::ProductsView->value,
            AdminPermission::ProductsCreate->value,
            AdminPermission::ProductsUpdate->value,
            AdminPermission::ProductsDelete->value,
            AdminPermission::ReviewsView->value,
            AdminPermission::ReviewsUpdate->value,
            AdminPermission::ReviewsDelete->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

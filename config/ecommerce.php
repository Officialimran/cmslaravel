<?php

use App\Services\Payments\OfflineGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | Store Currency
    |--------------------------------------------------------------------------
    |
    | ISO 4217 currency code used to display prices. Amounts are stored as
    | DECIMAL(12,2) and every calculation is done in integer minor units.
    |
    */

    'currency' => env('STORE_CURRENCY', 'BDT'),

    /*
    |--------------------------------------------------------------------------
    | Store Country
    |--------------------------------------------------------------------------
    |
    | ISO 3166-1 alpha-2 code used for tax and shipping estimates before the
    | customer has entered an address.
    |
    */

    'default_country' => env('STORE_COUNTRY', 'BD'),

    /*
    |--------------------------------------------------------------------------
    | Variation Sizes
    |--------------------------------------------------------------------------
    |
    | Sizes suggested in the variation editor. Custom sizes are also accepted.
    |
    */

    'sizes' => ['XS', 'S', 'M', 'L', 'XL', 'XXL'],

    /*
    |--------------------------------------------------------------------------
    | Tax Classes
    |--------------------------------------------------------------------------
    |
    | Tax class keys a product can be assigned to (rates are configured in the
    | tax module).
    |
    */

    'tax_classes' => [
        'standard' => 'Standard',
        'reduced' => 'Reduced rate',
        'zero' => 'Zero rate',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Low Stock Threshold
    |--------------------------------------------------------------------------
    |
    | Used when a product does not define its own minimum stock alert.
    |
    */

    'low_stock_threshold' => (int) env('STORE_LOW_STOCK_THRESHOLD', 5),

    /*
    |--------------------------------------------------------------------------
    | Stock Movement Reasons
    |--------------------------------------------------------------------------
    |
    | Reasons an admin can choose when recording stock by hand, per movement type.
    |
    */

    'stock_reasons' => [
        'stock_in' => ['Purchase / supplier delivery', 'Customer return', 'Production', 'Found in stock count', 'Other'],
        'stock_out' => ['Damaged', 'Lost or stolen', 'Expired', 'Internal use', 'Sample / promotion', 'Returned to supplier', 'Other'],
        'adjustment' => ['Stock count', 'Data correction', 'Other'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    */

    'max_variations' => 200,

    'max_gallery_images' => 12,

    'max_stock_entry_items' => 200,

    /*
    |--------------------------------------------------------------------------
    | Cart
    |--------------------------------------------------------------------------
    |
    | Guest carts are identified by the X-Cart-Token header and pruned after
    | the given number of days without activity.
    |
    */

    'cart' => [
        'max_lines' => 50,
        'max_quantity_per_line' => 100,
        'guest_lifetime_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Orders
    |--------------------------------------------------------------------------
    |
    | Order numbers are the prefix followed by a zero-padded sequence. Customers
    | may cancel their own orders while they are in one of the listed statuses.
    |
    */

    'orders' => [
        'number_prefix' => env('STORE_ORDER_PREFIX', 'ORD-'),
        'customer_cancellable_statuses' => ['pending', 'on_hold'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Gateways
    |--------------------------------------------------------------------------
    |
    | Drivers a payment method can use (key => class implementing
    | App\Contracts\PaymentGateway). Payment methods themselves are managed
    | in the admin panel. Add an online gateway by registering its class here.
    |
    */

    'payment_gateways' => [
        'offline' => OfflineGateway::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | Store notifications (new orders, status changes, payments, refunds,
    | shipping, stock alerts...) are queued. "enabled" switches all of them
    | off (the demo seeders do this). "storefront_url" is the customer-facing
    | site; when set, customer emails link to their order there.
    |
    */

    'notifications' => [
        'enabled' => (bool) env('STORE_NOTIFICATIONS', true),
        'storefront_url' => env('STOREFRONT_URL'),
    ],

];

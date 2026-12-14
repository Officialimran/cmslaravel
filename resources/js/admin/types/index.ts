import type { IconName } from '@admin/components/ui/icons';
import type { MoneyFormat } from '@admin/lib/format';

/** Permission names follow the backend's "{module}.{action}" convention. */
export type PermissionName = string;

export type Guard = 'admin' | 'user';
export type UserStatus = 'active' | 'inactive' | 'banned';
export type PostStatus = 'active' | 'inactive';

export interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

/** A Laravel paginated API Resource collection, as serialized into Inertia props. */
export interface Paginated<T> {
    data: T[];
    meta: PaginationMeta;
}

export interface Admin {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    avatar: string | null;
    is_active: boolean;
    email_verified_at: string | null;
    last_login_at: string | null;
    roles?: string[];
    created_at: string;
    updated_at: string;
}

export interface User {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    avatar: string | null;
    status: UserStatus;
    email_verified_at: string | null;
    last_login_at: string | null;
    roles?: string[];
    created_at: string;
    updated_at: string;
}

export interface Role {
    id: number;
    name: string;
    guard_name: Guard;
    is_system: boolean;
    permissions?: PermissionName[];
    accounts_count?: number;
    created_at: string;
    updated_at: string;
}

export interface Permission {
    id: number;
    name: PermissionName;
    guard_name: Guard;
    group: string;
    is_built_in: boolean;
    created_at: string;
}

export interface Category {
    id: number;
    parent_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    is_active: boolean;
    parent?: Category | null;
    posts_count?: number;
    created_at: string;
    updated_at: string;
}

export interface Option {
    id: number;
    name: string;
}

export interface Post {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    body?: string;
    thumbnail_url: string | null;
    cover_image_url: string | null;
    status: PostStatus;
    published_at: string | null;
    category_ids?: number[];
    categories?: { id: number; name: string; slug: string }[];
    /** The post's widgets, in order (loaded on the edit form and single-post endpoints). */
    widgets?: Widget[];
    author?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
}

/** Stored as 1 (active) / 0 (inactive), like service categories (App\Enums\ServiceStatus). */
export type ServiceStatus = 0 | 1;

export interface Service {
    id: number;
    title: string;
    subheading: string | null;
    slug: string;
    excerpt: string | null;
    content?: string;
    thumbnail_url: string | null;
    cover_url: string | null;
    published_at: string | null;
    is_featured: boolean;
    is_trending: boolean;
    is_home: boolean;
    status: ServiceStatus;
    category_ids?: number[];
    categories?: { id: number; name: string; slug: string }[];
    /** The service's widgets, in order (loaded on the edit form and API endpoints). */
    widgets?: Widget[];
    author?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
}

export interface ServiceCategory {
    id: number;
    name: string;
    slug: string;
    image_url: string | null;
    description: string | null;
    status: number;
    services_count?: number;
    created_at: string;
    updated_at: string;
}

export type BlogStatus = 'active' | 'inactive';

export interface BlogCategory {
    id: number;
    name: string;
    slug: string;
    image_url: string | null;
    description: string | null;
    status: BlogStatus;
    blogs_count?: number;
    created_at: string;
    updated_at: string;
}

export interface Blog {
    id: number;
    title: string;
    subheading: string | null;
    slug: string;
    excerpt: string | null;
    content?: string;
    thumbnail_url: string | null;
    cover_url: string | null;
    published_at: string | null;
    is_featured: boolean;
    is_trending: boolean;
    is_home: boolean;
    status: BlogStatus;
    category_ids?: number[];
    categories?: { id: number; name: string; slug: string }[];
    /** The blog's widgets, in order (loaded on the edit form and single-blog endpoints). */
    widgets?: Widget[];
    author?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
}

export type PageStatus = 'active' | 'inactive';

export interface Page {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    status: PageStatus;
    published_at: string | null;
    author?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
}

/** The common fields every widget type has (App\Services\Widgets\WidgetTypeRegistry::COMMON_FIELDS). */
export type WidgetCommonField = 'title' | 'subtitle' | 'content' | 'image';

export type WidgetFieldType = 'text' | 'textarea' | 'richtext' | 'image' | 'url' | 'number' | 'boolean' | 'select';

/** A custom field or entry field of a widget type (managed under Widget Types). */
export interface WidgetField {
    key: string;
    label: string;
    type: WidgetFieldType;
    required: boolean;
    default: unknown;
    hint: string | null;
    /** Choices of a select field, in display order. */
    options: { value: string; label: string }[];
    min: number | null;
    max: number | null;
}

/** A widget type and its schema, as the API exposes it. */
export interface WidgetTypeDefinition {
    id: number;
    key: string;
    label: string;
    description: string;
    icon: IconName;
    /** Inactive types are left out of the public API. */
    is_active: boolean;
    /** Common fields that must be filled. */
    required: WidgetCommonField[];
    /** Definitions of the four common fields. */
    common_fields: WidgetField[];
    /** Custom fields. */
    fields: WidgetField[];
    /** Repeatable entries, if the type has them. */
    items: { label: string; singular: string; min: number; max: number; fields: WidgetField[] } | null;
}

/** A field definition being edited in the widget type form; `uid` identifies it client-side. */
export interface WidgetFieldDraft extends Omit<WidgetField, 'default'> {
    uid: string;
    default: WidgetValue;
}

/** A widget type as managed under Widget Types. */
export interface WidgetTypeRecord extends WidgetTypeDefinition {
    position: number;
    /** Widgets built from this type (a type in use cannot be deleted). */
    widgets_count?: number;
    created_at: string;
    updated_at: string;
}

/** A single custom field or entry value. */
export type WidgetValue = string | number | boolean | null | undefined;

/** Custom field values, or an entry's values (entries carry an `id`); image fields come with a "{key}_url" preview. */
export type WidgetValues = Record<string, WidgetValue>;

/** A widget on a post (App\Http\Resources\WidgetResource). */
export interface Widget {
    id: number;
    type: string;
    type_label: string;
    position: number;
    title: string | null;
    subtitle: string | null;
    content: string | null;
    /** Media Library path of the image (admin panel only; the API returns just `image_url`). */
    image: string | null;
    image_url: string | null;
    fields: WidgetValues;
    /** Present when the type has repeatable entries. */
    items?: WidgetValues[];
}

/** A widget being edited in a content form; `uid` identifies it client-side, `id` is null until saved. */
export interface WidgetDraft {
    uid: string;
    id: number | null;
    type: string;
    title: string;
    subtitle: string;
    content: string;
    image: string | null;
    image_url: string | null;
    fields: WidgetValues;
    items: WidgetValues[];
}

export type MenuItemType = 'custom' | 'post' | 'category' | 'heading';

/** A menu item as stored: the tree is described by `parent_id` + `position`. */
export interface MenuItem {
    id: number;
    parent_id: number | null;
    position: number;
    type: MenuItemType;
    reference_id: number | null;
    /** Linked post/category (only for those types). Not public = hidden on the website. */
    reference?: { title: string | null; exists: boolean; is_public: boolean };
    label: string;
    url: string | null;
    target: string;
    rel: string | null;
    icon: string | null;
    image_path: string | null;
    image_url: string | null;
    description: string | null;
    badge: string | null;
    css_class: string | null;
    style: string;
    visibility: string;
    is_mega: boolean;
    mega_columns: number;
    is_active: boolean;
}

export interface Menu {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    is_active: boolean;
    /** Keys of the website locations displaying this menu. */
    locations?: string[];
    items_count?: number;
    items?: MenuItem[];
    created_at: string;
    updated_at: string;
}

/** A website location (config/navigation.php) and the menu assigned to it. */
export interface MenuLocation {
    key: string;
    label: string;
    description: string;
    menu_id: number | null;
    menu_name: string | null;
}

/** Choices offered by the menu builder, mirrored from the backend's validation rules. */
export interface MenuBuilderOptions {
    targets: string[];
    styles: string[];
    visibilities: string[];
    megaColumns: { min: number; max: number };
    maxItems: number;
}

/** A social link as stored (App\Services\SiteOptionService::forAdmin). Array order = display order. */
export interface SocialLink {
    id: string;
    platform: string;
    label: string | null;
    url: string;
    icon_url: string | null;
    is_active: boolean;
}

/** Global website settings as the admin edits them. */
export interface SiteOptions {
    primary_logo_url: string | null;
    secondary_logo_url: string | null;
    footer_logo_url: string | null;
    favicon_url: string | null;
    footer_content: string | null;
    copyright_text: string | null;
    phone_1: string | null;
    phone_2: string | null;
    email_1: string | null;
    email_2: string | null;
    /** Private: recipients of website form submission notifications. */
    notification_emails: string[];
    general_address: string | null;
    office_address: string | null;
    corporate_office_address: string | null;
    google_maps_address: string | null;
    social_links: SocialLink[];
}

/** A social link row in the editor: `key` identifies it client-side (`id` is null until saved). */
export interface SocialLinkDraft {
    key: string;
    id: string | null;
    platform: string;
    label: string;
    url: string;
    is_active: boolean;
    icon: File | null;
    remove_icon: boolean;
    icon_url: string | null;
}

/** A notification email row in the editor; `key` identifies the row client-side. */
export interface NotificationEmailDraft {
    key: string;
    email: string;
}

/** Kinds of file the Media Library accepts (App\Enums\MediaType). */
export type MediaTypeKey = 'image' | 'video' | 'pdf' | 'document' | 'spreadsheet' | 'presentation';

export type MediaSort = 'newest' | 'oldest' | 'name' | 'largest';

/** A Media Library folder; the tree is described by `parent_id`. */
export interface MediaFolder {
    id: number;
    parent_id: number | null;
    name: string;
    /** Files directly inside the folder (subfolders not included). */
    files_count: number;
    created_at: string;
    updated_at: string;
}

export interface MediaFile {
    id: number;
    /** Editable display name. */
    name: string;
    filename: string;
    extension: string;
    mime_type: string;
    type: MediaTypeKey;
    type_label: string;
    /** Size in bytes. */
    size: number;
    width: number | null;
    height: number | null;
    url: string;
    /** Path on the media disk. */
    path: string;
    /** The editable part of the URL: relative to the library root, without the extension. */
    url_path: string;
    folder_id: number | null;
    folder?: { id: number; name: string } | null;
    uploaded_by?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
}

/** Upload limits of one file type, used for the client-side pre-check. */
export interface MediaUploadRule {
    type: MediaTypeKey;
    label: string;
    extensions: string[];
    max_bytes: number;
}

/* ------------------------------------------------------------------ eCommerce catalog */

/** Stored as 1 (active) / 0 (inactive) (App\Enums\ProductStatus). */
export type CatalogStatus = 0 | 1;
export type ProductType = 'simple' | 'variable';
export type DiscountType = 'fixed' | 'percentage';
export type StockStatus = 'in_stock' | 'out_of_stock' | 'on_backorder';
export type BackorderPolicy = 'no' | 'notify' | 'yes';

/** A product category in a depth-first tree list (App\Models\ProductCategory::treeOptions). */
export interface CategoryTreeOption {
    id: number;
    name: string;
    parent_id: number | null;
    depth: number;
}

export interface SeoFields {
    meta_title: string | null;
    meta_keyword: string | null;
    meta_description: string | null;
}

export interface Brand extends SeoFields {
    id: number;
    name: string;
    slug: string;
    logo_url: string | null;
    description: string | null;
    website_url: string | null;
    status: CatalogStatus;
    products_count?: number;
    created_at: string;
    updated_at: string;
}

export interface ProductCategory extends SeoFields {
    id: number;
    parent_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    image_url: string | null;
    icon_url: string | null;
    position: number;
    status: CatalogStatus;
    parent?: { id: number; name: string; slug: string } | null;
    children_count?: number;
    products_count?: number;
    created_at: string;
    updated_at: string;
}

/** A variation: exactly color, size, SKU, quantity and price (+ the inherited selling price). */
export interface ProductVariation {
    id: number;
    color_name: string;
    color_code: string;
    size: string;
    sku: string;
    quantity: number;
    price: string;
    final_price?: string;
}

/** A variation row in the editor; `uid` identifies it client-side, `id` is null until saved. */
export interface ProductVariationDraft {
    uid: string;
    id: number | null;
    color_name: string;
    color_code: string;
    size: string;
    sku: string;
    quantity: number | string;
    price: number | string;
}

export interface PriceBreakdown {
    base_price: string;
    discount_amount: string;
    final_price: string;
    is_discounted: boolean;
    savings_percent: number;
}

export interface Product extends SeoFields {
    id: number;
    type: ProductType;
    name: string;
    slug: string;
    sku: string | null;
    barcode: string | null;
    short_description?: string | null;
    description?: string | null;
    featured_image_url: string | null;
    images?: { id: number; url: string }[];
    is_featured: boolean;
    status: CatalogStatus;
    brand?: { id: number; name: string; slug: string; logo_url: string | null } | null;
    brand_id?: number | null;
    categories?: { id: number; name: string; slug: string }[];
    category_ids?: number[];
    tags?: string[];
    specifications?: { name: string; value: string }[];
    related?: { id: number; name: string; slug: string; featured_image_url: string | null }[];
    regular_price: string | null;
    cost_price?: string | null;
    discount_type?: DiscountType | null;
    discount_value?: string | null;
    discount_starts_at?: string | null;
    discount_ends_at?: string | null;
    active_discount: { type: DiscountType; value: string; starts_at: string | null; ends_at: string | null } | null;
    pricing: PriceBreakdown | null;
    price_range: { min: { base_price: string; final_price: string }; max: { base_price: string; final_price: string } } | null;
    manage_stock: boolean;
    stock_quantity?: number;
    available_quantity?: number;
    low_stock_threshold?: number | null;
    backorders: BackorderPolicy;
    stock_status: StockStatus;
    variations_count?: number;
    weight: string | null;
    length: string | null;
    width: string | null;
    height: string | null;
    shipping_class_id: number | null;
    tax_class: string | null;
    variations?: ProductVariation[];
    author?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
}

/** A product as returned by the picker search endpoint. */
export interface ProductSummary {
    id: number;
    name: string;
    slug: string;
    sku?: string | null;
    featured_image_url: string | null;
}

/* ---------------------------------------------------------------------------------------------
 * Inventory
 * ------------------------------------------------------------------------------------------- */

export type StockMovementTypeValue = 'initial' | 'stock_in' | 'stock_out' | 'adjustment' | 'transfer_in' | 'transfer_out' | 'sale' | 'return' | 'cancellation';
export type ManualStockMovementType = 'stock_in' | 'stock_out' | 'adjustment';
export type StockState = 'in' | 'low' | 'out';

export interface Warehouse {
    id: number;
    name: string;
    code: string;
    contact_person: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    city: string | null;
    country: string;
    is_default: boolean;
    status: CatalogStatus;
    items_count?: number;
    units?: number;
    created_at: string;
    updated_at: string;
}

export interface WarehouseOption {
    id: number;
    name: string;
    code: string;
    is_default?: boolean;
    status?: CatalogStatus;
}

/** One stock-tracked item (a simple product or one variation) with stock per warehouse. */
export interface InventoryItem {
    key: string;
    product_id: number;
    product_variation_id: number | null;
    product_name: string;
    variation_label: string | null;
    color_code: string | null;
    sku: string | null;
    image_url: string | null;
    quantity: number;
    low_stock_threshold: number;
    stock_state: StockState;
    cost_price: string | null;
    price: string | null;
    /** warehouse id => quantity */
    warehouses: Record<string, number>;
}

/** An item returned by the stock item picker search. */
export interface StockItemOption {
    key: string;
    product_id: number;
    product_variation_id: number | null;
    product_name: string;
    variation_label: string | null;
    color_code: string | null;
    sku: string | null;
    image_url: string | null;
    total: number;
    /** Stock in the selected warehouse, or null when no warehouse was given. */
    available: number | null;
}

export interface InventorySummary {
    items: number;
    units: number;
    low_stock: number;
    out_of_stock: number;
    cost_value: string;
    retail_value: string;
}

export interface StockMovement {
    id: number;
    type: StockMovementTypeValue;
    type_label: string;
    quantity: number;
    balance_after: number;
    product_id: number | null;
    product_variation_id: number | null;
    product_name: string;
    variation_label: string | null;
    sku: string | null;
    reason: string | null;
    reference: string | null;
    note: string | null;
    warehouse?: { id: number; name: string; code: string };
    admin?: { id: number; name: string } | null;
    stock_transfer_id: number | null;
    created_at: string;
}

export interface StockTransferItem {
    id: number;
    product_id: number | null;
    product_variation_id: number | null;
    product_name: string;
    variation_label: string | null;
    sku: string | null;
    quantity: number;
}

export interface StockTransfer {
    id: number;
    transfer_number: string;
    from_warehouse?: { id: number; name: string; code: string };
    to_warehouse?: { id: number; name: string; code: string };
    admin?: { id: number; name: string } | null;
    reference: string | null;
    note: string | null;
    total_quantity: number;
    items_count?: number;
    items?: StockTransferItem[];
    transferred_at: string;
    created_at: string;
}

/** A line on the stock entry / transfer forms. */
export interface StockLine {
    item: StockItemOption;
    quantity: number | string;
}

/** Reasons offered per manual movement type (config ecommerce.stock_reasons). */
export type StockReasons = Record<ManualStockMovementType, string[]>;

/* ---------------------------------------------------------------------------------------------
 * Sales: orders, customers, customer groups
 * ------------------------------------------------------------------------------------------- */

export type OrderStatus = 'pending' | 'confirmed' | 'processing' | 'on_hold' | 'shipped' | 'delivered' | 'cancelled' | 'refunded' | 'failed';
export type PaymentStatus = 'pending' | 'partially_paid' | 'paid' | 'partially_refunded' | 'refunded' | 'failed';
export type AddressType = 'billing' | 'shipping';

/** An address as stored on an order (snapshot). */
export interface AddressSnapshot {
    first_name: string | null;
    last_name: string | null;
    company: string | null;
    phone: string | null;
    email?: string | null;
    address_line_1: string | null;
    address_line_2: string | null;
    city: string | null;
    state: string | null;
    postcode: string | null;
    country: string | null;
}

export interface CustomerAddress extends AddressSnapshot {
    id: number;
    type: AddressType;
    label: string | null;
    is_default: boolean;
    created_at: string;
    updated_at: string;
}

export interface CustomerGroup {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    is_default: boolean;
    status: CatalogStatus;
    customers_count?: number;
    created_at: string;
    updated_at: string;
}

export interface CustomerGroupOption {
    id: number;
    name: string;
    is_default: boolean;
    status: CatalogStatus;
}

export interface Customer {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    avatar: string | null;
    status: UserStatus;
    customer_group_id: number | null;
    customer_group?: { id: number; name: string } | null;
    orders_count?: number;
    total_spent?: string;
    last_order_at?: string | null;
    email_verified_at: string | null;
    last_login_at: string | null;
    created_at: string;
    updated_at: string;
}

export interface CustomerStats {
    orders_count: number;
    counted_orders: number;
    total_spent: string;
    average_order: string;
    first_order_at: string | null;
    last_order_at: string | null;
}

export interface CustomerActivityEntry {
    id: string;
    type: string;
    description: string;
    by: string | null;
    ip_address: string | null;
    created_at: string;
}

export interface InternalNote {
    id: number;
    body: string;
    admin: string | null;
    created_at: string;
}

export interface OrderItem {
    id: number;
    product_id: number | null;
    product_variation_id: number | null;
    product_name: string;
    sku: string | null;
    variation_label: string | null;
    color_name: string | null;
    color_code: string | null;
    size: string | null;
    image_url: string | null;
    quantity: number;
    backordered_quantity: number;
    regular_price: string;
    discount_type: DiscountType | null;
    discount_value: string | null;
    discount_amount: string;
    unit_price: string;
    line_subtotal: string;
    line_discount: string;
    line_total: string;
    coupon_discount: string;
    tax_label: string | null;
    tax_rate: string;
    tax_amount: string;
    cost_price?: string | null;
    tax_class?: string | null;
}

export interface OrderStatusHistoryEntry {
    id: number;
    from_status: OrderStatus | null;
    to_status: OrderStatus;
    to_label: string;
    note: string | null;
    by: string | null;
    created_at: string;
}

export interface Order {
    id: number;
    order_number: string;
    status: OrderStatus;
    status_label: string;
    payment_method: string;
    payment_method_label: string;
    payment_status: PaymentStatus;
    payment_status_label: string;
    currency: string;
    customer_name: string;
    customer_email: string;
    customer_phone: string | null;
    is_guest: boolean;
    customer?: { id: number; name: string; email: string } | null;
    billing_address: AddressSnapshot;
    shipping_address: AddressSnapshot;
    items_count: number;
    subtotal: string;
    discount_total: string;
    coupon_code: string | null;
    coupon_discount: string;
    shipping_method_name: string | null;
    shipping_total: string;
    shipping_tax: string;
    tax_total: string;
    prices_include_tax: boolean;
    grand_total: string;
    amount_paid: string;
    amount_refunded: string;
    balance_due: string;
    payments?: Payment[];
    shipments?: Shipment[];
    invoices?: Invoice[];
    returns?: ReturnRequest[];
    cost_total?: string;
    gross_profit?: string;
    customer_note: string | null;
    stock_released_at?: string | null;
    ip_address?: string | null;
    items?: OrderItem[];
    status_history?: OrderStatusHistoryEntry[];
    notes?: InternalNote[];
    placed_at: string;
    created_at: string;
    updated_at: string;
}

/* ---------------------------------------------------------------------------------------------
 | Payments, shipping, coupons and tax
 * ------------------------------------------------------------------------------------------- */

export type PaymentTransactionType = 'payment' | 'refund';
export type PaymentTransactionStatus = 'pending' | 'completed' | 'failed';
export type ShipmentStatus = 'pending' | 'in_transit' | 'out_for_delivery' | 'delivered' | 'failed' | 'returned';
export type CouponType = 'percentage' | 'fixed_cart' | 'free_shipping';
export type CouponState = 'active' | 'scheduled' | 'expired' | 'used_up' | 'inactive';
export type ShippingMethodType = 'flat_rate' | 'free_shipping' | 'local_pickup';
export type FreeShippingRequirement = 'none' | 'min_amount' | 'coupon' | 'min_amount_or_coupon';

export interface Payment {
    id: number;
    type: PaymentTransactionType;
    type_label: string;
    status: PaymentTransactionStatus;
    status_label: string;
    method_name: string;
    amount: string;
    currency: string;
    transaction_id: string | null;
    order?: { id: number; order_number: string; customer_name: string; grand_total: string };
    gateway?: string;
    gateway_response?: Record<string, unknown> | null;
    note?: string | null;
    admin?: string | null;
    processed_at: string | null;
    created_at: string;
}

export interface ShipmentEvent {
    id: number;
    status: ShipmentStatus;
    status_label: string;
    location: string | null;
    note: string | null;
    created_at: string;
}

export interface Shipment {
    id: number;
    courier_id: number | null;
    courier_name: string | null;
    tracking_number: string | null;
    tracking_url: string | null;
    status: ShipmentStatus;
    status_label: string;
    order?: { id: number; order_number: string; customer_name: string; status: OrderStatus; status_label: string };
    cost?: string | null;
    note?: string | null;
    events?: ShipmentEvent[];
    shipped_at: string | null;
    delivered_at: string | null;
    created_at: string;
}

export interface Coupon {
    id: number;
    code: string;
    description: string | null;
    type: CouponType;
    type_label: string;
    amount: string;
    max_discount: string | null;
    min_order_amount: string | null;
    exclude_sale_items: boolean;
    usage_limit: number | null;
    usage_limit_per_customer: number | null;
    used_count: number;
    starts_at: string | null;
    expires_at: string | null;
    is_active: boolean;
    state: CouponState;
    discount_total?: string;
    products?: ProductSummary[];
    categories?: { id: number; name: string }[];
    created_at: string;
}

export interface ShippingClass {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    products_count?: number;
}

export interface ShippingZoneLocation {
    id?: number;
    country: string;
    region: string | null;
}

export interface ShippingMethod {
    id?: number;
    type: ShippingMethodType;
    name: string;
    description: string | null;
    delivery_estimate: string | null;
    cost: string;
    class_costs: Record<string, string> | null;
    free_shipping_requirement: FreeShippingRequirement | null;
    min_amount: string | null;
    is_taxable: boolean;
    is_active: boolean;
}

export interface ShippingZone {
    id: number;
    name: string;
    position: number;
    is_active: boolean;
    locations: ShippingZoneLocation[];
    methods: ShippingMethod[];
}

export interface Courier {
    id: number;
    name: string;
    code: string;
    phone: string | null;
    website: string | null;
    tracking_url: string | null;
    is_active: boolean;
    shipments_count?: number;
}

export interface PaymentMethod {
    id: number;
    code: string;
    name: string;
    description: string | null;
    instructions: string | null;
    gateway: string;
    customer_reference: boolean;
    collect_on_delivery: boolean;
    min_order_amount: string | null;
    max_order_amount: string | null;
    is_active: boolean;
    position: number;
    payments_count?: number;
}

export interface TaxRate {
    id: number;
    tax_class_id: number;
    name: string;
    country: string | null;
    region: string | null;
    rate: string;
    applies_to_shipping: boolean;
    is_active: boolean;
}

export interface TaxClass {
    id: number;
    slug: string;
    name: string;
    position: number;
    rates: TaxRate[];
    rates_count?: number;
}

export type MoneySeparator = 'comma' | 'dot' | 'space' | 'apostrophe' | 'none';

export interface StoreSettings {
    store_name: string;
    store_email: string;
    store_phone: string;
    store_address: string;
    store_logo: string;
    currency: string;
    currency_symbol: string;
    currency_position: MoneyFormat['position'];
    thousand_separator: MoneySeparator;
    decimal_separator: 'dot' | 'comma';
    price_decimals: string;
    default_country: string;
    order_prefix: string;
    low_stock_threshold: string;
    tax_enabled: boolean;
    prices_include_tax: boolean;
    tax_based_on: 'shipping' | 'billing';
    shipping_tax_class: string;
    shipping_enabled: boolean;
    guest_checkout: boolean;
    cod_paid_on_delivery: boolean;
    invoice_generation: 'order' | 'payment' | 'manual';
    invoice_prefix: string;
    credit_note_prefix: string;
    invoice_footer: string;
    returns_enabled: boolean;
    return_window_days: string;
    reviews_enabled: boolean;
    reviews_require_approval: boolean;
    reviews_verified_only: boolean;
    [emailSetting: `email_${string}`]: boolean;
}

export interface TaxReport {
    orders: number;
    sales: string;
    items_tax: string;
    shipping_tax: string;
    tax_total: string;
    rates: { label: string; rate: string; orders: number; taxable: string; tax: string }[];
    days: { date: string; orders: number; tax: string }[];
}

/* ---------------------------------------------------------------------------------------------
 | Invoices, returns, reviews and notifications
 * ------------------------------------------------------------------------------------------- */

export type InvoiceType = 'invoice' | 'credit_note';
export type InvoiceStatus = 'unpaid' | 'partially_paid' | 'paid' | 'partially_refunded' | 'refunded' | 'issued' | 'void';

export interface CreditNoteLine {
    order_item_id: number | null;
    product_name: string;
    variation_label: string | null;
    sku: string | null;
    quantity: number;
    total: string;
}

export interface Invoice {
    id: number;
    number: string;
    type: InvoiceType;
    type_label: string;
    status: InvoiceStatus;
    status_label: string;
    currency: string;
    customer_name: string;
    customer_email: string;
    billing_address: AddressSnapshot;
    lines?: CreditNoteLine[];
    subtotal: string;
    discount_total: string;
    shipping_total: string;
    tax_total: string;
    grand_total: string;
    note: string | null;
    credits_invoice?: string | null;
    return_request_id: number | null;
    order?: { id: number; order_number: string };
    admin?: string | null;
    issued_at: string;
    voided_at: string | null;
}

export type ReturnStatus = 'requested' | 'approved' | 'received' | 'completed' | 'rejected' | 'cancelled';
export type ReturnType = 'return' | 'refund_only';

export interface ReturnRequestItem {
    id: number;
    order_item_id: number;
    product_name: string;
    variation_label: string | null;
    sku: string | null;
    image_url: string | null;
    ordered_quantity: number;
    quantity: number;
    restocked_quantity: number;
    refund_total: string;
}

export interface ReturnRequestEvent {
    id: number;
    from_status: ReturnStatus | null;
    to_status: ReturnStatus;
    to_status_label: string;
    note: string | null;
    by: string | null;
    created_at: string;
}

export interface ReturnRequest {
    id: number;
    return_number: string;
    type: ReturnType;
    type_label: string;
    status: ReturnStatus;
    status_label: string;
    reason: string;
    reason_label: string;
    customer_note: string | null;
    admin_note?: string | null;
    currency: string;
    items_total: string;
    refund_amount: string | null;
    restocked_quantity?: number;
    order?: {
        id: number;
        order_number: string;
        customer_name: string;
        customer_email: string;
        status: OrderStatus;
        status_label: string;
        grand_total: string;
        amount_paid: string;
        refundable_amount: string;
    };
    items?: ReturnRequestItem[];
    events?: ReturnRequestEvent[];
    payment?: Payment | null;
    credit_note?: { id: number; number: string } | null;
    admin?: string | null;
    approved_at: string | null;
    received_at: string | null;
    completed_at: string | null;
    closed_at: string | null;
    created_at: string;
}

export type ReviewStatus = 'pending' | 'approved' | 'rejected';

export interface ProductReview {
    id: number;
    rating: number;
    title: string | null;
    body: string;
    author_name: string;
    author_email?: string | null;
    is_verified_purchase: boolean;
    status: ReviewStatus;
    status_label: string;
    reply: string | null;
    replied_at: string | null;
    reply_by?: string | null;
    product?: { id: number; name: string; slug: string };
    order?: { id: number; order_number: string } | null;
    user_id?: number | null;
    ip_address?: string | null;
    moderated_at?: string | null;
    created_at: string;
}

export interface AppNotification {
    id: string;
    type: string;
    title: string;
    message: string;
    url: string | null;
    read: boolean;
    created_at: string;
}

export interface OrderTransition {
    value: OrderStatus;
    label: string;
    releases_stock: boolean;
    restocks_by_default: boolean;
}

/** Signed-in admin plus effective roles/permissions (shared on every page as `auth`). */
export interface AdminSession {
    admin: Admin;
    roles: string[];
    permissions: PermissionName[];
    is_super_admin: boolean;
}

/** Permission-filtered sidebar, built by App\Services\AdminNavigation. */
export interface NavItem {
    label: string;
    href: string;
    icon: IconName;
    active: boolean;
}

export interface NavSection {
    heading: string | null;
    icon: IconName | null;
    /** Rendered as an expandable dropdown instead of a headed list. */
    collapsible: boolean;
    items: NavItem[];
}

export interface DashboardSummary {
    stats: {
        admins?: { total: number; active: number };
        users?: { total: number; by_status: Partial<Record<UserStatus, number>>; new_this_week: number };
        posts?: { total: number; by_status: Partial<Record<PostStatus, number>> };
        categories?: { total: number };
        roles?: { admin: number; user: number };
    };
    recent: {
        users?: User[];
        posts?: Post[];
    };
}

export interface Toast {
    type: 'success' | 'error' | 'info';
    message: string;
}

/** Props shared with every page by App\Http\Middleware\HandleInertiaRequests. */
export interface SharedProps {
    [key: string]: unknown;
    app: { name: string };
    store: { name: string; currency: MoneyFormat };
    auth: AdminSession | null;
    notifications: { unread: number; latest: AppNotification[] } | null;
    navigation: NavSection[];
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
        flashDataType: { toast?: Toast };
    }
}

/* ---------------------------------------------------------------------------------------------
 * Store dashboard and reports
 * ------------------------------------------------------------------------------------------- */

export interface ReportPeriodFilters {
    from: string;
    to: string;
    group: 'day' | 'week' | 'month' | 'year';
}

export interface DashboardProductRow {
    product_id: number | null;
    name: string;
    units: number;
    revenue: string;
}

export interface DashboardPeriodRow {
    label: string;
    orders: number;
    sales: string;
    revenue: string;
}

export interface EcommerceDashboard {
    period: ReportPeriodFilters;
    stats: {
        revenue: string;
        sales: string;
        orders: number;
        sales_orders: number;
        units: number;
        average_order: string;
        refunds: string;
        discounts: string;
        profit: string;
        products: number;
        customers: number;
        new_customers: number;
        low_stock: number;
        out_of_stock: number;
        pending_orders: number;
        processing_orders: number;
        completed_orders: number;
        cancelled_orders: number;
        refunded_orders: number;
    };
    previous: { revenue: string; sales: string; orders: number; profit: string; discounts: string };
    series: { label: string; orders: number; sales: string; revenue: string; profit: string; product_discounts: string; coupon_discounts: string }[];
    monthly: DashboardPeriodRow[];
    yearly: DashboardPeriodRow[];
    best_sellers: DashboardProductRow[];
    top_revenue: DashboardProductRow[];
    discounts: { product: string; coupon: string; rate: number; coupon_orders: number; top_coupons: { code: string; uses: number; discount: string }[] };
    profit: { revenue: string; cost: string; profit: string; margin: number; shipping: string; tax: string };
    inventory: {
        items: number;
        units: number;
        low_stock: number;
        out_of_stock: number;
        cost_value: string;
        retail_value: string;
        warehouses: { name: string; units: number; cost_value: string }[];
    } | null;
    recent_orders:
        | {
              id: number;
              order_number: string;
              customer_name: string;
              status: OrderStatus;
              status_label: string;
              payment_status: string;
              grand_total: string;
              currency: string;
              items_count: number;
              placed_at: string;
          }[]
        | null;
    recent_customers: { id: number; name: string; email: string; orders_count: number; created_at: string | null }[] | null;
}

export type ReportValueType = 'text' | 'number' | 'money' | 'percent' | 'date';

export interface ReportColumn {
    key: string;
    label: string;
    type: ReportValueType;
}

export type ReportRow = Record<string, string | number | null>;

export interface ReportTable {
    title: string | null;
    columns: ReportColumn[];
    rows: ReportRow[];
    totals: ReportRow | null;
}

export interface ReportResult {
    key: string;
    title: string;
    description: string;
    period: ReportPeriodFilters;
    periodic: boolean;
    summary: { label: string; value: string | number; type: ReportValueType }[];
    tables: ReportTable[];
    chart: { type: 'line' | 'bar' | 'hbar'; x: string; series: string[] } | null;
    notes: string[];
}

export interface ReportSection {
    section: string;
    reports: { key: string; title: string; description: string }[];
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NotificationEvent;
use App\Enums\TaxBasis;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateStoreSettingsRequest;
use App\Services\StoreSettingsService;
use App\Services\TaxService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Store settings: store details, currency, checkout, stock, tax, shipping, payments, invoices,
 * returns, reviews and emails.
 * Route permissions: store-settings.view, store-settings.update.
 */
class StoreSettingController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly StoreSettingsService $settings) {}

    public function edit(TaxService $tax): Response
    {
        return Inertia::render('StoreSettings/Edit', [
            'settings' => $this->settings->all(),
            'logoUrl' => $this->settings->logoUrl(),
            'currencyPositions' => [
                ['value' => 'left', 'label' => 'Before the amount (৳99.00)'],
                ['value' => 'right', 'label' => 'After the amount (99.00৳)'],
                ['value' => 'left_space', 'label' => 'Before, with a space (৳ 99.00)'],
                ['value' => 'right_space', 'label' => 'After, with a space (99.00 ৳)'],
            ],
            'separators' => [
                ['value' => 'comma', 'label' => 'Comma (1,000)'],
                ['value' => 'dot', 'label' => 'Dot (1.000)'],
                ['value' => 'space', 'label' => 'Space (1 000)'],
                ['value' => 'apostrophe', 'label' => "Apostrophe (1'000)"],
                ['value' => 'none', 'label' => 'None (1000)'],
            ],
            'taxBases' => TaxBasis::options(),
            'taxClasses' => collect($tax->classOptions())->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'currency' => config('ecommerce.currency'),
            'invoiceGeneration' => [
                ['value' => 'order', 'label' => 'When the order is placed'],
                ['value' => 'payment', 'label' => 'When the order is fully paid'],
                ['value' => 'manual', 'label' => 'Only when staff issue it'],
            ],
            'notificationEvents' => NotificationEvent::settings(),
        ]);
    }

    public function update(UpdateStoreSettingsRequest $request): RedirectResponse
    {
        $this->settings->update($request->validated());
        $this->toast('Store settings saved.');

        return back();
    }
}

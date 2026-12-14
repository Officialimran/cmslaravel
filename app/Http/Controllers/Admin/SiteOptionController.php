<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSiteOptionsRequest;
use App\Services\SiteOptionService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Global website settings page (Appearance → Site Options).
 * Route permissions: settings.view (page), settings.update (save).
 */
class SiteOptionController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly SiteOptionService $siteOptions) {}

    public function edit(): Response
    {
        return Inertia::render('SiteOptions/Edit', [
            'options' => $this->siteOptions->forAdmin(),
            'platforms' => collect(config('site-options.social_platforms'))
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values(),
            'limits' => [
                'maxSocialLinks' => config('site-options.max_social_links'),
                'maxNotificationEmails' => config('site-options.max_notification_emails'),
            ],
            'defaultCopyright' => SiteOptionService::DEFAULT_COPYRIGHT,
        ]);
    }

    public function update(SaveSiteOptionsRequest $request): RedirectResponse
    {
        $this->siteOptions->update($request->validated());
        $this->toast('Site options saved.');

        return back();
    }
}

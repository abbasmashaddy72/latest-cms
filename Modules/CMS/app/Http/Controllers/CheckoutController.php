<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers;

use Illuminate\View\View;
use Modules\CMS\Contracts\PublicPlanCatalogue;
use Modules\CMS\Models\Page;
use Modules\CMS\Settings\WebsiteSettings;

/** Compatibility route name for the informational catalogue. Payments belong to Tenant/Payment. */
class CheckoutController
{
    public function plans(PublicPlanCatalogue $catalogue): View
    {
        abort_unless(! tenancy()->initialized && app(WebsiteSettings::class)->show_plans, 404);

        return app(PageController::class)->render(new Page(['title' => __('cms::labels.website.plans')]), 'plans', ['plans' => $catalogue->cards()]);
    }
}

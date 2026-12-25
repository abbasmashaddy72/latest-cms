<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Contracts\PublicPlanCatalogue as Contract;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\CMS\Support\SafeUrl;
use Modules\Tenant\Models\Plan;

class PublicPlanCatalogueAdapter implements Contract
{
    public function cards(): array
    {
        $contact = SafeUrl::resolve(app(WebsiteSettings::class)->contact_url);

        return Plan::publiclyAvailable()
            ->limit(50)
            ->get()
            ->map(function (Plan $plan) use ($contact): array {
                $card = $plan->publicCard();
                $card['contact_url'] = $contact;

                return $card;
            })->all();
    }
}

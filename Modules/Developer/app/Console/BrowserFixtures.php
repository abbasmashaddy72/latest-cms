<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\AI\Enums\AiCreditTransactionStatusEnum;
use Modules\AI\Models\AiCreditPlan;
use Modules\AI\Models\AiCreditTransaction;
use Modules\AI\Models\CreditReservation;
use Modules\AI\Services\AiCreditSettingsService;
use Modules\AI\Services\CreditService;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\Role;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\InsuranceCompany;
use Modules\InCore\Models\PolicyType;
use Modules\InCore\Models\Tenant\AiPolicyImportRequest;
use Modules\InCore\Services\PolicyDemoSeeder;
use Modules\Tenant\DemoData\DemoDataManager;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\TenantOnboarding;
use Modules\Tenant\Services\TenantProvisioner;
use RuntimeException;

/** Prepares only an explicitly named, dedicated local browser fixture tenant. */
class BrowserFixtures extends Command
{
    protected $signature = 'browser:fixtures {--domain=browser-readiness-mock.insure360.test} {--source-domain=demo-insurance-consolidator.insure360.test} {--existing-tenant : Add only tagged disposable records inside the explicitly selected existing product tenant} {--batch-sizes=2 : Comma-separated fixture batch sizes (2, 10, 15, or 21)} {--policy-directory= : Select approved local PDFs for mocked imports} {--apply : Prepare dedicated local fixture data}';

    protected $description = 'Prepare a local isolated tenant, private login and synthetic mocked policy PDFs.';

    public function handle(): int
    {
        if (! app()->environment('local') || tenancy()->initialized) {
            throw new RuntimeException('Browser fixtures require local central context.');
        }
        $batchSizes = explode(',', (string) $this->option('batch-sizes'));
        validator(['batch_sizes' => $batchSizes], ['batch_sizes' => 'required|array|min:1|max:4', 'batch_sizes.*' => 'required|integer|distinct|in:2,10,15,21'])->validate();
        $batchSizes = array_map('intval', $batchSizes);
        $policyDirectory = $this->option('policy-directory');
        if ($policyDirectory !== null && (! is_dir($policyDirectory) || is_link($policyDirectory))) {
            throw new RuntimeException('The local policy directory is unavailable or is a symbolic link.');
        }
        $names = ['single', 'batch-a', 'batch-b', 'renewal'];
        foreach ($batchSizes as $size) {
            if ($size !== 2) {
                foreach (range(1, $size) as $index) {
                    $names[] = 'batch-' . $size . '-' . $index;
                }
            }
        }
        $domain = (string) $this->option('domain');
        $existingTenant = (bool) $this->option('existing-tenant');

        if (! $existingTenant && ! preg_match('/^browser-readiness-[a-z0-9-]+\.insure360\.test$/D', $domain)) {
            throw new RuntimeException('Only browser-readiness-*.insure360.test fixture domains are supported.');
        }
        $source = Tenant::query()
            ->whereHas('domains', fn ($query) => $query->where('domain', $existingTenant ? $domain : $this->option('source-domain')))
            ->firstOrFail();
        $plan = $source->subscriptions()
            ->activeAndNotExpired()
            ->with('plan')
            ->latest('id')
            ->firstOrFail()->plan;
        $tenant = Tenant::query()
            ->whereHas('domains', fn ($query) => $query->where('domain', $domain))
            ->first();

        if (! $existingTenant && $tenant && $tenant->company_name !== 'Browser Readiness Fixture') {
            throw new RuntimeException('The requested domain belongs to an unrelated tenant.');
        }

        if ($existingTenant) {
            $enabled = collect(app(ModuleManager::class)->statusOverview($source))->where('status', 'enabled')->pluck('key');

            if (! $tenant || ! $tenant->is_active || $tenant->provisioning_status !== 'ready' || ! $enabled->contains('health') || ! $enabled->contains('ai')) {
                throw new RuntimeException('Existing product fixtures require an active ready tenant with Health and AI entitlements. No tenant or module will be provisioned.');
            }
            $firstPurchase = AiCreditTransaction::query()
                ->valid()
                ->where('tenant_id', $tenant->id)
                ->whereColumn('credits_used', '<', 'credits_purchased')
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->first();

            if ($firstPurchase && ! str_starts_with((string) $firstPurchase->order_id, 'BROWSER-CREDIT-') && $firstPurchase->expiry_date->lessThanOrEqualTo(now()->addHour())) {
                throw new RuntimeException('An unrelated credit purchase would be consumed before the disposable test credit pool. Existing wallet data was preserved.');
            }
        }

        if (! $this->option('apply')) {
            if ($policyDirectory !== null && $tenant) {
                $tenant->run(fn (): array => $this->selectPolicyPdfs($policyDirectory, count($names)));
            }
            $this->info('Preview only: dedicated fixture ' . $domain . '; plan ' . $plan->title . '. Use --apply to prepare it.');

            return self::SUCCESS;
        }
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Http::preventStrayRequests();

        if (! $tenant) {
            $tenant = app(TenantOnboarding::class)
                ->create([
                    'company_name' => 'Browser Readiness Fixture',
                    'company_email' => 'browser-readiness@example.test',
                    'company_phone_no' => '9000000001',
                    'company_address' => 'Synthetic local browser fixture',
                    'contact_person_name' => 'Browser Test Administrator',
                    'contact_person_no' => '9000000001',
                    'country_id' => $source->country_id,
                    'state_id' => $source->state_id,
                    'city_id' => $source->city_id,
                    'pin_code' => $source->pin_code,
                ], $domain, $plan, ['idempotency_key' => 'browser-readiness-' . $domain]);
            app(TenantProvisioner::class)->provision($tenant);
        }

        if ($tenant->fresh()->provisioning_status !== 'ready') {
            throw new RuntimeException('Fixture provisioning is incomplete. Review its diagnostics before retrying.');
        }
        $actor = $existingTenant ? null : CentralUser::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'Super Admin')->where('guard_name', 'web'))
            ->firstOrFail();
        $directory = storage_path('framework/testing/browser-fixtures/' . $tenant->id);
        File::ensureDirectoryExists($directory, 0700);
        $authFile = $directory . '/auth.json';

        if (is_link($authFile)) {
            throw new RuntimeException('Fixture authentication files cannot be symlinks.');
        }
        $password = is_file($authFile) ? json_decode((string) file_get_contents($authFile), true, flags: JSON_THROW_ON_ERROR)['password'] : Str::password(24);
        config(['tenant.demo_data.enabled' => true]);
        $fixture = $tenant->run(function () use ($actor, $password, $directory, $tenant, $existingTenant, $batchSizes, $policyDirectory, $names): array {
            $localPdfs = $policyDirectory === null ? [] : $this->selectPolicyPdfs($policyDirectory, count($names));
            $user = TenantUser::query()->firstOrNew(['email' => 'browser-readiness+' . $tenant->getTenantKey() . '@example.test']);

            if ($user->exists && $existingTenant && $user->name !== 'Browser Readiness Test User') {
                throw new RuntimeException('The fixture email belongs to an unrelated user. No credentials or permissions were changed.');
            }

            if ($user->exists && $existingTenant && ! is_file($directory . '/auth.json')) {
                throw new RuntimeException('The existing fixture identity has no private authentication record. Its password was preserved.');
            }

            if (! $user->exists || ! $existingTenant) {
                $user->fill([
                    'name' => 'Browser Readiness Test User',
                    'password' => $password,
                    'is_active' => true,
                    'email_verified_at' => now(),
                    'force_renew_password' => false,
                ]);
                $user->save();
            }
            $role = Role::query()
                ->where('name', 'Super Admin')
                ->where('guard_name', 'tenant')
                ->firstOrFail();
            $user->syncRoles([$role]);
            auth('tenant')->setUser($user);
            $creditPlan = AiCreditPlan::query()
                ->where('total_credits', '>', 0)
                ->where('credits_per_import', '>', 0)
                ->firstOrFail();
            $tenantId = (string) $tenant->getTenantKey();
            $usedCredits = app(CreditService::class)->getUserUsedCredits($tenantId, (int) $user->id);
            $reservedCredits = (int) CreditReservation::query()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->id)
                ->where('status', 'reserved')
                ->where('expires_at', '>', now())
                ->sum('credits');
            $fixtureCreditBudget = (array_sum($batchSizes) + 2) * (int) $creditPlan->credits_per_import;
            $previousGuard = auth()->getDefaultDriver();

            try {
                auth()->shouldUse('tenant');
                app(AiCreditSettingsService::class)->saveUserOverride($tenantId, (int) $user->id, false, $usedCredits + $reservedCredits + $fixtureCreditBudget);
            } finally {
                auth()->shouldUse($previousGuard);
            }

            if (! $existingTenant) {
                app(DemoDataManager::class)->request('generate', ['health_policies'], 'small', 'central:' . $actor->id, true);
            }
            $customer = Customer::query()
                ->isActive()
                ->whereJsonContains('line_of_businesses', 'health')
                ->firstOrFail();
            $policies = [];

            if ($existingTenant) {
                foreach ([
                    'expired' => -14,
                    'due' => 14,
                    'active' => 180,
                ] as $state => $days) {
                    $end = today()->addDays($days);
                    $start = $end->copy()->subYear()->addDay();
                    $policies[$state] = app(PolicyDemoSeeder::class)
                        ->create('health', 'BROWSER-HEALTH-' . Str::upper(Str::uuid()) . '-' . strtoupper($state), 8, $customer, [
                            'issued_date' => $start->toDateString(),
                            'start_date' => $start->toDateString(),
                            'end_date' => $end->toDateString(),
                            'remarks' => 'Disposable browser readiness lifecycle fixture. No external payment or insurance binding.',
                        ]);
                }
            } else {
                $policies = app(PolicyDemoSeeder::class)->renewalFixtures();
            }

            if (! $policies['expired']->isActionableForRenewal()) {
                $end = today()->subDays(14);
                $start = $end->copy()->subYear()->addDay();
                $policies['expired'] = app(PolicyDemoSeeder::class)
                    ->create('health', 'BROWSER-HEALTH-' . Str::upper(Str::uuid()) . '-EXPIRED', 8, state: [
                        'issued_date' => $start->toDateString(),
                        'start_date' => $start->toDateString(),
                        'end_date' => $end->toDateString(),
                        'remarks' => 'Disposable browser readiness lifecycle fixture. No external payment or insurance binding.',
                    ]);
            }

            $customer = Customer::query()
                ->isActive()
                ->whereJsonContains('line_of_businesses', 'health')
                ->firstOrFail();
            $company = InsuranceCompany::query()->isActive()->firstOrFail();
            $type = PolicyType::query()
                ->isActive()
                ->lineOfBusinessName('health')
                ->firstOrFail();
            $importCode = $policies['active']->intermediaryCode;
            abort_unless($importCode !== null && $importCode->is_active, 409);
            $documents = $files = [];

            foreach ($names as $index => $name) {
                $number = 'BROWSER-AI-' . Str::upper(Str::random(12));
                $pdf = $policyDirectory === null
                    ? app('dompdf.wrapper')->loadHTML('<h1>SYNTHETIC TEST POLICY</h1><p>' . $number . '</p>')->output()
                    : File::get($localPdfs[$index]);
                $filename = $directory . '/' . $name . '.pdf';
                file_put_contents($filename, $pdf);
                chmod($filename, 0600);
                $files[$name] = $filename;
                $documents[hash('sha256', $pdf)] = [
                    'policy_number' => $number,
                    'issued_date' => ($name === 'renewal' ? today()->subDay() : today())->toDateString(),
                    'start_date' => today()->toDateString(),
                    'end_date' => today()->addYear()->subDay()->toDateString(),
                    'net_premium' => 1000,
                    'c_gst' => 90,
                    's_gst' => 90,
                    'final_premium' => 1180,
                    'received_premium' => 0,
                    'due_premium' => 1180,
                    'business_type' => 'new',
                    'customer_name' => $customer->name,
                    'insurance_company' => str_starts_with($name, 'batch-') ? $importCode->insuranceCompany?->name : $company->name,
                    'policy_type' => $type->name,
                    'remarks' => 'Synthetic local mocked import. No external provider or insurance binding.',
                    'plan_name' => 'Synthetic Browser Health',
                    'sum_insured' => 500000,
                ];
            }

            return [
                'email' => $user->email,
                'user_id' => $user->id,
                'files' => $files,
                'documents' => $documents,
                'policy_details' => ['intermediary_code_id' => $importCode->id, 'policy_type_id' => $type->id],
                'intermediary_code_label' => $importCode->code,
                'quota_fixture' => [
                    'user_id' => (int) $user->id,
                    'used_credits' => $usedCredits,
                    'reserved_credits' => $reservedCredits,
                    'new_document_budget' => $fixtureCreditBudget,
                    'quota' => $usedCredits + $reservedCredits + $fixtureCreditBudget,
                ],
                'renewal_fixture_ids' => array_map(fn ($policy): int => (int) $policy->id, $policies),
            ];
        });
        $creditPlan = AiCreditPlan::query()
            ->where('total_credits', '>', 0)
            ->where('credits_per_import', '>', 0)
            ->firstOrFail();
        $credit = AiCreditTransaction::query()
            ->firstOrCreate(['order_id' => 'BROWSER-CREDIT-' . $tenant->id . ($existingTenant ? '-' . Str::uuid() : '')], [
                'tenant_id' => $tenant->id,
                'credit_plan_id' => $creditPlan->id,
                'amount_paid' => $creditPlan->price,
                'currency' => 'INR',
                'credits_purchased' => $creditPlan->total_credits,
                'credits_per_import' => $creditPlan->credits_per_import,
                'validity_days' => $creditPlan->validity,
                'razorpay_payment_id' => 'BROWSER-MOCK-' . $tenant->id,
                'status' => AiCreditTransactionStatusEnum::Paid,
                'payment_response' => ['source' => 'local-browser-fixture'],
                'date' => today(),
                'expiry_date' => $existingTenant ? now()->addHour() : today()->addDays(max(1, (int) $creditPlan->validity)),
            ]);
        $fixture['credit_transaction_id'] = (int) $credit->id;
        $fixture['existing_product_tenant'] = $existingTenant;
        $fixture['pdf_source'] = $policyDirectory === null ? 'synthetic' : 'local-corpus';
        $manifestDirectory = storage_path('framework/testing/browser-ai');
        File::ensureDirectoryExists($manifestDirectory, 0700);
        $manifest = $manifestDirectory . '/' . $tenant->id . '.json';
        file_put_contents($manifest, json_encode([
            'tenant_id' => (string) $tenant->id,
            'expires_at' => time() + ($existingTenant ? 3000 : 7200),
            'documents' => $fixture['documents'],
        ], JSON_THROW_ON_ERROR));
        chmod($manifest, 0600);
        unset($fixture['documents']);
        file_put_contents($authFile, json_encode([
            ...$fixture,
            'password' => $password,
            'domain' => $domain,
            'tenant_id' => (string) $tenant->id,
            'mocked' => true,
        ], JSON_THROW_ON_ERROR));
        chmod($authFile, 0600);
        $this->info('Prepared isolated mocked tenant. Private browser fixture: ' . $authFile);

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function selectPolicyPdfs(string $directory, int $count): array
    {
        $selected = [];

        foreach (File::files($directory) as $file) {
            if ($file->isLink() || strtolower($file->getExtension()) !== 'pdf' || $file->getSize() > 20 * 1024 * 1024) {
                continue;
            }
            $path = $file->getPathname();
            if (file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
                continue;
            }
            $hash = hash_file('sha256', $path);
            if ($hash === false || isset($selected[$hash]) || AiPolicyImportRequest::where('line_of_business', 'health')->where('import_hash', $hash)->exists()) {
                continue;
            }
            $selected[$hash] = $path;
            if (count($selected) === $count) {
                return array_values($selected);
            }
        }

        throw new RuntimeException("The policy directory must contain {$count} distinct, unused PDFs within the upload limit.");
    }
}

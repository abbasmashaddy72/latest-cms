<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Modules\Developer\Services\ArchitectureAnalyzer;
use Tests\TestCase;

class ArchitectureAnalyzerTest extends TestCase
{
    public function test_deliberately_bad_sources_report_the_owning_rules(): void
    {
        $analyzer = app(ArchitectureAnalyzer::class);
        $business = '<?php use Modules\\InCore\\Models\\Customer; class Bad { public function run() { Customer::create([]); } }';
        $findings = $analyzer->inspectSource($business, 'Modules/Base/app/Bad.php', 'base');
        self::assertContains('AC-OWNERSHIP-001', array_column($findings, 'rule_id'));
        self::assertContains('CRITICAL', array_column($findings, 'severity'));
        $root = $analyzer->inspectRootSource($business, 'app/Http/Controllers/Bad.php');
        self::assertContains('AC-ROOT-BUSINESS-PERSISTENCE', array_column($root, 'rule_id'));
        self::assertSame([], $analyzer->inspectRootSource($business, 'app/Integrations/CustomerAdapter.php'));
        self::assertContains('AC-ROOT-BUSINESS-PERSISTENCE', array_column($analyzer->inspectRootSource($business, 'app/Providers/BadProvider.php'), 'rule_id'));
        $dynamic = '<?php $model = "Modules\\\\InCore\\\\Models\\\\Customer"; $model::create([]);';
        self::assertContains('AC-ROOT-BUSINESS-PERSISTENCE', array_column($analyzer->inspectRootSource($dynamic, 'app/Http/Controllers/Bad.php'), 'rule_id'));
        $environment = $analyzer->inspectSource('<?php $key = env("SECRET");', 'Modules/Comms/app/Bad.php', 'comms');
        self::assertContains('AC-CONFIG-001', array_column($environment, 'rule_id'));
        $payment = $analyzer->inspectSource('<?php $transport = "Razorpay";', 'Modules/CMS/app/Bad.php', 'cms');
        self::assertContains('AC-CMS-PAYMENT-001', array_column($payment, 'rule_id'));
    }

    public function test_alias_only_compatibility_is_visible_and_cannot_hide_owned_logic(): void
    {
        $analyzer = app(ArchitectureAnalyzer::class);
        $source = '<?php namespace Modules\\IAM\\Mail; use Modules\\Comms\\Mail\\ConfigurationTestMail; /** @deprecated Compatibility until 2.0 */ class_alias(ConfigurationTestMail::class, __NAMESPACE__ . "\\\\TenantMailTestMail");';
        $path = 'Modules/IAM/app/Mail/TenantMailTestMail.php';
        $findings = $analyzer->inspectSource($source, $path, 'iam', [], ['comms']);
        self::assertContains('AC-COMPATIBILITY-ALIAS', array_column($findings, 'rule_id'));
        self::assertNotContains('AC-OWNERSHIP-001', array_column($findings, 'rule_id'));
        $unsafe = $analyzer->inspectSource($source . ' new ConfigurationTestMail("company", "recipient", "https://example.test");', $path, 'iam', [], ['comms']);
        self::assertContains('AC-OWNERSHIP-001', array_column($unsafe, 'rule_id'));
        $undocumented = $analyzer->inspectSource(str_replace('/** @deprecated Compatibility until 2.0 */', '', $source), $path, 'iam', [], ['comms']);
        self::assertContains('AC-OWNERSHIP-001', array_column($undocumented, 'rule_id'));
    }

    public function test_root_catalogue_requires_canonical_composition_and_fingerprints_repeat(): void
    {
        $analyzer = app(ArchitectureAnalyzer::class);
        $source = '<?php return [];';
        $first = $analyzer->inspectRootSource($source, 'bootstrap/providers.php');
        self::assertContains('AC-ROOT-CATALOGUE', array_column($first, 'rule_id'));
        self::assertSame($first, $analyzer->inspectRootSource($source, 'bootstrap/providers.php'));
    }

    public function test_runtime_configuration_finding_clears_only_for_owned_configuration(): void
    {
        $analyzer = app(ArchitectureAnalyzer::class);
        $bad = '<?php $key = env("SECRET");';
        self::assertContains('AC-CONFIG-001', array_column($analyzer->inspectSource($bad, 'Modules/Comms/app/Bad.php', 'comms'), 'rule_id'));
        self::assertSame([], $analyzer->inspectSource($bad, 'Modules/Comms/config/config.php', 'comms'));
        self::assertSame([], $analyzer->inspectSource('<?php $key = config("comms.secret");', 'Modules/Comms/app/Good.php', 'comms'));
        self::assertContains('AC-ROOT-CONFIG', array_column($analyzer->inspectRootSource($bad, 'app/Providers/Bad.php'), 'rule_id'));
        self::assertSame([], $analyzer->inspectRootSource($bad, 'config/comms.php'));
    }

    public function test_payment_transport_finding_respects_the_payment_owner_and_public_contract(): void
    {
        $analyzer = app(ArchitectureAnalyzer::class);
        $bad = '<?php use Razorpay\\Api\\Api; new Api("key", "secret");';
        self::assertContains('AC-PAYMENT-TRANSPORT', array_column($analyzer->inspectSource($bad, 'Modules/Comms/app/Bad.php', 'comms'), 'rule_id'));
        self::assertSame([], $analyzer->inspectSource($bad, 'Modules/Payment/app/Good.php', 'payment'));
        $contract = '<?php use Modules\\Payment\\Contracts\\PaymentGateway; function pay(PaymentGateway $gateway) {}';
        self::assertSame([], $analyzer->inspectSource($contract, 'Modules/CMS/app/Good.php', 'cms', [], ['payment']));
    }

    public function test_root_catalogue_finding_clears_for_canonical_loader_and_registry(): void
    {
        $source = '<?php use Modules\\Base\\Modules\\ManifestLoader; use Modules\\Base\\Modules\\ModuleRegistry; return (new ManifestLoader("Modules"))->enabled("modules_statuses.json", new ModuleRegistry);';
        self::assertSame([], app(ArchitectureAnalyzer::class)->inspectRootSource($source, 'bootstrap/providers.php'));
    }
}

<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\File;
use Modules\Developer\Console\Commands\CheckAndManageLabels;
use Modules\Developer\Developer\PhpLanguageFiles;
use Modules\Developer\Developer\ReviewedTranslations;
use Modules\Developer\Developer\SourceDiscovery;
use Modules\Developer\Developer\TranslationKeyNamer;
use PhpParser\ParserFactory;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class TranslationManagerTest extends TestCase
{
    public function test_english_ui_files_match_the_reviewed_catalogue(): void
    {
        $catalogue = ReviewedTranslations::files();
        $files = app(PhpLanguageFiles::class);

        $paths = [...glob(base_path('Modules/*/lang/en/*.php')), ...glob(lang_path('en/*.php'))];
        self::assertNotEmpty($paths);

        foreach ($paths as $path) {
            if (! in_array(pathinfo($path, PATHINFO_FILENAME), ReviewedTranslations::CATEGORIES, true)) {
                continue;
            }
            $relative = substr($path, strlen(base_path()) + 1);
            self::assertArrayHasKey($relative, $catalogue);
            self::assertEquals($files->load($path), $catalogue[$relative], $relative);
        }
    }

    public function test_framework_action_names_keep_translated_defaults_while_custom_actions_need_captions(): void
    {
        $source = "<?php use Filament\\Actions\\ViewAction; use Filament\\Actions\\Action; return [ViewAction::make('internal_view_modal'), Action::make('internal_custom_modal'), ViewAction::make('another_internal_id')->label('Inspect Import')];";
        $calls = $this->invoke($this->command(), 'runtimeLiteralCalls', $source);
        self::assertNotContains('Internal View Modal', array_column($calls, 'value'));
        self::assertContains('Internal Custom Modal', array_column($calls, 'value'));
        self::assertContains('Inspect Import', array_column($calls, 'value'));
    }

    public function test_enum_iteration_captions_expand_without_unrelated_runtime_reference_state(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'insure360-caption-enum-');
        File::put($path, '<?php use Modules\\Developer\\Tests\\Feature\\TranslationIterationFixture; foreach (TranslationIterationFixture::cases() as $case) { $case->caption(); }');

        try {
            self::assertSame(['first_label', 'second_label'], $this->invoke($this->command(), 'enumIterationMethodValues', $path, 'case', 'caption'));
        } finally {
            File::delete($path);
        }
    }

    public function test_unused_key_analysis_keeps_exact_and_dictionary_references_without_prefix_collisions(): void
    {
        $command = $this->command();
        $references = ['cms::labels.website' => ['dictionary'], 'hrm::labels.active' => ['field']];
        self::assertTrue($this->invoke($command, 'translationHasReference', 'cms::labels.website.contact.email', $references));
        self::assertTrue($this->invoke($command, 'translationHasReference', 'hrm::labels.active', $references));
        self::assertFalse($this->invoke($command, 'translationHasReference', 'cms::labels.website_other.contact', $references));
        self::assertFalse($this->invoke($command, 'translationHasReference', 'hrm::labels.active_until', $references));
    }

    public function test_atomic_writes_preserve_source_permissions_and_new_catalogues_are_not_executable(): void
    {
        $directory = sys_get_temp_dir() . '/insure360-label-permissions-' . bin2hex(random_bytes(5));
        File::ensureDirectoryExists($directory);
        $existing = $directory . '/existing.php';
        $new = $directory . '/new.php';
        File::put($existing, "<?php return ['status' => 'Old'];");
        chmod($existing, 0640);
        $previousMask = umask(0000);

        try {
            $command = $this->command();
            $this->invoke($command, 'writeFile', $existing, "<?php return ['status' => 'Updated'];");
            $this->invoke($command, 'commitPlannedWrites');
            clearstatcache(true, $existing);
            self::assertSame(0640, fileperms($existing) & 0777);
            (new PhpLanguageFiles)->write($new, ['status' => 'New']);
            clearstatcache(true, $new);
            self::assertSame(0644, fileperms($new) & 0777);
        } finally {
            umask($previousMask);
            File::deleteDirectory($directory);
        }
    }

    public function test_pending_placeholders_are_rejected_without_misclassifying_business_pending_values(): void
    {
        $directory = sys_get_temp_dir() . '/insure360-label-values-' . bin2hex(random_bytes(5)) . '/Modules/TranslationFixture';
        $path = $directory . '/lang/en/labels.php';
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "<?php return ['empty' => '', 'todo' => '[TODO] Translate this', 'self' => 'translationfixture::labels.self', 'pending' => 'Pending', 'pending_payments' => 'Pending payments'];");
        $this->mock(SourceDiscovery::class)->shouldReceive('modules')->andReturn([$directory]);
        $command = $this->command();

        try {
            $this->invoke($command, 'validatePendingTranslationValues');
            $errors = implode(' ', $this->state($command, 'errors'));
            self::assertStringContainsString('labels.empty', $errors);
            self::assertStringContainsString('labels.todo', $errors);
            self::assertStringContainsString('labels.self', $errors);
            self::assertStringNotContainsString('labels.pending', $errors);
        } finally {
            File::deleteDirectory(dirname($directory, 2));
        }
    }

    public function test_manifest_label_keys_are_validated_and_permission_identifiers_are_not_treated_as_translations(): void
    {
        $directory = sys_get_temp_dir() . '/insure360-label-metadata-' . bin2hex(random_bytes(5));
        File::ensureDirectoryExists($directory);
        File::put($directory . '/module.json', json_encode(['custom_permissions' => [
            ['label_key' => 'incore::labels.status', 'permission_key' => 'view_broker::company'],
            ['description_key' => 'incore::messages.confirmed_missing_metadata_test'],
        ]], JSON_THROW_ON_ERROR));
        $discovery = $this->mock(SourceDiscovery::class);
        $discovery->shouldReceive('modules')->andReturn([$directory]);
        $discovery->shouldReceive('files')->andReturn([]);
        $discovery->shouldReceive('moduleDirectory')->andReturn(module_path('InCore'));
        $command = $this->command();

        try {
            $references = $this->invoke($command, 'collectTranslationReferences');
            self::assertSame(['incore::labels.status', 'incore::messages.confirmed_missing_metadata_test'], array_column($references, 'key'));
            foreach ($references as $reference) {
                $this->invoke($command, 'validateSingleReference', $reference, 'en');
            }
            self::assertCount(1, $this->state($command, 'errors'));
            self::assertStringContainsString('confirmed_missing_metadata_test', $this->state($command, 'errors')[0]);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_conditional_dynamic_keys_validate_every_branch_instead_of_ignoring_them(): void
    {
        $command = $this->command();
        $reference = $this->reference(module_path('CMS', 'resources/views/filament/forms/theme-gallery.blade.php'), "'cms::labels.website.' . (\$exact ? 'theme_palette_exact' : 'theme_palette_approximate')");
        $expanded = $this->invoke($command, 'expandDynamicTranslationReference', $reference);

        self::assertSame(['cms::labels.website.theme_palette_exact', 'cms::labels.website.theme_palette_approximate'], array_column($expanded, 'key'));
        $expanded[1]['key'] = 'cms::labels.website.deliberately_missing_translation_test';

        foreach ($expanded as $key) {
            $this->invoke($command, 'validateSingleReference', $key, 'en');
        }
        self::assertCount(1, $this->state($command, 'errors'));
        self::assertStringContainsString('deliberately_missing_translation_test', $this->state($command, 'errors')[0]);
    }

    public function test_finite_registries_cover_actual_fields_and_navigation_keys(): void
    {
        $references = ReviewedTranslations::dynamicReferences();
        $fields = $references['Modules/CMS/app/Filament/Components/Forms/WebsiteSettingsForm.php']["'cms::labels.website.' . \$key"];
        self::assertContains('cms::labels.website.contact_email', $fields);
        self::assertContains('cms::labels.website.mobile_navigation', $fields);
        $navigation = $references['Modules/Filament/app/Plugins/Concerns/HasModuleNavigationGroups.php']['$translation'];
        self::assertContains('cms::navigations.groups.general_settings', $navigation);
        self::assertContains('comms::navigations.groups.communications', $navigation);
        self::assertGreaterThan(20, count($navigation));
    }

    public function test_reviewed_exclusions_are_exact_and_do_not_hide_new_expressions(): void
    {
        $command = $this->command();
        $path = module_path('Developer', 'app/Support/IssueDisplay.php');
        self::assertTrue($this->invoke($command, 'shouldIgnoreUnexpandableDynamicReference', $this->reference($path, '$translation')));
        self::assertFalse($this->invoke($command, 'shouldIgnoreUnexpandableDynamicReference', $this->reference($path, '$unreviewed')));
        self::assertFalse($this->invoke($command, 'shouldIgnoreUnexpandableDynamicReference', $this->reference($path . '.other.php', '$translation')));
        self::assertFalse($this->invoke($command, 'shouldIgnoreUnexpandableDynamicReference', $this->reference($path, '$error->getMessage()')));
        self::assertCount(1, $this->state($command, 'usedExclusions'));
        self::assertNotEmpty(ReviewedTranslations::exclusions()['Modules/Developer/app/Support/IssueDisplay.php']['$translation']);
    }

    public function test_manual_values_override_old_catalogue_defaults_without_touching_other_locales(): void
    {
        $command = $this->command();
        $path = module_path('CMS', 'lang/en/actions.php');
        $values = require $path;
        $values['website']['save_draft'] = 'Save reviewed changes';
        $this->state($command, 'translationCache', [$path => $values]);
        $this->invoke($command, 'adoptExistingValues');

        self::assertSame('Save reviewed changes', $this->invoke($command, 'generatedTranslationValueForKey', 'cms::actions.website.save_draft', ['website', 'save_draft']));
        self::assertSame([], $this->state($command, 'plannedWrites'));
        self::assertNotSame('Save reviewed changes', (require $path)['website']['save_draft']);
    }

    public function test_concurrent_edits_prevent_all_planned_writes(): void
    {
        $directory = sys_get_temp_dir() . '/insure360-translations-' . bin2hex(random_bytes(8));
        File::ensureDirectoryExists($directory);
        $first = $directory . '/a.php';
        $second = $directory . '/b.php';
        File::put($first, "<?php return 'original';\n");
        File::put($second, "<?php return 'original';\n");
        $command = $this->command();

        try {
            $this->invoke($command, 'writeFile', $first, "<?php return 'planned';\n");
            $this->invoke($command, 'writeFile', $second, "<?php return 'planned';\n");
            self::assertSame("<?php return 'original';\n", File::get($first));
            File::put($second, "<?php return 'external edit';\n");
            $this->invoke($command, 'commitPlannedWrites');

            self::assertSame("<?php return 'original';\n", File::get($first));
            self::assertSame("<?php return 'external edit';\n", File::get($second));
            self::assertSame([], $this->state($command, 'changedFiles'));
            self::assertStringContainsString('Concurrent file change', $this->state($command, 'errors')[0]);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_invalid_php_is_never_staged_and_successful_writes_are_idempotent(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'insure360-translation-') . '.php';
        $command = $this->command();

        try {
            $this->invoke($command, 'writeFile', $path, '<?php return [;');
            self::assertFileDoesNotExist($path);
            self::assertSame([], $this->state($command, 'plannedWrites'));
            self::assertCount(1, $this->state($command, 'errors'));
            $command = $this->command();
            $this->invoke($command, 'writeFile', $path, "<?php return ['save' => 'Save reviewed changes'];\n");
            self::assertFileDoesNotExist($path);
            $this->invoke($command, 'commitPlannedWrites');
            self::assertSame(['save' => 'Save reviewed changes'], require $path);
            $repeat = $this->command();
            $this->invoke($repeat, 'writeFile', $path, File::get($path));
            self::assertSame([], $this->state($repeat, 'plannedWrites'));
        } finally {
            File::delete([$path, substr($path, 0, -4)]);
        }
    }

    public function test_technical_examples_stay_literal_and_new_labels_preserve_acronyms(): void
    {
        $command = $this->command();

        foreach (['sm', 'md', 'lg', '04 Oct 2026 02:30 PM', '04/10/2026 14:30', '2026-10-04 14:30'] as $value) {
            self::assertFalse($this->invoke($command, 'shouldTranslateLiteral', $value), $value);
        }
        self::assertTrue($this->invoke($command, 'shouldTranslateLiteral', 'Review payment details'));
        self::assertSame('View AI Credit Plans', $this->invoke($command, 'readableMissingValue', ['view_ai_credit_plans']));
        self::assertSame('SMS Template ID', $this->invoke($command, 'readableMissingValue', ['sms_template_id']));
    }

    public function test_infrastructure_action_translations_are_available_after_normal_application_boot(): void
    {
        self::assertSame('Adjust Date', __('filament-infrastructure::actions.adjust_date'));
        self::assertSame('Save appearance settings', __('filament-infrastructure::actions.save_theme_appearance_label'));
    }

    public function test_runtime_validation_uses_pending_translations_without_leaking_them(): void
    {
        $command = $this->command();
        $command->setInput(new ArrayInput(['--runtime' => true], $command->getDefinition()));
        $path = module_path('CMS', 'lang/en/labels.php');
        $values = require $path;
        $values['website']['pending_runtime_test'] = 'Reviewed pending label';
        $this->state($command, 'translationCache', [$path => $values]);
        $this->state($command, 'plannedTranslations', [$path => $values]);
        $this->invoke($command, 'validateSingleReference', [
            'key' => 'cms::labels.website.pending_runtime_test',
            'function' => '__',
            'path' => __FILE__,
            'line' => 1,
            'dynamic' => false,
        ], 'en');

        self::assertSame([], $this->state($command, 'errors'));
        self::assertSame('cms::labels.website.pending_runtime_test', __('cms::labels.website.pending_runtime_test'));
        self::assertArrayNotHasKey('pending_runtime_test', (require $path)['website']);
    }

    public function test_runtime_validation_rejects_an_existing_file_key_missing_from_the_loaded_namespace(): void
    {
        $original = app('translator');
        $broken = clone $original;
        $broken->setLoaded(['filament-infrastructure' => ['actions' => ['en' => []]]]);
        app()->instance('translator', $broken);
        $command = $this->command();
        $command->setInput(new ArrayInput(['--runtime' => true], $command->getDefinition()));

        try {
            $this->invoke($command, 'validateSingleReference', [
                'key' => 'filament-infrastructure::actions.adjust_date',
                'function' => '__',
                'path' => __FILE__,
                'line' => 1,
                'dynamic' => false,
            ], 'en');
            self::assertCount(1, $this->state($command, 'errors'));
            self::assertStringContainsString('returned its raw key', $this->state($command, 'errors')[0]);
        } finally {
            app()->instance('translator', $original);
        }
    }

    public function test_duplicate_keys_are_rejected_before_generation_can_normalize_them(): void
    {
        $directory = sys_get_temp_dir() . '/insure360-duplicate-' . bin2hex(random_bytes(8));
        $path = $directory . '/lang/en/labels.php';
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "<?php return ['save' => 'First', 'save' => 'Second'];");
        $this->mock(SourceDiscovery::class)->shouldReceive('modules')->andReturn([$directory]);
        $command = $this->command();

        try {
            $this->invoke($command, 'preflightLanguageFiles');
            self::assertStringContainsString('Duplicate translation key [save]', implode(' ', $this->state($command, 'errors')));
            self::assertSame([], $this->state($command, 'plannedWrites'));
            self::assertSame("<?php return ['save' => 'First', 'save' => 'Second'];", File::get($path));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_dynamic_visible_text_separates_punctuation_from_named_placeholders(): void
    {
        $source = '<?php return "Changed fields:" . $fields;';
        $node = (new ParserFactory)->createForNewestSupportedVersion()->parse($source)[0]->expr;
        $calls = $this->invoke($this->command(), 'runtimeExpressionLiterals', $node, 'text', 'blade', $source);

        self::assertSame('Changed fields: :fields', $calls[0]['value']);
        self::assertSame("['fields' => $" . 'fields]', $calls[0]['replacements']);
    }

    public function test_nine_categories_short_nested_keys_and_backed_enum_codes_are_supported(): void
    {
        self::assertSame(['actions', 'blade', 'dashboard', 'enum_labels', 'labels', 'messages', 'navigations', 'notifications', 'tabs'], ReviewedTranslations::CATEGORIES);
        $namer = new TranslationKeyNamer;
        self::assertSame([], $namer->issues('payment.approve'));
        self::assertSame([], $namer->issues('aspect_ratio_enum.16/9', ['16/9']));
        self::assertNotEmpty($namer->issues('click_here_to_approve_this_payment_and_continue'));
        self::assertNotEmpty($namer->issues('payment.payment_approve'));
        self::assertNotEmpty($namer->issues('message_3'));
    }

    public function test_relocations_preserve_reviewed_values_in_every_locale_and_are_idempotent(): void
    {
        $command = $this->command();
        $files = [
            'Modules/CMS/lang/en/labels.php' => ['form_value_label' => 'Reviewed manual value'],
            'Modules/CMS/lang/fr/labels.php' => ['form_value_label' => 'Valeur validée'],
        ];
        $migrated = $this->invoke($command, 'migrateReviewFiles', $files);
        self::assertSame('Reviewed manual value', $migrated['Modules/CMS/lang/en/labels.php']['website']['value']);
        self::assertSame('Valeur validée', $migrated['Modules/CMS/lang/fr/labels.php']['website']['value']);
        self::assertArrayNotHasKey('form_value_label', $migrated['Modules/CMS/lang/fr/labels.php']);
        self::assertSame($migrated, $this->invoke($command, 'migrateReviewFiles', $migrated));
    }

    public function test_relocations_refuse_to_discard_a_conflicting_manual_translation(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Conflicting translations');
        $this->invoke($this->command(), 'migrateReviewFiles', ['Modules/CMS/lang/fr/labels.php' => ['form_value_label' => 'Valeur approuvée', 'website' => ['value' => 'Autre traduction']]]);
    }

    public function test_canonical_target_values_are_preserved_on_repeated_catalogue_migration(): void
    {
        foreach (ReviewedTranslations::keyMigrations() as $old => $new) {
            self::assertNotSame($old, $new, 'No-op migrations must not retire their own destination.');
        }
        $files = ['Modules/InCore/lang/en/messages.php' => ['tds' => ['bulk_update_help' => 'Manually reviewed TDS instructions.']]];
        $command = $this->command();
        self::assertSame($files, $this->invoke($command, 'migrateReviewFiles', $files));
        self::assertSame([], $this->state($command, 'pendingKeyMoves'));
    }

    public function test_declared_vue_dictionaries_are_validated_as_arrays_without_allowing_scalar_ui_arrays(): void
    {
        $command = $this->command();
        $reference = [
            'key' => 'cms::labels.website',
            'function' => 'trans',
            'path' => module_path('CMS', 'app/Services/PublicWebsitePayload.php'),
            'line' => 83,
            'dynamic' => false,
        ];
        $this->invoke($command, 'validateSingleReference', $reference, 'en');
        self::assertSame([], $this->state($command, 'errors'));
        $reference['path'] = __FILE__;
        $this->invoke($command, 'validateSingleReference', $reference, 'en');
        self::assertCount(1, $this->state($command, 'errors'));
    }

    public function test_reviewed_keys_resolve_to_the_final_category_and_are_idempotent(): void
    {
        $key = ReviewedTranslations::canonicalKey('cms::ui.save_draft');
        self::assertSame('cms::actions.website.save_draft', $key);
        self::assertSame($key, ReviewedTranslations::canonicalKey($key));
        self::assertSame('developer::enum_labels.issue_kind.ai', ReviewedTranslations::canonicalKey('developer::issue_display.kinds.ai'));
    }

    public function test_category_audit_reports_action_labels_with_source_locations(): void
    {
        $source = "<?php use Filament\\Actions\\Action; return Action::make('approve')->label(__('payment::labels.payment.approve'));";
        $findings = $this->invoke($this->command(), 'referenceCategoryFindings', $source, 'Approval.php');
        self::assertCount(1, $findings);
        self::assertSame('payment::actions.payment.approve', $findings[0]['suggested']);
        self::assertSame('Approval.php', $findings[0]['path']);
    }

    public function test_shared_tds_instructions_remain_valid_in_modal_and_helper_contexts(): void
    {
        $source = "<?php use Filament\\Actions\\Action; return Action::make('tds')->modalDescription(__('incore::messages.tds.bulk_update_help'));";
        self::assertSame([], $this->invoke($this->command(), 'referenceCategoryFindings', $source, 'Tds.php'));
    }

    public function test_vendor_translations_cannot_be_staged_by_default_generation(): void
    {
        $command = $this->command();
        $this->invoke($command, 'saveTranslations', sys_get_temp_dir() . '/lang/vendor/package/en/messages.php', ['saved' => 'Saved']);
        self::assertSame([], $this->state($command, 'plannedWrites'));
        self::assertStringContainsString('read-only', implode(' ', $this->state($command, 'warnings')));
    }

    public function test_exports_and_internal_exception_details_are_not_rewritten_as_ui_translations(): void
    {
        $command = $this->command();
        $export = "<?php use Filament\\Forms\\Components\\TextInput; return TextInput::make('amount')->label('Stable export amount');";
        foreach (['Exports', 'Exporters'] as $directory) {
            self::assertSame($export, $this->invoke($command, 'fixRuntimeLiterals', $export, base_path('Modules/Acct/app/' . $directory . '/LedgerExport.php')));
        }
        $internal = "<?php throw new \\RuntimeException('Provider transport signature mismatch');";
        self::assertSame([], $this->invoke($command, 'runtimeLiteralCalls', $internal));
        self::assertSame([], $this->state($command, 'plannedWrites'));
        self::assertContains('Stable export amount', array_column($this->invoke($command, 'runtimeLiteralCalls', $export), 'value'));
        self::assertTrue($this->invoke($command, 'requiresLiteralTranslations', base_path('Modules/Acct/app/Filament/Actions/ExportLedger.php')));
        self::assertTrue($this->invoke($command, 'requiresLiteralTranslations', base_path('Modules/Acct/app/Exceptions/UserVisibleValidation.php')));
    }

    private function command(): CheckAndManageLabels
    {
        $command = app(CheckAndManageLabels::class);
        $input = new ArrayInput([], $command->getDefinition());
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, new BufferedOutput));

        return $command;
    }

    private function reference(string $path, string $expression): array
    {
        return [
            'key' => '@dynamic:' . $expression,
            'function' => '__',
            'path' => $path,
            'line' => 1,
            'dynamic' => true,
        ];
    }

    private function invoke(CheckAndManageLabels $command, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($command, $method))->invoke($command, ...$arguments);
    }

    private function state(CheckAndManageLabels $command, string $property, mixed ...$value): mixed
    {
        $reflection = new ReflectionProperty($command, $property);

        if ($value !== []) {
            $reflection->setValue($command, $value[0]);
        }

        return $reflection->getValue($command);
    }
}

enum TranslationIterationFixture
{
    case First;
    case Second;

    public function caption(): string
    {
        return $this === self::First ? 'First Label' : 'Second Label';
    }
}

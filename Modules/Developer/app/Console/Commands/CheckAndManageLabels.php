<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Commands;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\Widget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use JsonException;
use Modules\Developer\Developer\BladeTranslationScanner;
use Modules\Developer\Developer\PhpLanguageFiles;
use Modules\Developer\Developer\ReviewedTranslations;
use Modules\Developer\Developer\SourceDiscovery;
use Modules\Developer\Developer\TranslationKeyNamer;
use Modules\Developer\Developer\TranslationSemanticAnalyzer;
use Modules\Developer\Developer\TranslationSourceContext;
use Modules\Developer\Developer\TranslationSourceRepairer;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;
use ReflectionException;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Process\Process;
use Throwable;
use UnitEnum;

class CheckAndManageLabels extends Command
{
    private const DEFAULT_LOCALE = 'en';

    /** Legacy files remain readable for historical review-document migration. */
    private const MANAGED_TRANSLATION_FILES = [
        ...ReviewedTranslations::CATEGORIES,
        'payments',
        'reports',
        'monitor',
        'relation_managers',
        'ui',
        'issue_mail',
        'issue_workflow',
        'issue_display',
        'statuses',
        'tds',
        'modals',
        'model_actions',
        'notification',
    ];

    private const TECHNICAL_LITERALS = [
        'API',
        'sm',
        'md',
        'lg',
        'xl',
        '2xl',
        'CGST',
        'CSV',
        'GST',
        'ID',
        'JSON',
        'PAN',
        'PDF',
        'SGST',
        'URL',
        'XLSX',
        'XML',
        'm',
        'km',
        'cm',
        'mm',
        'kg',
        'g',
        'ms',
        'KB',
        'MB',
        'GB',
        'px',
        'em',
        'rem',
        'STARTTLS',
        'SMTP',
        'TLS',
        'SSL',
        'IMAP',
        'POP3',
    ];

    private const VISIBLE_METHOD_FAMILIES = [
        'label' => 'labels',
        'placeholder' => 'labels',
        'helperText' => 'messages',
        'hint' => 'messages',
        'tooltip' => 'messages',
        'description' => 'messages',
        'heading' => 'labels',
        'title' => 'labels',
        'buttonLabel' => 'labels',
        'emptyStateHeading' => 'labels',
        'emptyStateDescription' => 'messages',
        'formatStateUsing' => 'labels',
        'successNotificationTitle' => 'notifications',
        'failureNotificationTitle' => 'notifications',
        'modalHeading' => 'actions',
        'modalDescription' => 'actions',
        'modalSubmitActionLabel' => 'actions',
        'modalCancelActionLabel' => 'actions',
    ];

    private const DUMMY_VALUES = [
        'amount' => '100.00',
        'batch' => '1001',
        'batch_id' => '1001',
        'company' => 'Example Company',
        'count' => 2,
        'customer' => 'Example Customer',
        'date' => '2026-09-30',
        'email' => 'user@example.test',
        'filename' => 'example.pdf',
        'id' => '1001',
        'name' => 'Example Name',
        'number' => 'POL-1001',
        'percentage' => '50',
        'policy' => 'POL-1001',
        'policy_number' => 'POL-1001',
        'record' => 'Example Record',
        'status' => 'Active',
        'title' => 'Example Title',
        'user' => 'Example User',
        'value' => 'Example Value',
    ];

    protected $signature = 'labels:check-and-manage
        {--generate : Generate missing keys and readable values while preserving existing text}
        {--fix : Repair scalar references, non-display translations and reviewed key migrations}
        {--fix-literals : Generate and use translations for supported user-facing UI text}
        {--test : Validate every static translation reference and language file}
        {--dry-run : Show changes without writing files}
        {--vendor : Skip published vendor translation folders}
        {--prune : Reject automatic pruning; review explicit catalogue retirements instead}
        {--runtime : Validate translations using Laravel translator when registered}
        {--edit-all : Edit all English values, literal choices and dynamic references in one JSON review}
        {--review-file= : JSON review path; defaults to storage/app/translation-review.json}
        {--audit : Report naming, categorization, duplicate-value and potentially unused-key findings}
        {--report= : Write the validation summary and migration map as JSON}
        {--show-values : Display every English key and full value without truncation}';

    protected $description = 'Generate, repair, bulk edit and validate application translations';

    private string $ignoreComment = 'translation-check-ignore';

    private string $skipComment = '// Ignore Translate';

    private string $noFixComment = '// No Fix';

    /** @var array<int, string> */
    private array $ignoredPathFragments = [
        '/resources/docs/',
        '/database/seeders/',
        '/Database/Seeders/',
        '/Database/Factories/',
        '/lang/',
    ];

    /** @var array<int, array{old:string,new:string,reason:string}> */
    private array $pendingKeyMoves = [];

    /** @var array<int, string> */
    private array $changedFiles = [];

    private array $semanticFindings = [];

    private array $semanticCorrections = [];

    /** @var array<string,string> Source/translation changes awaiting application in dry-run mode. */
    private array $plannedWrites = [];

    /** @var array<string,string|null> Original file contents for safe rollback. */
    private array $originalContents = [];

    /** @var array<string, int> */
    private array $originalModes = [];

    /** @var array<string,array<string,mixed>> Pending translations in dry-run mode. */
    private array $plannedTranslations = [];

    /** @var array<string,array<string,mixed>> Translation arrays cached per path. */
    private array $translationCache = [];

    /** @var array<int, string> */
    private array $errors = [];

    /** @var array<int, string> */
    private array $warnings = [];

    /** @var array<string, array<int,string>> */
    private array $classHierarchySourceContentsCache = [];

    /** @var array<int,SplFileInfo>|null */
    private ?array $sourceFilesCache = null;

    private array $literalReviewChoices = [];

    private ?string $remainingSourceText = null;

    private bool $reviewPending = false;

    /** @var array<string, string> */
    private array $usedExclusions = [];

    private ?array $dynamicReviewReferences = null;

    /** @var array<string, array<string, array<string, list<string>>>>|null */
    private ?array $reviewedLiteralIndex = null;

    /** @var array<string,array<string|int,mixed>>|null */
    private ?array $reviewedCatalogueCache = null;

    public function handle(): int
    {
        $this->resetRunState();

        if ((bool) $this->option('edit-all')) {
            foreach (['fix', 'generate', 'fix-literals'] as $phase) {
                $this->input->setOption($phase, true);
            }
        }
        [$runGenerate, $runFix, $runTest] = $this->selectedPhases();
        $this->components->info('Translation management started.');

        if ((bool) $this->option('prune')) {
            $this->errors[] = 'Reviewed catalogue keys cannot be pruned automatically. Review and update the catalogue explicitly.';
            $this->printSummary();

            return self::FAILURE;
        }

        if ($runGenerate || $runFix || (bool) $this->option('fix-literals')) {
            $this->preflightLanguageFiles();

            if ($this->errors !== []) {
                $this->printSummary();

                return self::FAILURE;
            }
        }

        try {
            if ($runGenerate || $runFix) {
                $this->adoptExistingValues();
            }

            if ($runFix || (bool) $this->option('fix-literals')) {
                $this->applyCatalogueCorrections();
            }

            if ((bool) $this->option('edit-all')) {
                $this->runLiteralPhase();

                if (! $this->editAllTranslations()) {
                    $this->printSummary();

                    return $this->errors === [] ? self::SUCCESS : self::FAILURE;
                }
            }

            if ((bool) $this->option('fix')) {
                $this->runFixPhase();
            }

            if ((bool) $this->option('fix-literals')) {
                $this->runLiteralPhase();
            }

            if ($runGenerate) {
                $this->runGeneratePhase();
            }

            // Reconcile scalar usage against the staged, reviewed catalogue.
            if ($runFix) {
                $this->runFinalScalarReconciliation();
            }

            if ($runGenerate || $runFix) {
                $this->stageReviewedValues('files', $this->reviewedCatalogue());
            }

            if ($runTest) {
                $this->runTestPhase();
            } elseif ($runGenerate || $runFix) {
                $this->validateTranslationReferences();
                $this->validateReviewedCatalogue();
            }
        } catch (Throwable $exception) {
            $this->errors[] = $exception::class . ': ' . $exception->getMessage();
        }

        if ($this->errors === [] && ! (bool) $this->option('dry-run')) {
            $this->commitPlannedWrites();
        }

        $this->printSummary();

        return $this->errors === [] ? self::SUCCESS : self::FAILURE;
    }

    /** Apply only reviewed migrations and context-confirmed repairs; never globally prune language files. */
    private function applyCatalogueCorrections(): void
    {
        $keyMigrations = array_map(ReviewedTranslations::canonicalKey(...), ReviewedTranslations::keyMigrations());
        $prefixMigrations = ReviewedTranslations::prefixMigrations();
        uksort($prefixMigrations, static fn (string $left, string $right): int => strlen($right) <=> strlen($left));
        $repairer = new TranslationSourceRepairer(fn (string $key): mixed => $this->translationValueFromFile($key, self::DEFAULT_LOCALE));

        foreach ($this->sourceFiles() as $file) {
            $path = $file->getRealPath();
            $source = $this->readFile($path);

            if (Str::contains($source, $this->ignoreComment) || str_ends_with($path, '/ReviewedTranslations.php')) {
                continue;
            }
            $updated = $repairer->repair($source, Str::endsWith($path, '.blade.php'));
            $updated = $this->repairSemanticReferences($updated, $path);

            foreach ($keyMigrations as $old => $new) {
                $updated = str_replace([var_export($old, true), '"' . $old . '"'], [var_export($new, true), '"' . $new . '"'], $updated);
            }

            foreach ($prefixMigrations as $old => $new) {
                $updated = str_replace($old, $new, $updated);
            }

            if ($updated !== $source) {
                $this->writeFile($path, $updated);
            }
        }

        $allFiles = [];

        foreach ($this->languageFiles() as $file) {
            $relative = str_replace('\\', '/', Str::after($file->getRealPath(), base_path() . DIRECTORY_SEPARATOR));
            $allFiles[$relative] = $this->loadTranslations($file->getRealPath());
        }
        $this->reviewedCatalogueCache = $this->migrateReviewFiles($this->reviewedCatalogue());
        $migrated = $this->migrateReviewFiles($allFiles);

        foreach ($migrated as $relative => $values) {
            if (($allFiles[$relative] ?? []) !== $values) {
                $this->saveTranslations(base_path($relative), $values);
            }
        }
        $this->reviewedLiteralIndex = null;
    }

    /** Migrate saved review documents as well as every locale, so stale JSON cannot restore retired artifacts. */
    private function migrateReviewFiles(array $files): array
    {
        $keyMigrations = array_map(ReviewedTranslations::canonicalKey(...), ReviewedTranslations::keyMigrations());

        foreach ($files as $relative => $values) {
            if (! is_array($values) || ! preg_match('#^(?:Modules/[A-Za-z0-9]+/)?lang/([^/]+)/[a-z_]+\.php$#', $relative, $match)) {
                continue;
            }
            $locale = $match[1];

            foreach ($keyMigrations as $old => $new) {
                if ($old === $new) {
                    continue;
                }

                [, $oldKey] = $this->splitQualifiedKey($old);

                if (explode('.', $oldKey, 2)[0] !== pathinfo($relative, PATHINFO_FILENAME)) {
                    continue;
                }
                $oldPath = $this->languagePathForKey($old, $locale);

                if ($oldPath === null || base_path($relative) !== $oldPath) {
                    continue;
                }
                $oldSegments = $this->keySegmentsWithinFile($old);
                $value = $this->arrayGet($files[$relative], $oldSegments);

                if ($value === null) {
                    continue;
                }
                $newPath = $this->languagePathForKey($new, $locale);
                $target = str_replace('\\', '/', Str::after($newPath, base_path() . DIRECTORY_SEPARATOR));
                $files[$target] ??= [];
                $newSegments = $this->keySegmentsWithinFile($new);

                $existing = $this->arrayGet($files[$target], $newSegments);

                if ($existing !== null && $existing !== $value) {
                    throw new RuntimeException("Conflicting translations for [{$old}] and [{$new}] in locale [{$locale}]; review both values before migration.");
                }

                if ($existing === null && $this->hasScalarParent($files[$target], $newSegments)) {
                    throw new RuntimeException("Scalar translation parent would be overwritten by [{$new}] in locale [{$locale}].");
                }

                if ($existing === null) {
                    $this->arraySet($files[$target], $newSegments, $value);
                }
                $this->arrayForget($files[$relative], $oldSegments);
                $move = [
                    'old' => $old,
                    'new' => $new,
                    'reason' => 'Reviewed contextual key migration',
                ];

                if (! in_array($move, $this->pendingKeyMoves, true)) {
                    $this->pendingKeyMoves[] = $move;
                }
            }

            foreach (ReviewedTranslations::retiredKeys() as $key) {
                if (base_path($relative) === $this->languagePathForKey($key, $locale) && ! $this->hasRemainingSourceReference($key)) {
                    $this->arrayForget($files[$relative], $this->keySegmentsWithinFile($key));
                }
            }
        }

        return $files;
    }

    private function hasRemainingSourceReference(string $key): bool
    {
        if ($this->remainingSourceText === null) {
            $roots = [app_path(), resource_path('views')];

            foreach (app(SourceDiscovery::class)->modules() as $module) {
                $roots[] = $module . '/app';
                $roots[] = $module . '/resources/views';
            }
            $contents = [];

            foreach (app(SourceDiscovery::class)->files($roots) as $file) {
                $path = $file->getRealPath();

                if ($path !== __FILE__ && ! str_ends_with($path, '/ReviewedTranslations.php')) {
                    $contents[] = $this->readFile($path);
                }
            }
            $this->remainingSourceText = implode("\n", $contents);
        }

        return str_contains($this->remainingSourceText, $key);
    }

    private function arrayForget(array &$array, array $segments): void
    {
        $leaf = array_pop($segments);
        $target = &$array;

        foreach ($segments as $segment) {
            if (! isset($target[$segment]) || ! is_array($target[$segment])) {
                return;
            }
            $target = &$target[$segment];
        }
        unset($target[$leaf]);
    }

    private function adoptExistingValues(): void
    {
        $catalogue = $this->reviewedCatalogue();

        foreach ($this->languageFiles() as $file) {
            $path = $file->getRealPath();
            $relative = str_replace('\\', '/', Str::after($path, base_path() . DIRECTORY_SEPARATOR));

            if (preg_match('#^(?:Modules/[A-Za-z0-9]+/)?lang/en/[a-z_]+\.php$#', $relative)) {
                $catalogue[$relative] = array_replace_recursive($catalogue[$relative] ?? [], $this->loadTranslations($path));
            }
        }
        $this->reviewedCatalogueCache = $catalogue;
        $this->reviewedLiteralIndex = null;
    }

    private function automaticLiteralKey(?string $module, string $family, string $value, string $source, array $hints = []): string
    {
        $candidates = (new TranslationKeyNamer)->candidates($value, $source, $hints);

        foreach ($candidates as $stem) {
            $key = $this->qualifiedKey($module, $family . '.' . $stem);
            $existing = $this->generatedTranslationValueForKey($key, $this->keySegmentsWithinFile($key), false);

            if ($existing === null || $existing === $value) {
                $this->registerAutomaticValue($key, $value);

                return $key;
            }
        }
        $words = explode('_', $candidates[0]);
        $suffix = 1;

        do {
            $key = $this->qualifiedKey($module, $family . '.' . implode('_', array_slice($words, 0, 3)) . '_' . ++$suffix);
            $existing = $this->generatedTranslationValueForKey($key, $this->keySegmentsWithinFile($key), false);
        } while ($existing !== null && $existing !== $value);

        $this->registerAutomaticValue($key, $value);

        return $key;
    }

    private function registerAutomaticValue(string $key, string $value): void
    {
        $path = $this->languagePathForKey($key, self::DEFAULT_LOCALE);

        if ($path === null) {
            throw new RuntimeException('Cannot resolve translation namespace: ' . $key);
        }
        $relative = str_replace('\\', '/', Str::after($path, base_path() . DIRECTORY_SEPARATOR));
        $catalogue = $this->reviewedCatalogue();
        $catalogue[$relative] ??= [];
        $this->arraySet($catalogue[$relative], $this->keySegmentsWithinFile($key), $value);
        $this->reviewedCatalogueCache = $catalogue;

        if ($this->reviewedLiteralIndex !== null) {
            [$owner, $remainder] = $this->splitQualifiedKey($key);
            $family = explode('.', $remainder, 2)[0];
            $this->reviewedLiteralIndex[$owner ?? ''][$family][$value] ??= [];
            $keys = &$this->reviewedLiteralIndex[$owner ?? ''][$family][$value];

            if (! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }
    }

    private function readableMissingValue(array $segments): string
    {
        $structural = ['title', 'label', 'description', 'heading', 'placeholder', 'helper_text', 'content'];
        $name = array_pop($segments);

        while (in_array($name, $structural, true) && $segments !== []) {
            $name = array_pop($segments);
        }

        return preg_replace_callback('/\b(?:Ai|Api|Csv|Dlt|Gst|Http|Https|Id|Json|Pdf|Sms|Smtp|Sql|Ui|Url|Uuid|Xml)\b/', static fn (array $match): string => strtoupper($match[0]), Str::headline((string) $name));
    }

    private function runtimeExpressionLiterals(Node $expression, string $method, string $family, string $source): array
    {
        $parts = [];

        if ($expression instanceof ArrowFunction) {
            return $this->runtimeExpressionLiterals($expression->expr, $method, $family, $source);
        }

        if ($expression instanceof Node\Expr\Closure) {
            foreach ((new NodeFinder)->findInstanceOf($expression->stmts, Return_::class) as $return) {
                if ($return->expr !== null) {
                    $parts = [...$parts, ...$this->runtimeExpressionLiterals($return->expr, $method, $family, $source)];
                }
            }

            return $parts;
        }

        if ($expression instanceof Ternary) {
            foreach ([$expression->if, $expression->else] as $branch) {
                if ($branch !== null) {
                    $parts = [...$parts, ...$this->runtimeExpressionLiterals($branch, $method, $family, $source)];
                }
            }

            return $parts;
        }

        if ($expression instanceof Match_) {
            foreach ($expression->arms as $arm) {
                $parts = [...$parts, ...$this->runtimeExpressionLiterals($arm->body, $method, $family, $source)];
            }

            return $parts;
        }

        if ($expression instanceof Coalesce) {
            return $this->runtimeExpressionLiterals($expression->right, $method, $family, $source);
        }

        if ($expression instanceof Array_) {
            foreach ($expression->items as $item) {
                $parts = [...$parts, ...$this->runtimeExpressionLiterals($item->value, $method, $family, $source)];
                if ($method === 'getGlobalSearchResultDetails' && $item->key !== null) {
                    $parts = [...$parts, ...$this->runtimeExpressionLiterals($item->key, $method, $family, $source)];
                }
            }

            return $parts;
        }

        $value = null;
        $parameters = [];
        $printer = new Standard;

        if ($expression instanceof String_) {
            $value = $expression->value;
        } elseif ($expression instanceof Concat || $expression instanceof InterpolatedString) {
            $value = '';
            $append = function (Node $node) use (&$append, &$value, &$parameters, $printer): void {
                if ($node instanceof Concat) {
                    $append($node->left);
                    $append($node->right);
                } elseif ($node instanceof InterpolatedString) {
                    foreach ($node->parts as $part) {
                        $append($part);
                    }
                } elseif ($node instanceof String_ || $node instanceof InterpolatedStringPart) {
                    $literal = $node->value;

                    if (preg_match('/^([A-Za-z0-9_]+)/', $literal, $suffix) && preg_match('/:([A-Za-z_][A-Za-z0-9_]*)$/', $value, $previous) && isset($parameters[$previous[1]])) {
                        $parameters[$previous[1]] = '(' . $parameters[$previous[1]] . ') . ' . var_export($suffix[1], true);
                        $literal = substr($literal, strlen($suffix[1]));
                    }
                    $value .= $literal;
                } elseif ($node instanceof Node\Expr) {
                    $stem = $this->literalParameterName($node);
                    $key = $stem;
                    $suffix = 1;

                    while (array_key_exists($key, $parameters)) {
                        $key = $stem . '_' . ++$suffix;
                    }
                    $value .= (str_ends_with($value, ':') ? ' ' : '') . ':' . $key;
                    $parameters[$key] = $printer->prettyPrintExpr($node);
                }
            };
            $append($expression);
        }

        if ($value === null || ! $this->shouldTranslateLiteral($value) || ! preg_match('/\p{L}/u', strip_tags(preg_replace('/:[A-Za-z_][A-Za-z0-9_]*/', '', $value)))) {
            return [];
        }
        $call = [
            'method' => $method,
            'family' => $family,
            'value' => $value,
            'offset' => $expression->getStartFilePos(),
            'length' => $expression->getEndFilePos() - $expression->getStartFilePos() + 1,
            'line' => $expression->getStartLine(),
        ];

        if ($parameters !== []) {
            $entries = [];

            foreach ($parameters as $key => $parameter) {
                $entries[] = var_export($key, true) . ' => ' . $parameter;
            }
            $call['replacements'] = '[' . implode(', ', $entries) . ']';
        }
        $line = explode("\n", $source)[$call['line'] - 1] ?? '';
        $priorLine = trim(explode("\n", $source)[$call['line'] - 2] ?? '');

        return Str::contains($line, [$this->skipComment, $this->noFixComment]) || in_array($priorLine, [$this->skipComment, $this->noFixComment], true) ? [] : [$call];
    }

    private function literalParameterName(Node $node): string
    {
        if ($node instanceof ArrayDimFetch && $node->dim instanceof String_) {
            $name = $node->dim->value;
        } elseif ($node instanceof PropertyFetch && $node->name instanceof Identifier) {
            $name = $node->name->toString();
        } elseif ($node instanceof Variable && is_string($node->name)) {
            $name = $node->name;
        } elseif ($node instanceof FuncCall && $node->name instanceof Name && isset($node->args[0])) {
            return $this->literalParameterName($node->args[0]->value) . ($node->name->toString() === 'count' ? '_count' : '');
        } else {
            $name = 'value';
        }
        $name = Str::slug(Str::snake($name), '_');

        return preg_match('/^[a-z][a-z0-9_]*$/', $name) ? $name : 'value';
    }

    private function literalReviewId(string $path, array $call): string
    {
        return hash('sha256', $path . '|' . $call['line'] . '|' . $call['method'] . '|' . $call['value']);
    }

    private function literalFamily(array $call): string
    {
        $method = $call['method'];

        return match ($method) {
            'successNotificationTitle', 'failureNotificationTitle' => 'notifications',
            'modalHeading', 'modalDescription', 'modalSubmitActionLabel', 'modalCancelActionLabel' => 'actions',
            'description', 'helperText', 'hint', 'tooltip', 'emptyStateDescription', 'body' => 'messages',
            default => 'labels',
        };
    }

    private function editAllTranslations(): bool
    {
        $priorWarnings = $this->warnings;
        $files = $this->reviewedCatalogue();

        foreach ($this->languageFiles() as $file) {
            $path = $file->getRealPath();
            $relative = str_replace('\\', '/', Str::after($path, base_path() . DIRECTORY_SEPARATOR));

            if (preg_match('#^(?:Modules/[A-Za-z0-9]+/)?lang/en/[a-z_]+\.php$#', $relative)) {
                $files[$relative] = array_replace_recursive($files[$relative] ?? [], $this->loadTranslations($path));
            }
        }

        $dynamic = [];

        foreach ($this->collectTranslationReferences() as $reference) {
            if ($reference['dynamic']) {
                $relative = str_replace('\\', '/', Str::after($reference['path'], base_path() . DIRECTORY_SEPARATOR));
                $expression = Str::after($reference['key'], '@dynamic:');
                $inferred = array_column($this->expandDynamicTranslationReference($reference), 'key');
                $dynamic[$relative][$expression] = $inferred;

                foreach ($inferred as $key) {
                    $target = $this->languagePathForKey($key, self::DEFAULT_LOCALE);

                    if ($target !== null && $this->isManagedTranslationKey($key)) {
                        $targetRelative = str_replace('\\', '/', Str::after($target, base_path() . DIRECTORY_SEPARATOR));
                        $files[$targetRelative] ??= [];
                        $segments = $this->keySegmentsWithinFile($key);

                        if ($this->arrayGet($files[$targetRelative], $segments) === null) {
                            $this->arraySet($files[$targetRelative], $segments, $this->generatedTranslationValueForKey($key, $segments));
                        }
                    }
                }

                continue;
            }

            $path = $this->languagePathForKey($reference['key'], self::DEFAULT_LOCALE);

            if ($path === null || ! $this->isManagedTranslationKey($reference['key'])) {
                continue;
            }
            $relative = str_replace('\\', '/', Str::after($path, base_path() . DIRECTORY_SEPARATOR));
            $files[$relative] ??= [];
            $segments = $this->keySegmentsWithinFile($reference['key']);

            if ($this->arrayGet($files[$relative], $segments) === null) {
                $this->arraySet($files[$relative], $segments, $this->generatedTranslationValueForKey($reference['key'], $segments));
            }
        }

        $literals = [];

        foreach ($this->sourceFiles() as $file) {
            $path = $file->getRealPath();
            if ($path === false) {
                $this->errors[] = 'Source file disappeared during translation scan: ' . $file->getPathname() . '. Rerun after edits complete.';

                continue;
            }
            $content = $this->readFile($path);

            if (Str::contains($content, $this->ignoreComment)) {
                continue;
            }

            if (! $this->requiresLiteralTranslations($path)) {
                continue;
            }

            foreach (Str::endsWith($path, '.blade.php') ? $this->bladeLiteralCalls($content) : $this->runtimeLiteralCalls($content) as $call) {
                $family = $call['family'] ?? $this->literalFamily($call);
                $module = $this->moduleFromPath($path);
                $key = $this->reviewedLiteralKey($module, $family, $call['value']) ?? $this->automaticLiteralKey($module, $family, $call['value'], $path, $call['context'] ?? []);
                $id = $this->literalReviewId($path, $call);
                $literals[$id] = [
                    'source' => str_replace('\\', '/', Str::after($path, base_path() . DIRECTORY_SEPARATOR)),
                    'line' => $call['line'],
                    'method' => $call['method'],
                    'family' => explode('.', $this->splitQualifiedKey($key)[1], 2)[0],
                    'literal' => $call['value'],
                    'key' => $key,
                    'value' => $call['value'],
                ];
            }
        }

        $path = $this->option('review-file') ?: storage_path('app/translation-review.json');

        if (! str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $path = base_path($path);
        }

        $files = array_replace_recursive($files, $this->reviewedCatalogue());
        $draft = [
            'instructions' => 'Edit existing values once under files. For each literal choose a qualified key in its indicated family; literal.value is used only for a new key. Declare finite keys for each dynamic expression. Preserve existing placeholders. Save and close the editor.',
            'files' => $files,
            'literals' => $literals,
            'dynamic_references' => $dynamic,
        ];

        if (File::exists($path)) {
            $saved = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
            $draft['files'] = array_replace_recursive($files, $this->migrateReviewFiles($saved['files'] ?? []));

            foreach ($literals as $id => $literal) {
                $draft['literals'][$id] = $saved['literals'][$id] ?? $literal;
                $savedKey = $draft['literals'][$id]['key'] ?? '';
                $draft['literals'][$id]['key'] = ReviewedTranslations::canonicalKey($savedKey);
            }

            foreach ($dynamic as $relative => $expressions) {
                foreach ($expressions as $expression => $keys) {
                    $draft['dynamic_references'][$relative][$expression] = $saved['dynamic_references'][$relative][$expression] ?? $keys;
                }
            }
        }
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

        $this->info('Complete translation review: ' . $path);

        if ($this->input->isInteractive()) {
            $editor = $_SERVER['VISUAL'] ?? $_ENV['VISUAL'] ?? $_SERVER['EDITOR'] ?? $_ENV['EDITOR'] ?? null;

            if (! is_string($editor) || trim($editor) === '') {
                $this->reviewPending = true;
                $this->info('Review JSON prepared. No project changes were written.');
                $this->line('Edit the JSON values, then rerun with --edit-all --review-file=' . escapeshellarg($path) . ' --no-interaction.');
                $this->line('To open an editor automatically, set VISUAL or EDITOR (for example: code --wait).');

                return false;
            }
            $process = Process::fromShellCommandline($editor . ' ' . escapeshellarg($path), base_path());
            $process->setTimeout(null);
            $process->setTty(Process::isTtySupported());
            $process->run();

            if (! $process->isSuccessful()) {
                $this->errors[] = 'The review editor did not exit successfully. No project changes were committed.';

                return false;
            }
        }

        $review = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($review['files'] ?? null) || ! is_array($review['literals'] ?? null) || ! is_array($review['dynamic_references'] ?? null)) {
            throw new RuntimeException('Review JSON requires files, literals and dynamic_references objects.');
        }

        foreach ($files as $relative => $values) {
            if (! isset($review['files'][$relative]) || ! is_array($review['files'][$relative])) {
                throw new RuntimeException('Review cannot omit translation file: ' . $relative);
            }

            foreach ($this->flattenTranslationLeaves($values) as $key => $value) {
                $edited = $this->flattenTranslationLeaves($review['files'][$relative]);

                if (array_key_exists($key, $edited) && $this->translationPlaceholders((string) $value) !== $this->translationPlaceholders((string) $edited[$key])) {
                    throw new RuntimeException('Preserve all named placeholders for: ' . $relative . ':' . $key);
                }

                if (! array_key_exists($key, $edited)) {
                    throw new RuntimeException('Review cannot silently delete translation key: ' . $relative . ':' . $key);
                }
            }
        }

        foreach ($review['files'] as $relative => $values) {
            if (! preg_match('#^(?:Modules/[A-Za-z0-9]+/)?lang/en/[a-z_]+\.php$#', $relative) || ! is_array($values)) {
                throw new RuntimeException('Invalid English language file in review: ' . $relative);
            }

            foreach ($this->flattenTranslationLeaves($values) as $key => $value) {
                if (! is_string($value) && ! is_numeric($value)) {
                    throw new RuntimeException('Enter a scalar value for: ' . $relative . ':' . $key);
                }
            }
        }

        foreach ($literals as $id => $expected) {
            $choice = $review['literals'][$id] ?? null;
            $key = $choice['key'] ?? null;

            if (! is_array($choice) || ! is_string($key) || ! is_string($choice['value'] ?? null)
                || ($choice['source'] ?? null) !== $expected['source'] || ($choice['line'] ?? null) !== $expected['line']
                || ($choice['literal'] ?? null) !== $expected['literal'] || ($choice['method'] ?? null) !== $expected['method']) {
                throw new RuntimeException('Choose a reviewed key/value for literal: ' . $expected['source'] . ':' . $expected['line'] . ' [' . $expected['literal'] . ']');
            }

            if (! preg_match('/^(?:[a-z-]+::)?' . preg_quote($expected['family'], '/') . '\.[a-z0-9_.]+$/', $key)) {
                throw new RuntimeException('Literal must use its existing ' . $expected['family'] . ' file: ' . $key);
            }
            $target = $this->languagePathForKey($key, self::DEFAULT_LOCALE);

            if ($target === null) {
                throw new RuntimeException('Unknown translation namespace for literal: ' . $key);
            }
            $relative = str_replace('\\', '/', Str::after($target, base_path() . DIRECTORY_SEPARATOR));
            $segments = $this->keySegmentsWithinFile($key);
            $review['files'][$relative] ??= [];
            $value = $this->arrayGet($review['files'][$relative], $segments);

            if ($value !== null) {
                $choice['value'] = (string) $value;
            } else {
                foreach ($segments as $segment) {
                    if (count(explode('_', $segment)) > 4) {
                        throw new RuntimeException('Use a short key of at most four words per segment: ' . $key);
                    }
                }
            }

            if ($this->translationPlaceholders($expected['literal']) !== $this->translationPlaceholders($choice['value'])) {
                throw new RuntimeException('Preserve all named placeholders for literal: ' . $key);
            }
            $this->arraySet($review['files'][$relative], $segments, $choice['value']);
            $this->literalReviewChoices[$id] = $choice;
        }

        foreach ($dynamic as $relative => $expressions) {
            foreach ($expressions as $expression => $keys) {
                $resolved = $review['dynamic_references'][$relative][$expression] ?? null;

                if (! is_array($resolved) || ! array_is_list($resolved) || $resolved === []) {
                    throw new RuntimeException('Declare every finite key for dynamic reference: ' . $relative . ' [' . $expression . ']');
                }

                foreach ($resolved as $key) {
                    if (! is_string($key) || ! $this->isManagedTranslationKey($key) || $this->isUnsafeTranslationKey($key)) {
                        throw new RuntimeException('Invalid reviewed dynamic translation key.');
                    }
                }
            }
        }

        $this->reviewedCatalogueCache = $review['files'];
        $this->reviewedLiteralIndex = null;
        $this->dynamicReviewReferences = $review['dynamic_references'];

        foreach ($review['files'] as $relative => $values) {
            $this->saveTranslations(base_path($relative), $values);
        }
        $this->stageReviewedValues('files', $review['files']);
        $this->stageReviewedValues('dynamicReferences', $review['dynamic_references'], true);
        $this->warnings = $priorWarnings;

        return true;
    }

    private function translationPlaceholders(string $value): array
    {
        preg_match_all('/(?<!:):([A-Za-z_][A-Za-z0-9_]*)/', $value, $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names, SORT_STRING);

        return $names;
    }

    private function stageReviewedValues(string $method, array $values, bool $merge = false): void
    {
        $path = (new ReflectionClass(ReviewedTranslations::class))->getFileName();
        $source = $this->readFile($path);
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $finder = new NodeFinder;
        $node = $finder->findFirst($parser->parse($source), static fn (Node $node): bool => $node instanceof ClassMethod && $node->name->toString() === $method);
        if (! $node instanceof ClassMethod) {
            throw new RuntimeException('Reviewed translation method was not found: ' . $method);
        }
        $return = $finder->findFirstInstanceOf($node->stmts, Return_::class);

        if (! $return?->expr instanceof Array_) {
            throw new RuntimeException('ReviewedTranslations::' . $method . ' must return its existing static array.');
        }

        if ($merge) {
            $original = ReviewedTranslations::dynamicReferences();

            foreach ($values as $relative => $expressions) {
                if (($original[$relative] ?? null) === $expressions) {
                    continue;
                }
                $array = $parser->parse(app(PhpLanguageFiles::class)->render([$relative => $expressions]));
                $entryReturn = $finder->findFirstInstanceOf($array, Return_::class);
                if (! $entryReturn instanceof Return_ || ! $entryReturn->expr instanceof Array_) {
                    throw new RuntimeException('Expected generated translation array.');
                }
                $entry = $entryReturn->expr->items[0];
                $found = false;

                foreach ($return->expr->items as $index => $item) {
                    if ($item->key instanceof String_ && $item->key->value === $relative) {
                        $return->expr->items[$index] = $entry;
                        $found = true;
                    }
                }

                if (! $found) {
                    $return->expr->items[] = $entry;
                }
            }
            $expression = (new Standard)->prettyPrintExpr($return->expr);
        } else {
            $rendered = app(PhpLanguageFiles::class)->render($values);
            $expression = substr($rendered, strpos($rendered, 'return ') + 7, -2);
        }
        $indented = '';

        foreach (token_get_all('<?php ' . $expression) as $token) {
            if (is_array($token) && $token[0] === T_OPEN_TAG) {
                continue;
            }
            $text = is_array($token) ? $token[1] : $token;
            $indented .= is_array($token) && $token[0] === T_WHITESPACE
                ? str_replace("\n", "\n        ", $text)
                : $text;
        }
        $expression = $indented;
        $this->writeFile($path, substr_replace($source, $expression, $return->expr->getStartFilePos(), $return->expr->getEndFilePos() - $return->expr->getStartFilePos() + 1));
    }

    private function preflightLanguageFiles(): void
    {
        foreach ($this->languageFiles() as $file) {
            // Reject malformed/non-static source BEFORE writing any source files.
            $this->loadTranslations($file->getRealPath());

            foreach ($this->duplicateArrayPaths(File::get($file->getRealPath())) as $duplicate) {
                $this->errors[] = "Duplicate translation key [{$duplicate}] in {$file->getRealPath()}; generation was not started.";
            }
        }
    }

    /** @return array{bool,bool,bool} */
    private function selectedPhases(): array
    {
        $generate = (bool) $this->option('generate');
        $fix = (bool) $this->option('fix') || (bool) $this->option('fix-literals');
        $test = (bool) $this->option('test');

        if (! $generate && ! $fix && ! $test) {
            // Read-only by default: users must opt into --fix and/or --generate.
            return [false, false, true];
        }

        return [
            $generate,
            $fix,
            $test,
        ];
    }

    private function runFixPhase(): void
    {
        $this->components->task('Repairing scalar translation references', function (): void {
            foreach ($this->sourceFiles() as $file) {
                $path = $file->getRealPath();
                $source = $this->readFile($path);

                if (Str::contains($source, $this->ignoreComment)) {
                    continue;
                }

                [$content, $protected] = $this->protectSkippedTranslationLines($source);
                $updated = $this->fixScalarArrayReferences($content);
                $updated = $this->restoreSkippedTranslationLines($updated, $protected);

                if ($updated !== $source) {
                    $this->writeFile($path, $updated);
                }
            }
        });
    }

    private function runLiteralPhase(): void
    {
        $this->components->task('Fixing runtime user-facing literals and scalar array translations', function (): void {
            foreach ($this->sourceFiles() as $file) {
                $path = $file->getRealPath();
                $source = $this->readFile($path);

                if (Str::contains($source, $this->ignoreComment)) {
                    continue;
                }

                // PHP's lexer, unlike a broad PCRE, distinguishes real method
                // calls from docblocks, quoted PHP examples and static arrays.
                if (! Str::endsWith($path, '.blade.php')) {
                    $updated = $this->fixRuntimeLiterals($source, $path);
                    $updated = $this->fixScalarArrayReferences($updated);
                } else {
                    $updated = $this->fixRuntimeLiterals($source, $path);
                }

                if ($updated !== $source) {
                    $this->writeFile($path, $updated);
                }
            }
        });
    }

    private function bladeLiteralCalls(string $content): array
    {
        $scanner = new BladeTranslationScanner(
            fn (Node $expression, string $php): array => $this->runtimeExpressionLiterals($expression, 'text', 'blade', $php),
            fn (string $value): bool => $this->shouldTranslateLiteral($value),
        );

        return array_values(array_filter($scanner->scan($content), fn (array $call): bool => $this->shouldTranslateLiteral($call['value'])));
    }

    private function reflectedReturnType(ReflectionType $type): string
    {
        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            $separator = $type instanceof ReflectionUnionType ? '|' : '&';

            return implode($separator, array_map(fn (ReflectionType $member): string => $this->reflectedReturnType($member), $type->getTypes()));
        }
        if (! $type instanceof ReflectionNamedType) {
            throw new RuntimeException('Unsupported reflection return type.');
        }
        $name = $type->isBuiltin() ? $type->getName() : '\\' . $type->getName();

        return ($type->allowsNull() && ! in_array($name, ['mixed', 'null'], true) ? '?' : '') . $name;
    }

    private function metadataLiteralCalls(array $nodes, string $content, TranslationSourceContext $context): array
    {
        $finder = new NodeFinder;
        $calls = [];
        $map = [
            'modelLabel' => 'getModelLabel',
            'pluralModelLabel' => 'getPluralModelLabel',
            'navigationLabel' => 'getNavigationLabel',
            'navigationGroup' => 'getNavigationGroup',
            'title' => 'getTitle',
            'heading' => 'getHeading',
            'subheading' => 'getSubheading',
            'breadcrumb' => 'getBreadcrumb',
        ];

        foreach ($finder->findInstanceOf($nodes, Class_::class) as $class) {
            if ($class->extends === null) {
                continue;
            }
            $parent = $context->name($class->extends, $class);

            if (! is_a($parent, Resource::class, true) && ! is_a($parent, Page::class, true) && ! is_a($parent, Widget::class, true)) {
                continue;
            }

            foreach ($class->getProperties() as $property) {
                if (count($property->props) !== 1) {
                    continue;
                }
                $name = $property->props[0]->name->toString();
                $default = $property->props[0]->default;
                $method = $map[$name] ?? null;

                if ($method === null || ! $default instanceof String_ || $class->getMethod($method) !== null || ! method_exists($parent, $method)) {
                    continue;
                }
                $reflection = new ReflectionMethod($parent, $method);

                if ($reflection->isFinal() || $reflection->getNumberOfParameters() !== 0 || $reflection->getReturnType() === null) {
                    continue;
                }
                $family = str_contains($method, 'Navigation') || in_array($method, ['getModelLabel', 'getPluralModelLabel', 'getBreadcrumb'], true) ? 'navigations' : 'labels';
                $items = $this->runtimeExpressionLiterals($default, $method, $family, $content);

                foreach ($items as $item) {
                    $item['offset'] = $property->getStartFilePos();
                    $item['length'] = $property->getEndFilePos() - $property->getStartFilePos() + 1;
                    $item['prefix'] = 'public ' . ($reflection->isStatic() ? 'static ' : '') . 'function ' . $method . '(): ' . $this->reflectedReturnType($reflection->getReturnType()) . "\n    {\n        return ";
                    $item['suffix'] = ";\n    }";
                    $calls[] = $item;
                }
            }
        }

        return $calls;
    }

    private function isNotificationOwner(TranslationSourceContext $context, Node $node): bool
    {
        $owner = $context->owner($node);

        return $owner !== null && is_a($owner, Notification::class, true);
    }

    private function notificationTranslationNodes(Node $expression): array
    {
        if ($expression instanceof FuncCall && $expression->name instanceof Name
            && in_array($expression->name->toString(), ['__', 'trans', 'trans_choice'], true)) {
            return [$expression];
        }

        if ($expression instanceof ArrowFunction) {
            return $this->notificationTranslationNodes($expression->expr);
        }

        if ($expression instanceof Node\Expr\Closure) {
            $calls = [];

            foreach ((new NodeFinder)->findInstanceOf($expression->stmts, Return_::class) as $return) {
                if ($return->expr !== null) {
                    $calls = [...$calls, ...$this->notificationTranslationNodes($return->expr)];
                }
            }

            return $calls;
        }

        if ($expression instanceof Ternary) {
            return [
                ...($expression->if === null ? [] : $this->notificationTranslationNodes($expression->if)),
                ...$this->notificationTranslationNodes($expression->else),
            ];
        }

        if ($expression instanceof Match_) {
            $calls = [];

            foreach ($expression->arms as $arm) {
                $calls = [...$calls, ...$this->notificationTranslationNodes($arm->body)];
            }

            return $calls;
        }

        return [];
    }

    private function repairNotificationReferences(string $content, string $path): string
    {
        $context = new TranslationSourceContext($content);
        $nodes = $context->nodes;
        $changes = [];

        foreach ((new NodeFinder)->findInstanceOf($nodes, MethodCall::class) as $method) {
            if (! $method->name instanceof Identifier || ! in_array($method->name->toString(), ['title', 'body', 'successNotificationTitle', 'failureNotificationTitle'], true)
                || ! isset($method->args[0]) || (! str_ends_with($method->name->toString(), 'NotificationTitle') && ! $this->isNotificationOwner($context, $method))) {
                continue;
            }

            foreach ($this->notificationTranslationNodes($method->args[0]->value) as $call) {
                $argument = $call->args[0]->value ?? null;

                if (! $argument instanceof String_ || str_contains($argument->value, '::notifications.') || str_starts_with($argument->value, 'notifications.')) {
                    continue;
                }
                $old = $argument->value;

                if (! $this->isManagedTranslationKey($old) || $this->isUnsafeTranslationKey($old)) {
                    continue;
                }
                $value = $this->translationValueFromFile($old, self::DEFAULT_LOCALE)
                    ?? $this->generatedTranslationValueForKey($old, $this->keySegmentsWithinFile($old));

                if (! is_string($value)) {
                    continue;
                }
                $module = $this->moduleFromPath($path);
                $key = $this->reviewedLiteralKey($module, 'notifications', $value) ?? $this->automaticLiteralKey($module, 'notifications', $value, $path);
                $this->queueLiteralValue($key, $value);
                $changes[$argument->getStartFilePos()] = ['length' => $argument->getEndFilePos() - $argument->getStartFilePos() + 1, 'key' => $key];
            }
        }
        krsort($changes, SORT_NUMERIC);

        foreach ($changes as $offset => $change) {
            $content = substr_replace($content, var_export($change['key'], true), $offset, $change['length']);
        }

        return $content;
    }

    private function runtimeLiteralCalls(string $content): array
    {
        $context = new TranslationSourceContext($content);
        $nodes = $context->nodes;
        $finder = new NodeFinder;
        $calls = [];
        $labeledConstructors = [];
        $methods = [
            ...array_keys(self::VISIBLE_METHOD_FAMILIES),
            'body',
            'content',
            'options',
            'validationMessages',
            'getOptionLabelUsing',
            'getOptionLabelsUsing',
            'navigationLabel',
            'navigationGroup',
            'navigationBadgeTooltip',
        ];

        foreach ($finder->findInstanceOf($nodes, MethodCall::class) as $node) {
            if (! $node->name instanceof Identifier || ! in_array($node->name->toString(), $methods, true) || ! isset($node->args[0])) {
                continue;
            }
            $method = $node->name->toString();

            if (! $context->isDisplayClass($context->owner($node)) || $context->isHidden($node) || $context->isTechnicalOptions($node)) {
                continue;
            }
            $family = $this->literalFamily(['method' => $method, 'offset' => $node->args[0]->getStartFilePos()]);
            $owner = $context->owner($node);

            if ($method === 'label' && $owner !== null) {
                $family = match (true) {
                    is_a($owner, Action::class, true) => 'actions',
                    is_a($owner, Field::class, true), is_a($owner, Column::class, true), is_a($owner, Entry::class, true), is_a($owner, BaseFilter::class, true) => 'labels',
                    is_a($owner, Tab::class, true) => 'tabs',
                    default => $family,
                };
            }

            if ($method === 'validationMessages') {
                $family = 'messages';
            }

            if ($this->isNotificationOwner($context, $node) && in_array($method, ['title', 'body'], true)) {
                $family = 'notifications';
            }
            $root = $node->var;

            while ($root instanceof MethodCall) {
                $root = $root->var;
            }

            if ($method === 'label' && $root instanceof StaticCall) {
                $labeledConstructors[$root->getStartFilePos()] = true;
            }

            if ($root instanceof StaticCall && $root->class instanceof Name) {
                $class = $root->class->getLast();

                if (str_ends_with($class, 'Notification') && in_array($method, ['title', 'body'], true)) {
                    $family = 'notifications';
                } elseif (str_ends_with($class, 'Action') && $method === 'label') {
                    $family = 'actions';
                }
            }

            foreach ($this->runtimeExpressionLiterals($node->args[0]->value, $method, $family, $content) as $call) {
                $call['context'] = $context->hints($node, $method);
                $calls[] = $call;
            }
        }

        foreach ($finder->findInstanceOf($nodes, StaticCall::class) as $node) {
            if (! $node->class instanceof Name || ! $node->name instanceof Identifier || $node->name->toString() !== 'make' || ! isset($node->args[0])) {
                continue;
            }

            $class = $context->owner($node);

            if (! $context->isDisplayClass($class) || $context->isHidden($node)) {
                continue;
            }

            $isTab = is_a($class, Tab::class, true);
            $isStat = is_a($class, Stat::class, true);

            if (! isset($labeledConstructors[$node->getStartFilePos()]) && ($isTab || $isStat || in_array($node->class->getLast(), ['Section', 'Fieldset', 'Step', 'Tab', 'ColumnGroup', 'NavigationGroup'], true))) {
                $calls = [
                    ...$calls,
                    ...$this->runtimeExpressionLiterals($node->args[0]->value, 'label', $isTab ? 'tabs' : ($isStat ? 'dashboard' : 'labels'), $content),
                ];
            }

            if (isset($labeledConstructors[$node->getStartFilePos()]) || ! $node->args[0]->value instanceof String_) {
                continue;
            }

            if (! str_starts_with($class, 'Filament\\') && ! preg_match('/(?:Action|Column|Entry|Input|Picker|Select)$/', $class)) {
                continue;
            }
            $field = is_a($class, Field::class, true) || is_a($class, Column::class, true) || is_a($class, Entry::class, true);
            $action = is_a($class, Action::class, true);
            if ($action && str_starts_with($class, 'Filament\\Actions\\') && $class !== Action::class && $class::getDefaultName() !== null) {
                continue;
            }

            if ((! $field && ! $action) || ($field && $context->isLabelHidden($node))) {
                continue;
            }
            $items = $this->runtimeExpressionLiterals($node->args[0]->value, 'label', $action ? 'actions' : 'labels', $content);

            foreach ($items as $item) {
                $item['value'] = Str::headline(Str::afterLast($item['value'], '.'));
                $item['context'] = $context->hints($node, 'label');
                $item['offset'] = $node->getStartFilePos();
                $item['length'] = $node->getEndFilePos() - $node->getStartFilePos() + 1;
                $item['prefix'] = substr($content, $item['offset'], $item['length']) . '->label(';
                $item['suffix'] = ')';
                $calls[] = $item;
            }
        }

        foreach ($finder->findInstanceOf($nodes, ClassMethod::class) as $node) {
            $method = $node->name->toString();

            if (! in_array($method, [
                'getModelLabel',
                'getPluralModelLabel',
                'getTitleCaseModelLabel',
                'getTitleCasePluralModelLabel',
                'getNavigationLabel',
                'getNavigationGroup',
                'getNavigationParentItem',
                'getBreadcrumb',
                'getBreadcrumbs',
                'getTitle',
                'getHeading',
                'getSubheading',
                'getNavigationBadgeTooltip',
                'getGlobalSearchResultTitle',
                'getGlobalSearchResultDetails',
                'getRecordTitle',
                'getLabel',
            ], true)) {
                continue;
            }
            $family = str_contains($method, 'Navigation') || in_array($method, ['getModelLabel', 'getPluralModelLabel', 'getBreadcrumb'], true) ? 'navigations' : 'labels';

            if ($method === 'getLabel') {
                foreach ($finder->findInstanceOf($nodes, Enum_::class) as $enum) {
                    if (in_array($node, $enum->getMethods(), true)) {
                        $family = 'enum_labels';

                        break;
                    }
                }
            }

            foreach ($finder->findInstanceOf($node->stmts ?? [], Return_::class) as $return) {
                if ($return->expr !== null) {
                    $calls = [...$calls, ...$this->runtimeExpressionLiterals($return->expr, $method, $family, $content)];
                }
            }
        }

        $calls = [...$calls, ...$this->metadataLiteralCalls($nodes, $content, $context)];
        $unique = [];

        foreach ($calls as $call) {
            $unique[$call['offset']] = $call;
        }
        ksort($unique, SORT_NUMERIC);

        return array_values($unique);
    }

    private function fixRuntimeLiterals(string $content, string $path): string
    {
        if (! $this->requiresLiteralTranslations($path)) {
            return $content;
        }
        $blade = Str::endsWith($path, '.blade.php');

        if (! $blade) {
            $content = $this->repairNotificationReferences($content, $path);
        }
        $calls = $blade ? $this->bladeLiteralCalls($content) : $this->runtimeLiteralCalls($content);
        $module = $this->moduleFromPath($path);

        // Reverse offsets: editing a later call cannot shift an earlier one.
        foreach (array_reverse($calls) as $call) {
            $value = $call['value'];

            if ($this->isReviewedExclusion($path, 'literal:' . $value)) {
                continue;
            }
            $family = $call['family'] ?? $this->literalFamily($call);
            $choice = $this->literalReviewChoices[$this->literalReviewId($path, $call)] ?? null;
            $key = $choice['key'] ?? $this->reviewedLiteralKey($module, $family, $value)
                ?? $this->automaticLiteralKey($module, $family, $value, $path, $call['context'] ?? []);

            $this->queueLiteralValue($key, $choice['value'] ?? $value);
            $start = $call['offset'];
            $end = isset($call['length']) ? $start + $call['length'] - 1 : $this->closingStringTokenOffset($content, $start);

            if ($end === null) {
                continue;
            }
            $arguments = isset($call['replacements']) ? ', ' . $call['replacements'] : '';
            $replacement = ($call['prefix'] ?? '') . '__(' . var_export($key, true) . $arguments . ')' . ($call['suffix'] ?? '');
            $content = substr_replace($content, $blade && ! ($call['blade_expression'] ?? false) ? '{{ ' . $replacement . ' }}' : $replacement, $start, $end - $start + 1);
        }

        return $content;
    }

    private function reviewedLiteralKey(?string $module, string $family, string $value): ?string
    {
        if ($this->reviewedLiteralIndex === null) {
            $this->reviewedLiteralIndex = [];

            foreach ($this->reviewedCatalogue() as $relative => $translations) {
                if (! preg_match('#^(?:Modules/([^/]+)/)?lang/en/([^/]+)\.php$#', $relative, $matches)) {
                    continue;
                }
                $owner = $matches[1] !== '' ? $this->namespaceForModule($matches[1]) : '';
                $category = $matches[2];

                foreach ($this->flattenTranslationLeaves($translations) as $leaf => $text) {
                    if (! is_string($text) || $text === '') {
                        continue;
                    }
                    $key = ($owner !== '' ? $owner . '::' : '') . $category . '.' . $leaf;
                    $this->reviewedLiteralIndex[$owner][$category][$text][] = $key;
                }
            }
        }

        $owner = $module === null ? '' : $this->namespaceForModule($module);
        $matching = $this->reviewedLiteralIndex[$owner][$family][$value] ?? [];

        if ($matching === [] && $family === 'blade' && in_array($value, [
            'Back',
            'Save',
            'Cancel',
            'Close',
            'Delete',
            'Edit',
            'Submit',
            'Apply',
            'Continue',
            'Confirm',
            'Retry',
            'Reset',
            'Refresh',
            'Add',
            'Create',
            'Update',
        ], true)) {
            $matching = $this->reviewedLiteralIndex[$owner]['actions'][$value] ?? $this->reviewedLiteralIndex[$owner]['actions'][$value] ?? [];
        }

        // Reuse exact reviewed text in its display category, preferring the shortest established key.
        usort($matching, static fn (string $left, string $right): int => [substr_count($left, '.'), strlen($left), $left] <=> [substr_count($right, '.'), strlen($right), $right]);

        return $matching[0] ?? null;
    }

    private function closingStringTokenOffset(string $content, int $start): ?int
    {
        $quote = $content[$start] ?? null;

        if (! in_array($quote, ["'", '"'], true)) {
            return null;
        }

        for ($i = $start + 1, $length = strlen($content); $i < $length; $i++) {
            if ($content[$i] === '\\') {
                $i++;

                continue;
            }

            if ($content[$i] === $quote) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Convert a managed translation array used as a scalar into a string leaf.
     *
     * The Laravel __() helper is used to render strings. A translation array
     * passed to __() is consequently a broken UI reference, including when
     * it occurs in a closure, nested function, or a concatenation rather than
     * immediately after ->label(. For trans()/Lang::get(), which can be used
     * intentionally to retrieve arrays, require an identifiable UI method.
     *
     * Language arrays are never collapsed or removed; existing locale-specific
     * title/label/heading values take priority over generated defaults.
     */
    private function fixScalarArrayReferences(string $content): string
    {
        $masked = $this->maskPhpCommentsAndStrings($content);
        $candidates = [];

        foreach ($this->translationCallExpressions($masked, $content) as $call) {
            $key = $this->literalValue($call['expression']);

            if ($key === null || ! $this->isManagedTranslationKey($key) || ! $this->translationKeyIsArrayInAnyLocale($key)) {
                continue;
            }

            $method = $this->scalarUiMethodForTranslationCall($content, $call['offset']);
            $isRenderedString = $call['function'] === '__' || $method !== null;

            if (! $isRenderedString) {
                // trans()/Lang::get() can legitimately return arrays.
                continue;
            }

            $leaf = $method !== null ? ($this->visibleTranslationLeafForMethod($method) ?? 'title') : 'title';
            $target = $key . '.' . $leaf;
            $this->ensureScalarArrayLeaf($key, $leaf);

            // Only edit the actual string token used as the first argument,
            // never another occurrence of the same text elsewhere in source.
            $open = strpos($content, '(', $call['offset']);

            if ($open === false) {
                continue;
            }

            $start = $open + 1;

            while (isset($content[$start]) && ctype_space($content[$start])) {
                $start++;
            }

            $end = $this->closingStringTokenOffset($content, $start);

            if ($end === null || $this->literalValue(substr($content, $start, $end - $start + 1)) !== $key) {
                continue;
            }

            $candidates[] = [
                'start' => $start,
                'length' => $end - $start + 1,
                'target' => $target,
            ];
        }

        // Reverse offsets so nested expressions cannot shift earlier tokens.
        usort($candidates, static fn (array $a, array $b): int => $b['start'] <=> $a['start']);

        foreach ($candidates as $candidate) {
            $content = substr_replace($content, var_export($candidate['target'], true), $candidate['start'], $candidate['length']);
        }

        return $content;
    }

    private function translationKeyIsArrayInAnyLocale(string $key): bool
    {
        foreach ($this->locales() as $locale) {
            if (is_array($this->translationValueFromFile($key, $locale))) {
                return true;
            }
        }

        return $this->translationKeyIsArrayNode($key);
    }

    private function scalarUiMethodForTranslationCall(string $content, int $offset): ?string
    {
        $direct = $this->visibleMethodAtOffset($content, $offset);

        if ($direct !== null) {
            return $direct;
        }

        // Handle ->label(fn (): string => __('key')) and similar wrappers,
        // while not crossing a finished PHP statement or another UI call.
        $prefix = substr($content, max(0, $offset - 600), min(600, $offset));
        $methods = implode('|', array_map(static fn (string $method): string => preg_quote($method, '/'), array_keys(self::VISIBLE_METHOD_FAMILIES)));

        if (preg_match_all('/->(?<method>' . $methods . ')\s*\(/', $prefix, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            $last = end($matches);
            $after = substr($prefix, $last[0][1] + strlen($last[0][0]));

            if (! str_contains($after, ';') && ! preg_match('/->(?:label|title|heading|description|helperText|placeholder|tooltip|hint)\s*\(/', $after)) {
                return $last['method'][0];
            }
        }

        return null;
    }

    private function ensureScalarArrayLeaf(string $key, string $leaf): void
    {
        foreach ($this->locales() as $locale) {
            $this->ensureTranslationExists($key . '.' . $leaf, $locale);
        }
    }

    /**
     * Reconcile array-valued string references after ALL migrations and
     * generated translations have been staged, not just before them.
     *
     * This pass is intentionally narrow: it only corrects PHP translation
     * calls resolved to arrays in the final in-memory translation state.
     * Both --fix and --fix-literals opt into this repair; --test alone does
     * not modify the project. Repeating this pass is safe and idempotent.
     */
    private function runFinalScalarReconciliation(): void
    {
        $this->components->task('Reconciling final scalar translation references', function (): void {
            foreach ($this->sourceFiles() as $file) {
                $path = $file->getRealPath();

                if (Str::endsWith($path, '.blade.php')) {
                    continue;
                }

                $source = $this->readFile($path);

                if (Str::contains($source, $this->ignoreComment)) {
                    continue;
                }

                $updated = $this->fixScalarArrayReferences($source);

                if ($updated !== $source) {
                    $this->writeFile($path, $updated);
                }
            }
        });
    }

    private function runGeneratePhase(): void
    {
        $this->components->task('Generating missing translations', function (): void {
            $references = $this->collectTranslationReferences();

            foreach ($references as $reference) {
                $referencesToGenerate = $reference['dynamic'] ? $this->expandDynamicTranslationReference($reference) : [$reference];

                if ($reference['dynamic'] && $referencesToGenerate === []) {
                    if ($this->shouldIgnoreUnexpandableDynamicReference($reference)) {
                        continue;
                    }
                    $this->errors[] = "Dynamic translation expression requires manual review: {$reference['key']} ({$reference['path']}:{$reference['line']}).";

                    continue;
                }

                foreach ($referencesToGenerate as $expandedReference) {
                    if ($this->isArrayReference($expandedReference)) {
                        continue;
                    }

                    foreach ($this->locales() as $locale) {
                        $this->repairReferencedArrayLeaf($expandedReference['key'], $locale);
                        $this->ensureTranslationExists($expandedReference['key'], $locale);
                    }
                }
            }
        });
    }

    private function runTestPhase(): void
    {
        $this->components->task('Testing language file syntax', function (): void {
            $this->validateLanguageFileSyntax();
        });
        $this->components->task('Testing modified source syntax', function (): void {
            $this->validateModifiedSourceSyntax();
        });
        $this->components->task('Testing duplicate translation keys', function (): void {
            $this->validateDuplicateKeys();
        });
        $this->components->task('Testing untranslated placeholders', function (): void {
            $this->validatePendingTranslationValues();
        });
        $this->validateTranslationArchitecture();
        $this->components->task('Comparing the reviewed catalogue', function (): void {
            $this->validateReviewedCatalogue();
        });
        $this->components->task('Testing translation references', function (): void {
            $this->validateTranslationReferences();
        });
        $this->components->task('Testing unresolved user-facing literals', function (): void {
            $this->scanUnresolvedUserFacingLiterals();
        });
    }

    /** @return array{string,array<string,string>} */
    private function protectSkippedTranslationLines(string $content): array
    {
        $lines = preg_split('/(\r\n|\n|\r)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($lines === false) {
            return [
                $content,
                [],
            ];
        }
        $protected = [];
        $protectNextNonEmpty = false;

        $lineCount = count($lines);

        for ($index = 0; $index < $lineCount; $index += 2) {
            $line = $lines[$index];
            $trimmed = trim($line);
            $containsMarker = Str::contains($line, $this->skipComment);
            $markerOnly = $trimmed === $this->skipComment;
            $containsNoFix = Str::contains($line, $this->noFixComment);
            $shouldProtect = $containsNoFix || $containsMarker || $protectNextNonEmpty && $trimmed !== '';

            if ($shouldProtect) {
                $token = '__TRANSLATION_SKIP_' . count($protected) . '__';
                $protected[$token] = $line;
                $lines[$index] = $token;
            }

            if ($markerOnly) {
                $protectNextNonEmpty = true;

                continue;
            }

            if ($protectNextNonEmpty && $trimmed !== '') {
                $protectNextNonEmpty = false;
            }
        }

        return [
            implode('', $lines),
            $protected,
        ];
    }

    /** @param array<string,string> $protectedLines */
    private function restoreSkippedTranslationLines(string $content, array $protectedLines): string
    {
        return $protectedLines === [] ? $content : strtr($content, $protectedLines);
    }

    private function visibleMethodAtOffset(string $content, int $offset): ?string
    {
        $start = max(0, $offset - 120);
        $prefix = substr($content, $start, $offset - $start);

        foreach (array_keys(self::VISIBLE_METHOD_FAMILIES) as $method) {
            if (preg_match('/->' . preg_quote($method, '/') . '\(\s*$/', $prefix)) {
                return $method;
            }
        }

        return null;
    }

    private function visibleTranslationLeafForMethod(string $method): ?string
    {
        return match ($method) {
            'label', 'buttonLabel', 'title', 'heading', 'emptyStateHeading' => 'title',
            'description', 'emptyStateDescription' => 'description',
            'helperText' => 'helpertext',
            'placeholder' => 'placeholder',
            'hint' => 'hint',
            'tooltip' => 'tooltip',
            default => null,
        };
    }

    private function translationKeyIsArrayNode(string $key): bool
    {
        return is_array($this->translationValueFromFile($key, self::DEFAULT_LOCALE));
    }

    private function literalValue(string $expression): ?string
    {
        $expression = trim($expression);

        /*
         * Accept only a complete PHP string literal. The old implementation
         * used /^(['"])(.*)\1$/ which also matched concatenations such as:
         *
         * 'labels.' . $name . '_helper'
         *
         * and incorrectly treated the whole concatenation as a static key.
         */
        if (preg_match("/^'(?<value>(?:\\\\.|[^'\\\\])*)'\$/s", $expression, $matches)) {
            return stripcslashes($matches['value']);
        }

        if (preg_match('/^"(?<value>(?:\\\\.|[^"\\\\])*)"$/s', $expression, $matches)) {
            return stripcslashes($matches['value']);
        }

        return null;
    }

    private function queueLiteralValue(string $key, string $value): void
    {
        $reviewed = $this->generatedTranslationValueForKey($key, $this->keySegmentsWithinFile($key));

        if ($reviewed !== $value) {
            $this->errors[] = "Literal [{$value}] has no matching manually reviewed key [{$key}]. Review the key before applying a literal fix.";

            return;
        }

        foreach ($this->locales() as $locale) {
            $this->ensureTranslationExists($key, $locale);
        }
    }

    /** @return array<int, array{key:string,function:string,path:string,line:int,dynamic:bool}> */
    private function collectTranslationReferences(): array
    {
        $references = [];

        foreach ($this->sourceFiles() as $file) {
            $path = $file->getRealPath();
            $content = $this->readFile($path);

            if (Str::contains($content, $this->ignoreComment)) {
                continue;
            }

            $scanContent = Str::endsWith($path, '.blade.php')
                ? preg_replace_callback('/\{\{--.*?--\}\}|<!--.*?-->/s', static fn (array $match): string => preg_replace('/[^\r\n]/', ' ', $match[0]) ?? '', $content)
                : $this->maskPhpCommentsAndStrings($content);

            foreach ($this->translationCallExpressions($scanContent, $content) as $call) {
                $lineStart = strrpos(substr($content, 0, $call['offset']), "\n");
                $lineEnd = strpos($content, "\n", $call['offset']);
                $line = substr($content, $lineStart === false ? 0 : $lineStart + 1, ($lineEnd === false ? strlen($content) : $lineEnd) - ($lineStart === false ? 0 : $lineStart + 1));

                if (Str::contains($line, $this->skipComment) || Str::contains($line, $this->noFixComment)) {
                    continue;
                }
                $expression = trim($call['expression']);
                $literal = $this->literalValue($expression);
                $containsDynamicPlaceholder = $literal !== null && Str::contains($literal, '{$');
                $references[] = [
                    'key' => $literal !== null ? $literal : '@dynamic:' . $expression,
                    'function' => $call['function'],
                    'path' => $path,
                    'line' => substr_count(substr($content, 0, $call['offset']), "\n") + 1,
                    'dynamic' => $literal === null || $containsDynamicPlaceholder,
                ];
            }
        }

        return $this->uniqueReferences([...$references, ...$this->metadataTranslationReferences()]);
    }

    /** @return list<array{key: string, function: string, path: string, line: int, dynamic: bool}> */
    private function metadataTranslationReferences(): array
    {
        $references = [];
        foreach (app(SourceDiscovery::class)->modules() as $module) {
            foreach (['module.json', 'docs/ux/manifest.json', 'docs/developer-manifest.json'] as $relative) {
                $path = $module . '/' . $relative;
                if (! is_file($path)) {
                    continue;
                }

                try {
                    $data = json_decode($this->readFile($path), true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $exception) {
                    $this->errors[] = "Invalid translation metadata [{$path}]: {$exception->getMessage()}";

                    continue;
                }
                $walk = function (array $data) use (&$walk, &$references, $path): void {
                    foreach ($data as $field => $value) {
                        if (is_array($value)) {
                            $walk($value);
                        } elseif (is_string($field) && in_array($field, ['label_key', 'title_key', 'description_key', 'help_key', 'navigation_key'], true) && is_string($value) && str_contains($value, '::')) {
                            $references[] = [
                                'key' => $value,
                                'function' => '__',
                                'path' => $path,
                                'line' => 1,
                                'dynamic' => false,
                            ];
                        }
                    }
                };
                if (is_array($data)) {
                    $walk($data);
                }
            }
        }

        return $references;
    }

    /**
     * Replace literal/comment tokens with spaces, preserving source offsets.
     * A literal used as an argument to __() remains readable in originalSource.
     */
    private function maskPhpCommentsAndStrings(string $content): string
    {
        $result = '';

        foreach (token_get_all($content) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                $result .= preg_replace('/[^\r\n]/', ' ', $token[1]) ?? $token[1];
            } else {
                $result .= is_array($token) ? $token[1] : $token;
            }
        }

        return $result;
    }

    /** @return array<int, array{function:string,expression:string,offset:int}> */
    private function translationCallExpressions(string $content, ?string $originalSource = null): array
    {
        $calls = [];
        $pattern = '/(?<![A-Za-z0-9_])(?<function>__|trans|trans_choice|@lang|@choice)\s*\(|Lang::(?<lang_method>get|choice)\s*\(/';

        if (! preg_match_all($pattern, $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }

        foreach ($matches as $match) {
            $offset = (int) $match[0][1];
            $openOffset = strpos($content, '(', $offset);

            if ($openOffset === false) {
                continue;
            }
            $expression = $this->firstCallArgument($originalSource ?? $content, $openOffset);

            if ($expression === null || trim($expression) === '') {
                continue;
            }
            $function = ($match['function'][0] ?? '') !== '' ? $match['function'][0] : 'Lang::' . $match['lang_method'][0];
            $function = match ($function) {
                '@lang' => 'trans',
                '@choice' => 'trans_choice',
                default => $function,
            };
            $calls[] = [
                'function' => $function,
                'expression' => trim($expression),
                'offset' => $offset,
            ];
        }

        return $calls;
    }

    private function firstCallArgument(string $content, int $openOffset): ?string
    {
        $length = strlen($content);
        $depth = 0;
        $quote = null;
        $escaped = false;
        $start = $openOffset + 1;

        for ($index = $start; $index < $length; $index++) {
            $character = $content[$index];

            if ($quote !== null) {
                if ($escaped) {
                    $escaped = false;

                    continue;
                }

                if ($character === '\\') {
                    $escaped = true;

                    continue;
                }

                if ($character === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($character === "'" || $character === '"') {
                $quote = $character;

                continue;
            }

            if ($character === '(' || $character === '[' || $character === '{') {
                $depth++;

                continue;
            }

            if ($character === ')' || $character === ']' || $character === '}') {
                if ($character === ')' && $depth === 0) {
                    return substr($content, $start, $index - $start);
                }
                $depth--;

                continue;
            }

            if ($character === ',' && $depth === 0) {
                return substr($content, $start, $index - $start);
            }
        }

        return null;
    }

    /** @param array<int, array{key:string,function:string,path:string,line:int,dynamic:bool}> $references */
    private function uniqueReferences(array $references): array
    {
        $unique = [];

        foreach ($references as $reference) {
            $signature = implode('|', [
                $reference['key'],
                $reference['function'],
                $reference['path'],
                (string) $reference['line'],
            ]);
            $unique[$signature] = $reference;
        }

        return array_values($unique);
    }

    private function repairReferencedArrayLeaf(string $key, string $locale): void
    {
        // Do not turn array nodes into scalars. Their descendants may be used
        // by other application code, and automatic replacement loses data.
        // Validation will surface array-valued translation references.
    }

    private function isUnsafeTranslationKey(string $key): bool
    {
        return Str::startsWith($key, '@dynamic:') || Str::contains($key, [
            '{$',
            '$this',
            '->',
            'static::',
            "' ",
            " '",
            '" ',
            ' "',
        ]);
    }

    private function ensureTranslationExists(string $key, string $locale): void
    {
        if (! $this->isManagedTranslationKey($key) || $this->isUnsafeTranslationKey($key)) {
            return;
        }
        $path = $this->languagePathForKey($key, $locale);

        if ($path === null) {
            return;
        }
        $translations = $this->loadTranslations($path);
        $segments = $this->keySegmentsWithinFile($key);

        if ($segments === [] || $this->arrayGet($translations, $segments) !== null) {
            return;
        }

        if ($locale !== self::DEFAULT_LOCALE) {
            $this->errors[] = "Missing reviewed translation [{$key}] for locale [{$locale}]; an English label will not be substituted.";

            return;
        }
        $value = $this->generatedTranslationValueForKey($key, $segments);

        if (! is_string($value) && ! is_numeric($value)) {
            $this->errors[] = "No manually reviewed value exists for [{$key}]. Review its usage and update ReviewedTranslations before generation.";

            return;
        }

        if ($this->hasScalarParent($translations, $segments)) {
            $this->errors[] = "Cannot create translation [{$key}] because a parent is a scalar; manual migration required.";

            return;
        }
        $this->arraySet($translations, $segments, $value);
        $this->saveTranslations($path, $translations);
    }

    /**
     * @param array<int,string> $segments
     */
    private function generatedTranslationValueForKey(string $key, array $segments, bool $generate = true): mixed
    {
        $path = $this->languagePathForKey($key, self::DEFAULT_LOCALE);
        $relative = $path === null ? '' : str_replace('\\', '/', Str::after($path, base_path() . DIRECTORY_SEPARATOR));
        $reviewed = $this->reviewedCatalogue()[$relative] ?? null;

        $value = is_array($reviewed) ? $this->arrayGet($reviewed, $segments) : null;

        if ($value === null && $generate && ((bool) $this->option('generate') || (bool) $this->option('fix-literals'))) {
            $value = $this->readableMissingValue($segments);
            $this->registerAutomaticValue($key, $value);
        }

        return $value;
    }

    /** @return array<string,mixed> */
    private function flattenTranslationLeaves(array $translations, string $prefix = ''): array
    {
        $flat = [];

        foreach ($translations as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;

            if (is_array($value)) {
                $flat += $this->flattenTranslationLeaves($value, $path);

                continue;
            }
            $flat[$path] = $value;
        }

        return $flat;
    }

    private function isEnglishPublishedVendorLanguageFile(string $path): bool
    {
        $normalized = str_replace('\\', '/', $path);

        return preg_match('#/lang/vendor/[^/]+/en/[^/]+\.php$#', $normalized) === 1;
    }

    private function validateModifiedSourceSyntax(): void
    {
        // Files have not been committed yet: lint staged source, not stale disk.
        foreach ($this->plannedWrites as $path => $content) {
            if (! Str::endsWith($path, '.php') || Str::endsWith($path, '.blade.php')) {
                continue;
            }

            $temporary = tempnam(sys_get_temp_dir(), 'insure360_staged_lint_');

            if ($temporary === false) {
                $this->errors[] = "Unable to verify staged source [{$path}].";

                continue;
            }

            try {
                file_put_contents($temporary, $content);
                $process = new Process([PHP_BINARY, '-l', $temporary]);
                $process->setTimeout(20);
                $process->run();

                if (! $process->isSuccessful()) {
                    $errorOutput = $process->getErrorOutput();
                    $this->errors[] = "Staged PHP syntax error [{$path}]: " . trim($errorOutput ? $errorOutput : $process->getOutput());
                }
            } finally {
                try {
                    if (is_file($temporary) && ! unlink($temporary)) {
                        $this->errors[] = 'Unable to delete a temporary PHP lint file.';
                    }
                } catch (Throwable) {
                    $this->errors[] = 'Unable to delete a temporary PHP lint file.';
                }
            }
        }
    }

    private function validateLanguageFileSyntax(): void
    {
        foreach ($this->languageFiles() as $file) {
            $process = new Process([
                PHP_BINARY,
                '-l',
                $file->getRealPath(),
            ]);
            $process->run();

            if (! $process->isSuccessful()) {
                $errorOutput = $process->getErrorOutput();
                $this->errors[] = "PHP syntax error in {$file->getRealPath()}: " . trim($errorOutput ? $errorOutput : $process->getOutput());

                continue;
            }

            $this->loadTranslations($file->getRealPath());
        }
    }

    private function validateDuplicateKeys(): void
    {
        foreach ($this->languageFiles() as $file) {
            $content = $this->readFile($file->getRealPath());
            $duplicates = $this->duplicateArrayPaths($content);

            foreach ($duplicates as $duplicate) {
                $this->errors[] = "Duplicate translation key [{$duplicate}] in {$file->getRealPath()}.";
            }
        }
    }

    /** @return array<int,string> */
    private function duplicateArrayPaths(string $content): array
    {
        $tokens = token_get_all($content);
        $stack = [[]];
        $seen = [[]];
        $duplicates = [];
        $pendingKey = null;
        $expectArrow = false;

        foreach ($tokens as $token) {
            if (is_array($token)) {
                [$id, $text] = $token;

                if ($id === T_CONSTANT_ENCAPSED_STRING) {
                    $pendingKey = stripcslashes(substr($text, 1, -1));
                    $expectArrow = true;

                    continue;
                }

                if ($id === T_DOUBLE_ARROW && $expectArrow && $pendingKey !== null) {
                    $level = array_key_last($seen);
                    $path = implode('.', [
                        ...$stack[$level],
                        $pendingKey,
                    ]);

                    if (isset($seen[$level][$pendingKey])) {
                        $duplicates[] = $path;
                    }
                    $seen[$level][$pendingKey] = true;
                    $stack[$level]['__pending'] = $pendingKey;
                    $expectArrow = false;

                    continue;
                }

                if (! in_array($id, [
                    T_WHITESPACE,
                    T_COMMENT,
                    T_DOC_COMMENT,
                ], true)) {
                    $pendingKey = null;
                    $expectArrow = false;
                }

                continue;
            }

            if ($token === '[') {
                $parentLevel = array_key_last($stack);
                $parent = $stack[$parentLevel];
                $path = array_values(array_filter($parent, fn ($value, $key): bool => $key !== '__pending', ARRAY_FILTER_USE_BOTH));

                if (isset($parent['__pending'])) {
                    $path[] = $parent['__pending'];
                    unset($stack[$parentLevel]['__pending']);
                }
                $stack[] = $path;
                $seen[] = [];

                continue;
            }

            if ($token === ']') {
                if (count($stack) > 1) {
                    array_pop($stack);
                    array_pop($seen);
                }

                continue;
            }

            if (! ctype_space($token) && $token !== ',' && $token !== ';' && $token !== '=') {
                $pendingKey = null;
                $expectArrow = false;
            }
        }

        return array_values(array_unique($duplicates));
    }

    private function validatePendingTranslationValues(): void
    {
        foreach ($this->languageFiles() as $file) {
            $path = $file->getRealPath();
            if ($this->isVendorLanguagePath($path)) {
                continue;
            }
            foreach ($this->flattenTranslationLeaves($this->loadTranslations($path)) as $key => $value) {
                if (! is_string($value)) {
                    continue;
                }
                $qualified = $this->qualifiedKey($this->moduleFromPath($path), pathinfo($path, PATHINFO_FILENAME) . '.' . $key);
                if (trim($value) === '' || $value === $qualified || preg_match('/^(?:\[(?:TODO|FIXME|TBD|UNTRANSLATED|TRANSLATION_PENDING)\](?:\s.*)?|(?:TODO|FIXME|TBD|UNTRANSLATED|TRANSLATION_PENDING)(?:\s*:\s*.*)?|__TRANSLATE__)$/iD', trim($value))) {
                    $this->errors[] = "Pending or untranslated value [{$qualified}] in {$path}.";
                }
            }
        }
    }

    private function validateTranslationReferences(): void
    {
        $originalLocale = app()->getLocale();

        try {
            foreach ($this->collectTranslationReferences() as $reference) {
                $references = $reference['dynamic'] ? $this->expandDynamicTranslationReference($reference) : [$reference];

                if ($references === []) {
                    if ($this->shouldIgnoreUnexpandableDynamicReference($reference)) {
                        continue;
                    }
                    $this->errors[] = "Dynamic translation expression could not be expanded: {$reference['key']} ({$reference['path']}:{$reference['line']}).";

                    continue;
                }

                foreach ($references as $expandedReference) {
                    foreach ($this->locales() as $locale) {
                        app()->setLocale($locale);
                        $this->validateSingleReference($expandedReference, $locale);
                    }
                }
            }
        } finally {
            app()->setLocale($originalLocale);
        }
    }

    /** @param array{key:string,function:string,path:string,line:int,dynamic:bool} $reference */
    private function shouldIgnoreUnexpandableDynamicReference(array $reference): bool
    {
        if (! Str::startsWith($reference['key'], '@dynamic:')) {
            return false;
        }

        return $this->isReviewedExclusion($reference['path'], trim(Str::after($reference['key'], '@dynamic:')));
    }

    private function isReviewedExclusion(string $path, string $expression): bool
    {
        $relative = str_replace('\\', '/', Str::after($path, base_path() . DIRECTORY_SEPARATOR));
        $reason = ReviewedTranslations::exclusions()[$relative][$expression] ?? null;

        if ($reason === null) {
            return false;
        }

        if (! is_string($reason) || trim($reason) === '') {
            $this->errors[] = "Translation exclusion [{$relative}:{$expression}] requires a review reason.";

            return false;
        }
        $this->usedExclusions[$relative . ':' . $expression] = $reason;

        return true;
    }

    /**
     * Expand finite dynamic translation expressions into concrete keys.
     *
     * Supported examples include enum `{$this->value}` keys, concatenated
     * dashboard module/route keys, and local finite variables such as `$type`.
     *
     * @param array{key:string,function:string,path:string,line:int,dynamic:bool} $reference
     * @return array<int, array{key:string,function:string,path:string,line:int,dynamic:bool}>
     */
    private function expandDynamicTranslationReference(array $reference): array
    {
        if (Str::startsWith($reference['key'], '@dynamic:')) {
            $relative = ltrim(str_replace('\\', '/', Str::after($reference['path'], rtrim(base_path(), '/\\') . DIRECTORY_SEPARATOR)), '/');
            $expression = trim(Str::after($reference['key'], '@dynamic:'));
            $inferred = $this->resolveDynamicTranslationExpression($expression, $reference['path'], $reference['line']);

            if ($inferred !== []) {
                return array_map(static fn (string $key): array => [
                    ...$reference,
                    'key' => $key,
                    'dynamic' => false,
                ], $inferred);
            }
            $reviewed = ($this->dynamicReviewReferences ??= ReviewedTranslations::dynamicReferences())[$relative][$expression] ?? null;

            if (is_array($reviewed)) {
                return array_map(static fn (string $key): array => [
                    ...$reference,
                    'key' => $key,
                    'dynamic' => false,
                ], $reviewed);
            }
        }

        if (Str::contains($reference['key'], '{$this->value}')) {
            return $this->expandEnumDynamicReference($reference);
        }

        if (preg_match_all('/\{\$(?<variable>[A-Za-z_][A-Za-z0-9_]*)\}/', $reference['key'], $matches)) {
            $keys = [$reference['key']];

            foreach (array_values(array_unique($matches['variable'])) as $variable) {
                $values = $this->inferFiniteVariableValues($reference['path'], $variable, $reference['line']);

                if ($values === []) {
                    return [];
                }
                $expanded = [];

                foreach ($keys as $key) {
                    foreach ($values as $value) {
                        $expanded[] = str_replace('{$' . $variable . '}', $value, $key);
                    }
                }
                $keys = $expanded;
            }

            return array_map(fn (string $key): array => [
                ...$reference,
                'key' => $key,
                'dynamic' => false,
            ], array_values(array_unique($keys)));
        }

        if (! Str::startsWith($reference['key'], '@dynamic:')) {
            return [];
        }
        $expression = Str::after($reference['key'], '@dynamic:');
        $keys = $this->resolveDynamicTranslationExpression($expression, $reference['path'], $reference['line']);

        return array_map(fn (string $key): array => [
            ...$reference,
            'key' => $key,
            'dynamic' => false,
        ], $keys);
    }

    /**
     * @param array{key:string,function:string,path:string,line:int,dynamic:bool} $reference
     * @return array<int, array{key:string,function:string,path:string,line:int,dynamic:bool}>
     */
    private function expandEnumDynamicReference(array $reference): array
    {
        return array_map(static fn (string $value): array => [
            ...$reference,
            'key' => str_replace('{$this->value}', $value, $reference['key']),
            'dynamic' => false,
        ], $this->enumCaseValuesFromPath($reference['path']));
    }

    /** @return array<int,string> */
    private function resolveDynamicTranslationExpression(string $expression, string $path, ?int $line = null): array
    {
        $expression = trim($expression);

        if (preg_match('/^static::\$(?<property>[A-Za-z_][A-Za-z0-9_]*)$/', $expression, $matches)) {
            return $this->inheritedStaticPropertyValues($path, $matches['property']);
        }
        $parts = $this->splitTopLevelConcatenation($expression);

        if ($parts === []) {
            return [];
        }
        $combinations = [''];

        foreach ($parts as $part) {
            $values = $this->resolveDynamicExpressionPart(trim($part), $path, $line);

            if ($values === []) {
                return [];
            }
            $next = [];

            foreach ($combinations as $prefix) {
                foreach ($values as $value) {
                    $next[] = $prefix . $value;
                }
            }
            $combinations = $next;
        }

        return array_values(array_unique($combinations));
    }

    /** @return array<int,string> */
    private function resolveDynamicExpressionPart(string $part, string $path, ?int $line = null): array
    {
        $literal = $this->literalValue($part);

        if ($literal !== null) {
            return [$literal];
        }

        if (str_contains($part, '?') || str_starts_with($part, 'match')) {
            try {
                $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse('<?php return ' . $part . ';');
                $node = $nodes[0]->expr ?? null;
                $branches = match (true) {
                    $node instanceof Ternary && $node->if !== null => [$node->if, $node->else],
                    $node instanceof Match_ => array_map(static fn ($arm): Node => $arm->body, $node->arms),
                    default => [],
                };
                $values = [];

                foreach ($branches as $branch) {
                    $resolved = $this->resolveDynamicTranslationExpression((new Standard)->prettyPrintExpr($branch), $path, $line);

                    if ($resolved === []) {
                        return [];
                    }
                    $values = [...$values, ...$resolved];
                }

                if ($branches !== []) {
                    return array_values(array_unique($values));
                }
            } catch (Error) {
                return [];
            }
        }

        if ($part === '$this->value') {
            return $this->enumCaseValuesFromPath($path);
        }

        if (preg_match('/^static::(?<method>[A-Za-z_][A-Za-z0-9_]*)\(\)$/', $part, $matches)) {
            return $this->inheritedStaticMethodValues($path, $matches['method']);
        }

        if (preg_match('/^str\(static::(?<method>[A-Za-z_][A-Za-z0-9_]*)\(\)\)->slug\(\s*([\'\"])(?<separator>[^\'\"]*)\2\s*\)$/', $part, $matches)) {
            return array_values(array_unique(array_map(fn (string $value): string => Str::slug($value, $matches['separator']), $this->inheritedStaticMethodValues($path, $matches['method']))));
        }

        if (preg_match('/^Str::slug\(\s*\$(?<variable>[A-Za-z_][A-Za-z0-9_]*)->(?<method>[A-Za-z_][A-Za-z0-9_]*)\(\)\s*,\s*([\'\"])(?<separator>[^\'\"]*)\3\s*\)$/', $part, $matches)) {
            return $this->enumIterationMethodValues($path, $matches['variable'], $matches['method'], $matches['separator']);
        }

        if (preg_match('/^\$(?<variable>[A-Za-z_][A-Za-z0-9_]*)$/', $part, $matches)) {
            return $this->inferFiniteVariableValues($path, $matches['variable'], $line);
        }

        return [];
    }

    /** @return array<int,string> */
    private function enumCaseValuesFromPath(string $path): array
    {
        try {
            $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse($this->readFile($path)) ?? [];
            $enums = (new NodeFinder)->findInstanceOf($nodes, Enum_::class);

            if (count($enums) !== 1) {
                return [];
            }
            $values = [];

            foreach ($enums[0]->stmts as $case) {
                if (! $case instanceof EnumCase) {
                    continue;
                }

                if ($case->expr === null) {
                    $values[] = $case->name->toString();
                } elseif ($case->expr instanceof String_ || $case->expr instanceof Int_) {
                    $values[] = (string) $case->expr->value;
                } else {
                    $this->errors[] = "Enum value in [{$path}] requires manual resolution; no cases will be guessed.";

                    return [];
                }
            }

            return array_values(array_unique($values));
        } catch (Throwable $exception) {
            $this->errors[] = "Cannot inspect enum [{$path}]: {$exception->getMessage()}";

            return [];
        }
    }

    /** @return array<int,string> */
    private function inheritedStaticMethodValues(string $path, string $method): array
    {
        $values = [];

        foreach ($this->classHierarchySourceContents($path) as $content) {
            if (! preg_match('/function\s+' . preg_quote($method, '/') . '\s*\([^)]*\)\s*(?::\s*[^\{]+)?\{(?<body>.*?)\n\s*\}/s', $content, $methodMatch)) {
                continue;
            }

            if (preg_match('/return\s*([\'\"])(?<value>[^\'\"]+)\1\s*;/', $methodMatch['body'], $returnMatch)) {
                $values[] = $returnMatch['value'];
            }
        }

        return array_values(array_unique($values));
    }

    /** @return array<int,string> */
    private function inheritedStaticPropertyValues(string $path, string $property): array
    {
        $values = [];

        foreach ($this->classHierarchySourceContents($path) as $content) {
            if (preg_match_all('/(?:public|protected|private)\s+static\s+[^$;=]+\$' . preg_quote($property, '/') . '\s*=\s*([\'\"])(?<value>[^\'\"]+)\1\s*;/', $content, $matches)) {
                $values = [
                    ...$values,
                    ...$matches['value'],
                ];
            }
        }

        return array_values(array_unique($values));
    }

    /** @return array<int,string> */
    private function classHierarchySourceContents(string $path): array
    {
        if (isset($this->classHierarchySourceContentsCache[$path])) {
            return $this->classHierarchySourceContentsCache[$path];
        }

        if (! File::exists($path)) {
            return [];
        }
        $baseContent = $this->readFile($path);
        $baseClass = $this->classNameFromSource($baseContent);
        $contents = [$baseContent];

        if ($baseClass === null) {
            return $this->classHierarchySourceContentsCache[$path] = $contents;
        }
        $descendants = [ltrim($baseClass, '\\') => true];
        $candidates = [];

        foreach ($this->sourceFiles() as $file) {
            $candidatePath = $file->getRealPath();

            if ($candidatePath === $path || Str::endsWith($candidatePath, '.blade.php')) {
                continue;
            }
            $content = $this->readFile($candidatePath);
            $class = $this->classNameFromSource($content);

            if ($class === null || ! preg_match('/\b(?:final\s+|abstract\s+|readonly\s+)*class\s+[A-Za-z_][A-Za-z0-9_]*\s+extends\s+(?<parent>[A-Za-z_\\\\][A-Za-z0-9_\\\\]*)/', $content, $match)) {
                continue;
            }
            $candidates[] = [
                'class' => ltrim($class, '\\'),
                'parent' => ltrim((string) $this->resolveClassNameFromSource($content, $match['parent']), '\\'),
                'content' => $content,
            ];
        }

        do {
            $added = false;

            foreach ($candidates as $candidate) {
                if (isset($descendants[$candidate['class']]) || ! isset($descendants[$candidate['parent']])) {
                    continue;
                }
                $descendants[$candidate['class']] = true;
                $contents[] = $candidate['content'];
                $added = true;
            }
        } while ($added);

        return $this->classHierarchySourceContentsCache[$path] = $contents;
    }

    private function classNameFromSource(string $content): ?string
    {
        if (! preg_match('/namespace\s+(?<namespace>[^;]+);/', $content, $namespaceMatch)) {
            return null;
        }

        if (! preg_match('/(?:abstract\s+)?class\s+(?<class>[A-Za-z_][A-Za-z0-9_]*)\b/', $content, $classMatch)) {
            return null;
        }

        return trim($namespaceMatch['namespace']) . '\\' . $classMatch['class'];
    }

    /** @return array<int,string> */
    private function inferFiniteVariableValues(string $path, string $variable, ?int $line = null): array
    {
        if ($line === null) {
            return [];
        }

        if (Str::endsWith($path, '.blade.php')) {
            $source = $this->readFile($path);
            preg_match_all('/@foreach\s*\((\[[^\]]*\])\s+as\s+(?:\$(\w+)\s*=>\s*)?\$(\w+)\s*\)/s', $source, $loops, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach (array_reverse($loops) as $loop) {
                $startLine = substr_count(substr($source, 0, $loop[0][1]), "\n") + 1;
                $end = strpos($source, '@endforeach', $loop[0][1]);
                $endLine = $end === false ? PHP_INT_MAX : substr_count(substr($source, 0, $end), "\n") + 1;
                $keyVariable = $loop[2][0];
                $valueVariable = $loop[3][0];

                if ($line < $startLine || $line > $endLine || ! in_array($variable, [$keyVariable, $valueVariable], true)) {
                    continue;
                }
                $values = app(PhpLanguageFiles::class)->parse('<?php return ' . $loop[1][0] . ';');
                $values = $variable === $keyVariable ? array_keys($values) : array_values($values);

                return array_filter($values, static fn ($value): bool => ! is_string($value) && ! is_numeric($value)) === [] ? array_map('strval', $values) : [];
            }

            return [];
        }

        try {
            $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse($this->readFile($path)) ?? [];

            foreach ((new NodeFinder)->findInstanceOf($nodes, Foreach_::class) as $loop) {
                if ($line < $loop->getStartLine() || $line > $loop->getEndLine() || ! $loop->expr instanceof Array_) {
                    continue;
                }
                $useKeys = $loop->keyVar instanceof Variable && $loop->keyVar->name === $variable;
                $useValues = $loop->valueVar instanceof Variable && $loop->valueVar->name === $variable;

                if (! $useKeys && ! $useValues) {
                    continue;
                }
                $values = [];

                foreach ($loop->expr->items as $index => $item) {
                    if ($item->unpack) {
                        return [];
                    }
                    $value = $useKeys ? $item->key : $item->value;

                    if ($useKeys && $value === null) {
                        $values[] = (string) $index;
                    } elseif ($value instanceof String_ || $value instanceof Int_) {
                        $values[] = (string) $value->value;
                    } else {
                        return [];
                    }
                }

                return array_values(array_unique($values));
            }
        } catch (Throwable $exception) {
            $this->errors[] = "Cannot inspect dynamic variable in [{$path}]: {$exception->getMessage()}";
        }

        return [];
    }

    private function resolveClassNameFromSource(string $content, string $name): ?string
    {
        $context = new TranslationSourceContext($content);

        foreach ((new NodeFinder)->findInstanceOf($context->nodes, Name::class) as $node) {
            if ($node->toString() === ltrim($name, '\\')) {
                return $context->name($node, $node);
            }
        }

        return null;
    }

    /** @return array<int,string> */
    private function enumIterationMethodValues(string $path, string $variable, string $method, string $separator = '_'): array
    {
        if (! File::exists($path)) {
            return [];
        }
        $context = new TranslationSourceContext($this->readFile($path));
        $enumClass = null;
        foreach ((new NodeFinder)->findInstanceOf($context->nodes, Foreach_::class) as $loop) {
            if (! $loop->valueVar instanceof Variable || $loop->valueVar->name !== $variable
                || ! $loop->expr instanceof StaticCall || ! $loop->expr->class instanceof Name
                || ! $loop->expr->name instanceof Identifier || $loop->expr->name->toString() !== 'cases') {
                continue;
            }
            $enumClass = $context->name($loop->expr->class, $loop->expr);
            break;
        }
        if ($enumClass === null) {
            return [];
        }

        try {
            if (! enum_exists($enumClass)) {
                return [];
            }
        } catch (Throwable $exception) {
            $this->warnings[] = "Cannot load enum [{$enumClass}]: {$exception->getMessage()}";

            return [];
        }

        try {
            $reflection = new ReflectionClass($enumClass);

            if (! $reflection->implementsInterface(UnitEnum::class)) {
                return [];
            }
        } catch (ReflectionException) {
            return [];
        }
        $values = [];

        foreach ($enumClass::cases() as $case) {
            $resolved = null;

            if (method_exists($case, $method)) {
                try {
                    $resolved = $case->{$method}();
                } catch (Throwable) {
                    $resolved = null;
                }
            }

            if (! is_string($resolved)) {
                $resolved = property_exists($case, 'value') ? (string) $case->value : $case->name;
            }
            $values[] = Str::slug((string) $resolved, $separator);
        }

        return array_values(array_unique(array_filter($values, static fn (string $value): bool => $value !== '')));
    }

    /** @return array<int,string> */
    private function splitTopLevelConcatenation(string $expression): array
    {
        $parts = [];
        $start = 0;
        $depth = 0;
        $quote = null;
        $escaped = false;
        $length = strlen($expression);

        for ($index = 0; $index < $length; $index++) {
            $character = $expression[$index];

            if ($quote !== null) {
                if ($escaped) {
                    $escaped = false;

                    continue;
                }

                if ($character === '\\') {
                    $escaped = true;

                    continue;
                }

                if ($character === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($character === "'" || $character === '"') {
                $quote = $character;

                continue;
            }

            if ($character === '(' || $character === '[' || $character === '{') {
                $depth++;

                continue;
            }

            if ($character === ')' || $character === ']' || $character === '}') {
                $depth--;

                continue;
            }

            if ($character === '.' && $depth === 0) {
                $parts[] = trim(substr($expression, $start, $index - $start));
                $start = $index + 1;
            }
        }
        $parts[] = trim(substr($expression, $start));

        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    /** @param array{key:string,function:string,path:string,line:int,dynamic:bool} $reference */
    private function isArrayReference(array $reference): bool
    {
        if (! in_array($reference['function'], ['trans', 'Lang::get'], true)) {
            return false;
        }
        $relative = str_replace('\\', '/', Str::after($reference['path'], base_path() . DIRECTORY_SEPARATOR));

        return isset(ReviewedTranslations::arrayReferences()[$relative][$reference['key']]);
    }

    private function validateSingleReference(array $reference, string $locale): void
    {
        $key = $reference['key'];

        if (! $this->isManagedTranslationKey($key)) {
            return;
        }
        $raw = $this->translationValueFromFile($key, $locale);

        if ($raw === null) {
            $this->errors[] = "Missing translation [{$key}] for locale [{$locale}] at {$reference['path']}:{$reference['line']}.";

            return;
        }

        if (is_array($raw)) {
            if (! $this->isArrayReference($reference)) {
                $this->errors[] = "Translation [{$key}] returns an array for locale [{$locale}] at {$reference['path']}:{$reference['line']}.";
            } elseif ((bool) $this->option('runtime')) {
                $translator = clone app('translator');

                if (! is_array($translator->get($key, [], $locale))) {
                    $this->errors[] = "Runtime dictionary [{$key}] did not resolve to an array at {$reference['path']}:{$reference['line']}.";
                }
            }

            return;
        }

        if (! is_string($raw) && ! is_numeric($raw)) {
            $this->errors[] = "Translation [{$key}] does not resolve to a scalar string for locale [{$locale}].";

            return;
        }
        // By default validate directly from the language file. No translator
        // container binding, module provider boot, or class autoload is needed.
        $replacements = $this->dummyReplacements((string) $raw);

        if (! (bool) $this->option('runtime')) {
            return;
        }

        if (! app()->bound('translator')) {
            $this->errors[] = 'Runtime validation requires Laravel translator binding; run without --runtime for static validation.';

            return;
        }

        $translator = clone app('translator');

        try {
            $this->registerTranslationNamespaceForKey($key, $locale);
            $path = $this->languagePathForKey($key, $locale);

            if ($path !== null && isset($this->plannedTranslations[$path])) {
                [$namespace, $remainder] = $this->splitQualifiedKey($key);
                $translator->load($namespace ?? '*', explode('.', $remainder, 2)[0], $locale);
                $translator->addLines([$remainder => $raw], $locale, $namespace ?? '*');
            }
            $resolved = in_array($reference['function'], ['trans_choice', 'Lang::choice'], true)
                ? $translator->choice($key, 2, ['count' => 2, ...$replacements], $locale)
                : $translator->get($key, $replacements, $locale);

            if ($resolved === $key) {
                $this->errors[] = "Runtime translation [{$key}] returned its raw key for locale [{$locale}] at {$reference['path']}:{$reference['line']}.";
            }

            if (! is_string($resolved)) {
                $this->errors[] = "Resolved translation [{$key}] is not a string for locale [{$locale}].";
            }

            if (in_array($reference['function'], ['trans_choice', 'Lang::choice'], true)) {
                foreach ([0, 1, 2, 5] as $count) {
                    $translator->choice($key, $count, ['count' => $count, ...$replacements], $locale);
                }
            }
        } catch (Throwable $exception) {
            $this->errors[] = "Runtime validation failed for [{$key}] locale [{$locale}]: {$exception->getMessage()}";
        }
    }

    private function translationValueFromFile(string $key, string $locale): mixed
    {
        $path = $this->languagePathForKey($key, $locale);

        if ($path === null || ! $this->fileExists($path)) {
            return null;
        }
        $translations = $this->loadTranslations($path);
        $segments = $this->keySegmentsWithinFile($key);

        return $segments === [] ? null : $this->arrayGet($translations, $segments);
    }

    private function registerTranslationNamespaceForKey(string $key, string $locale): void
    {
        [$module] = $this->splitQualifiedKey($key);

        if ($module === null) {
            return;
        }
        $path = $this->languagePathForKey($key, $locale);

        if ($path === null) {
            return;
        }
        /*
         * Module translations resolve from Modules/{Module}/lang/{locale}/file.php.
         * Published vendor translations resolve from lang/vendor/{namespace}/{locale}/file.php.
         * In both cases, dirname(dirname($path)) is the namespace root containing locale folders.
         */
        $langPath = dirname($path, 2);

        // Loader owns namespace paths; adding it through the translator binding
        // was the source of `Target class [translator] does not exist`.
        if (app()->bound('translation.loader')) {
            app('translation.loader')->addNamespace($module, $langPath);
        }
    }

    /** @return array<string,string|int> */
    private function dummyReplacements(string $value): array
    {
        preg_match_all('/:([A-Za-z_][A-Za-z0-9_]*)/', $value, $matches);
        $replacements = [];

        foreach (array_unique($matches[1]) as $placeholder) {
            $replacements[$placeholder] = self::DUMMY_VALUES[$placeholder] ?? (Str::contains($placeholder, 'count') ? 2 : 'Example ' . Str::headline($placeholder));
        }

        return $replacements;
    }

    private function scanUnresolvedUserFacingLiterals(): void
    {
        foreach ($this->sourceFiles() as $file) {
            $path = $file->getRealPath();
            $content = $this->readFile($path);

            if (Str::contains($content, $this->ignoreComment)) {
                continue;
            }

            if (! $this->requiresLiteralTranslations($path)) {
                continue;
            }

            foreach (Str::endsWith($path, '.blade.php') ? $this->bladeLiteralCalls($content) : $this->runtimeLiteralCalls($content) as $call) {
                if ($this->isReviewedExclusion($path, 'literal:' . $call['value'])) {
                    continue;
                }
                $this->warnings[] = "Unresolved user-facing literal [{$call['value']}] in {$path}:{$call['line']}.";
            }
        }
    }

    private function requiresLiteralTranslations(string $path): bool
    {
        return ! preg_match('#/(?:Exports|Exporters)/#i', str_replace('\\', '/', $path));
    }

    private function shouldTranslateLiteral(string $value): bool
    {
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($value === '' || in_array($value, self::TECHNICAL_LITERALS, true) || $this->isFormatExample($value) || filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (Str::startsWith($value, [
            'http://',
            'https://',
            '/',
            '.',
            '#',
        ]) || preg_match('/^[a-z0-9_.-]+\/[a-z0-9.+-]+$/i', $value) || preg_match('/^\.[a-z0-9]{1,8}$/i', $value) || preg_match('/^[a-z0-9_-]+::[a-z0-9_.-]+$/i', $value) || preg_match('/^(heroicon|ri)-[a-z0-9-]+$/i', $value)) {
            return false;
        }

        return preg_match('/\p{L}/u', $value) === 1;
    }

    private function isFormatExample(string $value): bool
    {
        return preg_match('/^\d{1,2}:\d{2}(?::\d{2})?\s*(?:am|pm)?$/i', trim($value)) === 1
            || preg_match('/^\d{1,2}\s+(?:jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:tember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)\s+\d{2,4}(?:\s+\d{1,2}:\d{2}(?::\d{2})?\s*(?:am|pm)?)?$/i', trim($value)) === 1
            || preg_match('/^\d{1,4}[\/.\-]\d{1,2}[\/.\-]\d{1,4}(?:\s+\d{1,2}:\d{2}(?::\d{2})?\s*(?:am|pm)?)?$/i', trim($value)) === 1;
    }

    private function qualifiedKey(?string $module, string $key): string
    {
        return $module === null ? $key : $this->namespaceForModule($module) . '::' . $key;
    }

    private function namespaceForModule(string $module): string
    {
        $aliases = array_change_key_case(array_flip(config('developer_tools.translation_namespaces', [])), CASE_LOWER);

        return Str::lower($aliases[Str::lower($module)] ?? $module);
    }

    private function moduleFromPath(string $path): ?string
    {
        $normalized = str_replace('\\', '/', $path);

        if (preg_match('#/Modules/([^/]+)/#', $normalized, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /** @return array<int,string> */
    private function locales(): array
    {
        $configured = config('laravellocalization.supportedLocales');

        if (is_array($configured) && $configured !== []) {
            return array_keys($configured);
        }
        $locales = [];
        $baseLang = base_path('lang');

        if (File::exists($baseLang)) {
            foreach (File::directories($baseLang) as $directory) {
                $locale = basename($directory);

                if (strcasecmp($locale, 'vendor') === 0) {
                    continue;
                }
                $locales[] = $locale;
            }
        }

        if ($locales === []) {
            $locales[] = self::DEFAULT_LOCALE;
        }

        return array_values(array_unique($locales));
    }

    /** @return array<int,SplFileInfo> */
    private function sourceFiles(): array
    {
        if ($this->sourceFilesCache !== null) {
            return $this->sourceFilesCache;
        }

        $discovery = app(SourceDiscovery::class);
        $files = [];

        $roots = [app_path(), resource_path('views')];

        foreach ($discovery->modules() as $modulePath) {
            $roots[] = $modulePath . '/app';
            $roots[] = $modulePath . '/resources/views';
        }

        foreach ($discovery->files($roots) as $file) {
            $path = str_replace('\\', '/', $file->getRealPath());

            if ($path === __FILE__ || ! $this->isSourceFile($path)) {
                continue;
            }

            if (! $this->shouldIgnorePath($path)) {
                $files[] = $file;
            }
        }

        return $this->sourceFilesCache = $files;
    }

    /** @return array<int,SplFileInfo> */
    private function languageFiles(): array
    {
        $files = [];
        $roots = [base_path('lang')];

        foreach (app(SourceDiscovery::class)->modules() as $modulePath) {
            $roots[] = $modulePath . '/lang';
        }

        foreach ($roots as $root) {
            if (! File::exists($root)) {
                continue;
            }

            foreach (File::allFiles($root) as $file) {
                $path = str_replace('\\', '/', $file->getRealPath());

                if (! Str::endsWith($path, '.php')) {
                    continue;
                }

                if ($this->isVendorLanguagePath($path)) {
                    if ($this->shouldSkipVendorTranslations() || ! $this->isEnglishPublishedVendorLanguageFile($path)) {
                        continue;
                    }
                    $files[] = $file;

                    continue;
                }

                if (! in_array(pathinfo($path, PATHINFO_FILENAME), self::MANAGED_TRANSLATION_FILES, true)) {
                    continue;
                }
                $files[] = $file;
            }
        }

        return $files;
    }

    private function isSourceFile(string $path): bool
    {
        $normalized = str_replace('\\', '/', $path);

        if (! Str::endsWith($normalized, '.php')) {
            return false;
        }

        // Fixtures/tests and executable configuration are not UI source.
        // Include providers, jobs, policies and notifications for *reference*
        // discovery, but fixSourceFile() rewrites only Filament UI/Blade.
        return ! preg_match('#/(?:tests?|vendor|node_modules|database|config|bootstrap|storage)/#i', $normalized);
    }

    private function shouldIgnorePath(string $path): bool
    {
        $normalized = '/' . ltrim(str_replace('\\', '/', $path), '/');

        foreach ($this->ignoredPathFragments as $fragment) {
            if (Str::contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    private function shouldSkipVendorTranslations(): bool
    {
        return (bool) $this->option('vendor');
    }

    private function isVendorLanguagePath(string $path): bool
    {
        return Str::contains(str_replace('\\', '/', $path), '/lang/vendor/');
    }

    private function isManagedTranslationKey(string $key): bool
    {
        [, $remainder] = $this->splitQualifiedKey($key);

        if (! Str::contains($remainder, '.')) {
            return false;
        }
        [$file] = explode('.', $remainder, 2);

        return in_array($file, self::MANAGED_TRANSLATION_FILES, true);
    }

    private function languagePathForKey(string $key, string $locale): ?string
    {
        [$module, $remainder] = $this->splitQualifiedKey($key);

        if (! Str::contains($remainder, '.')) {
            return null;
        }
        [$file] = explode('.', $remainder, 2);

        if ($module === null) {
            return base_path("lang/{$locale}/{$file}.php");
        }
        $module = Str::lower($module);
        $directory = app(SourceDiscovery::class)->moduleDirectory($module, config('developer_tools.translation_namespaces', []));

        if ($directory) {
            return $directory . "/lang/{$locale}/{$file}.php";
        }
        $vendorPath = base_path("lang/vendor/{$module}/{$locale}/{$file}.php");

        if (File::exists($vendorPath)) {
            return $vendorPath;
        }

        /*
         * Resolve the real module directory before consulting the module
         * registry. Namespace aliases are lower-case (incore, inhealth, ...),
         * while directory/module names may contain internal capitals (InCore,
         * InHealth). A case-insensitive filesystem lookup is deterministic and
         * avoids StudlyCase turning InCore into Incore.
         */
        foreach (app(SourceDiscovery::class)->modules() as $modulePath) {
            if (strcasecmp(basename($modulePath), $module) === 0) {
                return $modulePath . "/lang/{$locale}/{$file}.php";
            }
        }

        // Unknown namespace: do not boot the modules registry during a static
        // translation pass. Unknown third-party keys remain untouched.
        return null;
    }

    private function splitQualifiedKey(string $key): array
    {
        if (! Str::contains($key, '::')) {
            return [
                null,
                $key,
            ];
        }
        [$module, $remainder] = explode('::', $key, 2);

        return [
            $module,
            $remainder,
        ];
    }

    /** @return array<int,string> */
    private function keySegmentsWithinFile(string $key): array
    {
        [, $remainder] = $this->splitQualifiedKey($key);

        if (! Str::contains($remainder, '.')) {
            return [];
        }
        [, $nested] = explode('.', $remainder, 2);

        return explode('.', $nested);
    }

    private function fileExists(string $path): bool
    {
        return array_key_exists($path, $this->plannedWrites) || File::exists($path);
    }

    private function readFile(string $path): string
    {
        return $this->plannedWrites[$path] ?? File::get($path);
    }

    /** @return array<string,mixed> */
    private function loadTranslations(string $path): array
    {
        if (isset($this->plannedTranslations[$path])) {
            return $this->plannedTranslations[$path];
        }

        if (isset($this->translationCache[$path])) {
            return $this->translationCache[$path];
        }

        try {
            return $this->translationCache[$path] = app(PhpLanguageFiles::class)->load($path);
        } catch (Throwable $exception) {
            $this->errors[] = "Cannot read language file [{$path}]: {$exception->getMessage()}";

            return [];
        }
    }

    /** @param array<string,mixed> $translations */
    private function saveTranslations(string $path, array $translations): void
    {
        if ($this->isVendorLanguagePath($path)) {
            $this->warnings[] = "Published vendor translation [{$path}] is read-only; correct application references or review the package override manually.";

            return;
        }

        $this->plannedTranslations[$path] = $translations;
        $this->translationCache[$path] = $translations;
        $content = app(PhpLanguageFiles::class)->render($translations);
        $this->writeFile($path, $content);
    }

    private function writeFile(string $path, string $content): void
    {
        if ($this->fileExists($path) && $this->readFile($path) === $content) {
            return;
        }

        // Lint each staged candidate before it can replace a working source.
        if (Str::endsWith($path, '.php') && ! Str::endsWith($path, '.blade.php')) {
            $temporary = tempnam(sys_get_temp_dir(), 'insure360_labels_');

            if ($temporary === false) {
                $this->errors[] = "Unable to create temporary lint file for [{$path}].";

                return;
            }

            try {
                file_put_contents($temporary, $content);
                $process = new Process([PHP_BINARY, '-l', $temporary]);
                $process->setTimeout(20);
                $process->run();

                if (! $process->isSuccessful()) {
                    $errorOutput = $process->getErrorOutput();
                    $this->errors[] = "Refusing invalid PHP output [{$path}]: " . trim($errorOutput ? $errorOutput : $process->getOutput());

                    return;
                }
            } finally {
                try {
                    if (is_file($temporary) && ! unlink($temporary)) {
                        $this->errors[] = 'Unable to delete a temporary PHP lint file.';
                    }
                } catch (Throwable) {
                    $this->errors[] = 'Unable to delete a temporary PHP lint file.';
                }
            }
        }

        // Stage edits through ALL phases, including --test. A failed
        // verification must not leave half-migrated source/translation files.
        if (! array_key_exists($path, $this->originalContents)) {
            $this->originalContents[$path] = File::exists($path) ? File::get($path) : null;
            $this->originalModes[$path] = File::exists($path) ? (fileperms($path) & 0777) : 0644;
        }

        $this->plannedWrites[$path] = $content;

        if ((bool) $this->option('dry-run')) {
            $this->line("[dry-run] {$path}");
        }
    }

    private function commitPlannedWrites(): void
    {
        $applied = [];

        try {
            foreach ($this->originalContents as $path => $original) {
                if ((File::exists($path) ? File::get($path) : null) !== $original) {
                    throw new RuntimeException("Concurrent file change detected [{$path}]; no overwrite performed.");
                }
            }
            ksort($this->plannedWrites, SORT_STRING);

            foreach ($this->plannedWrites as $path => $content) {
                // Do not stomp another process' changes made during this run.
                $original = $this->originalContents[$path] ?? null;
                $current = File::exists($path) ? File::get($path) : null;

                if ($current !== $original) {
                    throw new RuntimeException("Concurrent file change detected [{$path}]; no overwrite performed.");
                }

                File::ensureDirectoryExists(dirname($path));
                File::replace($path, $content, $this->originalModes[$path] ?? 0644);
                $applied[] = $path;
                $this->changedFiles[] = $path;
            }
        } catch (Throwable $exception) {
            // Roll back files modified by this run, preserving pre-existing
            // untracked files and source content wherever possible.
            foreach (array_reverse($applied) as $path) {
                try {
                    $original = $this->originalContents[$path];

                    if ($original === null) {
                        File::delete($path);
                    } else {
                        File::replace($path, $original, $this->originalModes[$path] ?? 0644);
                    }
                } catch (Throwable $rollbackFailure) {
                    $this->errors[] = "Rollback failed for [{$path}]: {$rollbackFailure->getMessage()}";
                }
            }
            $this->changedFiles = [];
            $this->errors[] = 'Commit failed and applied files were rolled back: ' . $exception->getMessage();
        }
    }

    /** @param array<string,mixed> $array @param array<int,string> $segments */
    private function hasScalarParent(array $array, array $segments): bool
    {
        array_pop($segments);

        foreach ($segments as $segment) {
            if (! array_key_exists($segment, $array)) {
                return false;
            }

            if (! is_array($array[$segment])) {
                return true;
            }

            $array = $array[$segment];
        }

        return false;
    }

    /** @param array<string,mixed> $array @param array<int,string> $segments */
    private function arrayGet(array $array, array $segments): mixed
    {
        $current = $array;

        foreach ($segments as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    /** @param array<string,mixed> $array @param array<int,string> $segments */
    private function arraySet(array &$array, array $segments, mixed $value): void
    {
        $current = &$array;

        foreach ($segments as $index => $segment) {
            if ($index === array_key_last($segments)) {
                $current[$segment] = $value;

                return;
            }

            if (! isset($current[$segment]) || ! is_array($current[$segment])) {
                $current[$segment] = [];
            }
            $current = &$current[$segment];
        }
    }

    private function printSummary(): void
    {
        if (filled($this->option('report')) && ! (bool) $this->option('dry-run')) {
            $report = (string) $this->option('report');
            File::ensureDirectoryExists(dirname($report));
            File::put($report, json_encode([
                'errors' => $this->errors,
                'warnings' => $this->warnings,
                'categories' => ReviewedTranslations::CATEGORIES,
                'key_migrations' => ReviewedTranslations::keyMigrations(),
                'pending_moves' => $this->pendingKeyMoves,
                'changed_files' => $this->changedFiles,
                'semantic_findings' => $this->semanticFindings,
                'semantic_corrections' => $this->semanticCorrections,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
        }

        $this->newLine();

        if ((bool) $this->option('show-values') || $this->output->isDebug()) {
            $this->info('All English translation values (no display limit):');

            $display = $this->reviewedCatalogue();

            foreach ($this->languageFiles() as $file) {
                $relative = str_replace('\\', '/', Str::after($file->getRealPath(), base_path() . DIRECTORY_SEPARATOR));

                if (preg_match('#^(?:Modules/[A-Za-z0-9]+/)?lang/en/[a-z_]+\.php$#', $relative)) {
                    $display[$relative] = array_replace_recursive($display[$relative] ?? [], $this->loadTranslations($file->getRealPath()));
                }
            }

            foreach ($display as $relative => $values) {
                $actual = $this->loadTranslations(base_path($relative));

                foreach ($this->flattenTranslationLeaves(array_replace_recursive($values, $actual)) as $key => $value) {
                    $this->output->writeln($relative . ':' . $key . ' = ' . json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
                }
            }
        }
        $this->components->twoColumnDetail('Changed files', (string) count(array_unique($this->changedFiles)));

        if ((bool) $this->option('dry-run')) {
            $this->components->twoColumnDetail('Planned files (dry-run)', (string) count($this->plannedWrites));
        } elseif ($this->errors !== [] && $this->plannedWrites !== []) {
            $this->components->twoColumnDetail('Pending files (memory only; validation failed)', (string) count($this->plannedWrites));
            $this->warn('No project files were written because validation failed. Pending changes exist only in memory; the Git index is untouched.');
        }
        $this->components->twoColumnDetail('Reviewed exclusions', (string) count($this->usedExclusions));
        $this->components->twoColumnDetail('Key migrations', (string) count($this->pendingKeyMoves));
        $this->components->twoColumnDetail('Warnings', (string) count(array_unique($this->warnings)));
        $this->components->twoColumnDetail('Errors', (string) count(array_unique($this->errors)));

        foreach (array_unique($this->warnings) as $warning) {
            $this->warn($warning);
        }

        foreach (array_unique($this->errors) as $error) {
            $this->error($error);
        }

        if ($this->reviewPending) {
            $this->info('Review prepared; project changes await the edited JSON.');
        } elseif ($this->errors === []) {
            $this->info('Translation management completed successfully.');
        }
    }

    /** @return array<string,array<string|int,mixed>> */
    private function reviewedCatalogue(): array
    {
        return $this->reviewedCatalogueCache ??= ReviewedTranslations::files();
    }

    private function repairSemanticReferences(string $source, string $path): string
    {
        $analyzer = $this->semanticAnalyzer();
        $findings = $analyzer->analyze($source, $path);

        foreach ($findings as $finding) {
            if ($finding['automatic'] && ! in_array($finding, $this->semanticCorrections, true)) {
                $this->semanticCorrections[] = $finding;
            }
        }

        return $analyzer->repair($source, $path, $findings);
    }

    private function semanticAnalyzer(): TranslationSemanticAnalyzer
    {
        return new TranslationSemanticAnalyzer(fn (string $key): mixed => $this->translationValueFromFile($key, self::DEFAULT_LOCALE));
    }

    private function validateSemanticUsage(): void
    {
        $this->semanticFindings = [];

        foreach ($this->sourceFiles() as $file) {
            $path = $file->getRealPath();

            foreach ($this->referenceCategoryFindings($this->readFile($path), $path) as $finding) {
                $this->semanticFindings[] = $finding;
                $component = $finding['component'] ?? 'UI component';
                $identifier = $finding['identifier'] ?? '';
                $suggestion = $finding['suggested'] ?? 'manual review';
                $reason = $finding['reason'] ?? 'Category does not match the component context.';
                $message = "Semantic translation [{$finding['key']}] at {$path}:{$finding['line']} ({$component} [{$identifier}]); suggested [{$suggestion}]. {$reason}";

                if ($finding['automatic'] ?? false) {
                    $this->errors[] = $message;
                } else {
                    $this->warnings[] = $message;
                }
            }
        }
    }

    private function referenceCategoryFindings(string $source, string $path): array
    {
        if (str_ends_with($path, '.blade.php')) {
            return $this->semanticAnalyzer()->analyze($source, $path);
        }
        $context = new TranslationSourceContext($source);
        $finder = new NodeFinder;
        $findings = $this->semanticAnalyzer()->analyze($source, $path);

        foreach ($finder->findInstanceOf($context->nodes, MethodCall::class) as $node) {
            if (! $node->name instanceof Identifier || ! isset($node->args[0])) {
                continue;
            }
            $method = $node->name->toString();
            $owner = $context->owner($node);
            $expected = null;

            if ($owner !== null && is_a($owner, Notification::class, true) && in_array($method, ['title', 'body'], true)) {
                $expected = 'notifications';
            } elseif ($owner !== null && is_a($owner, Action::class, true) && in_array($method, ['label', 'modalHeading', 'modalDescription', 'modalSubmitActionLabel', 'modalCancelActionLabel'], true)) {
                $expected = 'actions';
            } elseif ($context->isDisplayClass($owner) && in_array($method, ['helperText', 'hint', 'tooltip', 'emptyStateDescription'], true)) {
                $expected = 'messages';
            }

            if ($expected === null) {
                continue;
            }

            foreach ($this->notificationTranslationNodes($node->args[0]->value) as $call) {
                $literal = $call->args[0]->value ?? null;

                if (! $literal instanceof String_ || ! $this->isManagedTranslationKey($literal->value)) {
                    continue;
                }
                [$namespace, $remainder] = $this->splitQualifiedKey($literal->value);
                [$category, $inner] = explode('.', $remainder, 2);

                if ($category !== $expected && ! isset(ReviewedTranslations::sharedLabels()[$literal->value])) {
                    $findings[] = [
                        'key' => $literal->value,
                        'suggested' => ($namespace === null ? '' : $namespace . '::') . $expected . '.' . $inner,
                        'path' => $path,
                        'line' => $literal->getStartLine(),
                        'component' => $owner,
                        'identifier' => $context->identifier($node),
                        'method' => $method,
                        'automatic' => false,
                        'reason' => 'Category does not match this component method.',
                    ];
                }
            }
        }

        foreach ($finder->findInstanceOf($context->nodes, ClassMethod::class) as $method) {
            if (! in_array($method->name->toString(), ['getNavigationLabel', 'getNavigationGroup', 'getBreadcrumb', 'getModelLabel', 'getPluralModelLabel'], true)) {
                continue;
            }
            $owner = $method->getAttribute('parent');

            if (! $owner instanceof Class_ || $owner->extends === null) {
                continue;
            }
            $parent = $context->name($owner->extends, $owner);

            if ($parent === null || (! is_a($parent, Resource::class, true) && ! is_a($parent, Page::class, true))) {
                continue;
            }

            foreach ($finder->findInstanceOf($method->stmts, FuncCall::class) as $call) {
                $literal = $call->args[0]->value ?? null;

                if (! $call->name instanceof Name || ! in_array($call->name->toString(), ['__', 'trans'], true) || ! $literal instanceof String_ || ! $this->isManagedTranslationKey($literal->value)) {
                    continue;
                }
                [$namespace, $remainder] = $this->splitQualifiedKey($literal->value);
                [$category, $inner] = explode('.', $remainder, 2);

                if ($category !== 'navigations') {
                    $findings[] = [
                        'key' => $literal->value,
                        'suggested' => ($namespace === null ? '' : $namespace . '::') . 'navigations.' . $inner,
                        'path' => $path,
                        'line' => $literal->getStartLine(),
                        'component' => isset($owner->namespacedName) ? $owner->namespacedName->toString() : $parent,
                        'identifier' => null,
                        'method' => $method->name->toString(),
                        'automatic' => false,
                        'reason' => 'Navigation/model titles use navigation terminology.',
                    ];
                }
            }
        }

        $unique = [];
        $semanticLocations = [];

        foreach ($findings as $finding) {
            if (isset($finding['start'])) {
                $unique['offset:' . $finding['start']] = $finding;
                $semanticLocations[$finding['key'] . ':' . $finding['line']] = true;
            }
        }

        foreach ($findings as $finding) {
            $location = $finding['key'] . ':' . $finding['line'];

            if (! isset($finding['start']) && ! isset($semanticLocations[$location])) {
                $unique[$location] ??= $finding;
            }
        }

        return array_values($unique);
    }

    private function validateTranslationArchitecture(): void
    {
        $this->validateSemanticUsage();
        $references = [];

        if ((bool) $this->option('audit')) {
            foreach ($this->collectTranslationReferences() as $reference) {
                $resolved = $reference['dynamic'] ? $this->expandDynamicTranslationReference($reference) : [$reference];

                foreach ($resolved as $item) {
                    $references[$item['key']][] = $item['path'] . ':' . $item['line'];
                }
            }
        }

        foreach ($this->languageFiles() as $file) {
            $path = $file->getRealPath();

            if ($this->isVendorLanguagePath($path)) {
                continue;
            }
            $category = pathinfo($path, PATHINFO_FILENAME);
            $values = $this->loadTranslations($path);

            if (! in_array($category, ReviewedTranslations::CATEGORIES, true) && $values !== []) {
                $this->errors[] = "Nonstandard translation category [{$category}] in {$path}; migrate to one of the nine UI-purpose files.";
            }
            $duplicates = [];

            foreach ($this->flattenTranslationLeaves($values) as $key => $value) {
                $segments = explode('.', $key);
                $enumValues = [];

                if ($category === 'enum_labels' && count($segments) === 2 && preg_match('#^(.*)/lang/[^/]+/#', $path, $match)) {
                    foreach (glob($match[1] . '/app/Enums/*.php') as $enumPath) {
                        if (Str::snake(pathinfo($enumPath, PATHINFO_FILENAME)) === $segments[0]) {
                            $enumValues = $this->enumCaseValuesFromPath($enumPath);

                            break;
                        }
                    }
                }

                foreach ((new TranslationKeyNamer)->issues($key, $enumValues) as $issue) {
                    $this->warnings[] = "Translation naming [{$path}:{$key}]: {$issue}";
                }

                if (! (bool) $this->option('audit') || ! is_string($value)) {
                    continue;
                }
                $duplicates[$value][] = $key;
                $qualified = $this->qualifiedKey($this->moduleFromPath($path), $category . '.' . $key);

                if (! $this->translationHasReference($qualified, $references)) {
                    $this->warnings[] = "Potentially unused translation [{$qualified}] in {$path}; confirm dynamic/metadata usage before removal.";
                }
            }

            if ((bool) $this->option('audit')) {
                foreach ($duplicates as $keys) {
                    if (count($keys) > 1) {
                        $this->warnings[] = "Repeated translation value in {$path}: " . implode(', ', $keys) . '; retain distinct business contexts where appropriate.';
                    }
                }
            }
        }
    }

    /** Ancestor lookup keeps dictionary references without scanning every reference for every leaf. */
    private function translationHasReference(string $key, array $references): bool
    {
        while (true) {
            if (isset($references[$key])) {
                return true;
            }
            $separator = strrpos($key, '.');
            if ($separator === false) {
                return false;
            }
            $key = substr($key, 0, $separator);
        }
    }

    private function validateReviewedCatalogue(): void
    {
        $registryPath = (new ReflectionClass(ReviewedTranslations::class))->getFileName();

        foreach ($this->duplicateArrayPaths($this->readFile($registryPath)) as $duplicate) {
            $this->errors[] = "Duplicate reviewed entry [{$duplicate}] in {$registryPath}.";
        }

        foreach ($this->reviewedCatalogue() as $relative => $reviewed) {
            $current = $this->loadTranslations(base_path($relative));
            $expected = $this->flattenTranslationLeaves($reviewed);
            $actual = $this->flattenTranslationLeaves($current);

            foreach ($expected as $key => $value) {
                if (! array_key_exists($key, $actual)) {
                    $this->errors[] = "Reviewed key [{$relative}:{$key}] is missing.";
                } elseif ($actual[$key] !== $value) {
                    $this->errors[] = "Reviewed value [{$relative}:{$key}] differs. Generation preserves existing text; review both catalogue and language file explicitly.";
                }
            }

            foreach (array_diff_key($actual, $expected) as $key => $value) {
                $this->errors[] = "Unexpected unreviewed key [{$relative}:{$key}].";
            }
        }
    }

    private function resetRunState(): void
    {
        $this->pendingKeyMoves = [];
        $this->changedFiles = [];
        $this->semanticFindings = [];
        $this->semanticCorrections = [];
        $this->plannedWrites = [];
        $this->originalContents = [];
        $this->originalModes = [];
        $this->plannedTranslations = [];
        $this->translationCache = [];
        $this->errors = [];
        $this->warnings = [];
        $this->classHierarchySourceContentsCache = [];
        $this->sourceFilesCache = null;
        $this->reviewedCatalogueCache = null;
        $this->reviewedLiteralIndex = null;
        $this->literalReviewChoices = [];
        $this->remainingSourceText = null;
        $this->reviewPending = false;
        $this->usedExclusions = [];
        $this->dynamicReviewReferences = null;
    }
}

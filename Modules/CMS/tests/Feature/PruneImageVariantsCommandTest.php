<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\DTOs\AuditRecord;
use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;
use Modules\IAM\Models\CentralUser;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;

class PruneImageVariantsCommandTest extends WebsiteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $disk = Storage::fake(PrivateStorage::disk());
        config(['filesystems.disks.' . PrivateStorage::disk() . '.root' => $disk->path('')]);
    }

    public function test_preview_counts_only_expired_variants_in_the_selected_scope_and_never_deletes(): void
    {
        $expired = $this->variant('old', true);
        $fresh = $this->variant('fresh', false);
        $foreign = $this->variant('foreign', true, 'another-tenant');
        $unrelated = 'cms-variants/' . hash('sha256', 'central') . '/original.pdf';
        Storage::disk(PrivateStorage::disk())->put($unrelated, 'Preserved source');
        touch(Storage::disk(PrivateStorage::disk())->path($unrelated), time() - 604801);
        $audit = $this->createMock(AuditEmitter::class);
        $audit->expects(self::never())->method('emit');
        app()->instance(AuditEmitter::class, $audit);

        self::assertSame(0, Artisan::call('cms:prune-image-variants', ['--actor' => $this->editor->id, '--no-interaction' => true]));
        $result = json_decode(trim(Artisan::output()), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $result['eligible']);
        self::assertFalse($result['capped']);
        Storage::disk(PrivateStorage::disk())->assertExists([$expired, $fresh, $foreign, $unrelated]);
        self::assertSame($this->editor->id, auth('web')->id());
        self::assertFalse(tenancy()->initialized);
    }

    public function test_apply_is_bounded_audited_and_restores_the_original_operator(): void
    {
        $expired = [$this->variant('old-a', true), $this->variant('old-b', true)];
        sort($expired);
        $fresh = $this->variant('fresh', false);
        $foreign = $this->variant('foreign', true, 'another-tenant');
        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo('update_page');
        $audits = [];
        $audit = $this->createMock(AuditEmitter::class);
        $audit->expects(self::exactly(2))->method('emit')->willReturnCallback(function (AuditRecord $record) use (&$audits): void {
            $audits[] = $record;
        });
        app()->instance(AuditEmitter::class, $audit);

        self::assertSame(0, Artisan::call('cms:prune-image-variants', [
            '--actor' => $operator->id,
            '--apply' => true,
            '--reason' => 'Owned expired variant cleanup',
            '--limit' => '1',
            '--no-interaction' => true,
        ]));
        $result = json_decode(trim(Artisan::output()), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([
            'removed' => 1,
            'eligible' => 2,
            'capped' => false,
        ], $result);
        Storage::disk(PrivateStorage::disk())->assertMissing($expired[0]);
        Storage::disk(PrivateStorage::disk())->assertExists([$expired[1], $fresh, $foreign]);
        self::assertSame(['image_variants_prune_requested', 'image_variants_pruned'], array_map(fn (AuditRecord $record): string => $record->operation, $audits));
        self::assertSame((string) $operator->id, $audits[0]->context->actor->id);
        self::assertSame(1, $audits[1]->changes['removed']);
        self::assertSame($this->editor->id, auth('web')->id());
        self::assertFalse(tenancy()->initialized);
    }

    public function test_invalid_reason_or_limit_preserves_files_and_restores_the_actor(): void
    {
        $expired = $this->variant('old', true);
        $audit = $this->createMock(AuditEmitter::class);
        $audit->expects(self::never())->method('emit');
        app()->instance(AuditEmitter::class, $audit);
        foreach ([
            [
                '--reason' => '',
                '--limit' => '1',
                'field' => 'reason',
            ],
            [
                '--reason' => 'Owned fixture cleanup',
                '--limit' => '0',
                'field' => 'limit',
            ],
            [
                '--reason' => 'Owned fixture cleanup',
                '--limit' => '1001',
                'field' => 'limit',
            ],
            [
                '--reason' => 'Owned fixture cleanup',
                '--limit' => '1.5',
                'field' => 'limit',
            ],
        ] as $input) {
            $field = $input['field'];
            unset($input['field']);

            try {
                Artisan::call('cms:prune-image-variants', [
                    '--actor' => $this->editor->id,
                    '--apply' => true,
                    '--no-interaction' => true,
                    ...$input,
                ]);
                self::fail('Invalid prune input must be rejected.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey($field, $exception->errors());
            }
            Storage::disk(PrivateStorage::disk())->assertExists($expired);
            self::assertSame($this->editor->id, auth('web')->id());
            self::assertFalse(tenancy()->initialized);
        }
    }

    public function test_revoked_actor_cannot_prune_using_the_callers_authority(): void
    {
        $expired = $this->variant('old', true);
        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo('update_page');
        $operator->revokePermissionTo('update_page');

        try {
            Artisan::call('cms:prune-image-variants', [
                '--actor' => $operator->id,
                '--apply' => true,
                '--reason' => 'Owned fixture cleanup',
                '--no-interaction' => true,
            ]);
            self::fail('A revoked operator must not inherit the caller permission.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
        Storage::disk(PrivateStorage::disk())->assertExists($expired);
        self::assertSame($this->editor->id, auth('web')->id());
        self::assertFalse(tenancy()->initialized);
    }

    public function test_required_audit_failure_preserves_files_and_restores_the_actor(): void
    {
        $expired = $this->variant('old', true);
        $audit = $this->createMock(AuditEmitter::class);
        $audit->expects(self::once())->method('emit')->willThrowException(new RuntimeException('Owned audit persistence failure'));
        app()->instance(AuditEmitter::class, $audit);

        try {
            Artisan::call('cms:prune-image-variants', [
                '--actor' => $this->editor->id,
                '--apply' => true,
                '--reason' => 'Owned fixture cleanup',
                '--no-interaction' => true,
            ]);
            self::fail('Mandatory audit failure must stop deletion.');
        } catch (RuntimeException $exception) {
            self::assertSame('Owned audit persistence failure', $exception->getMessage());
        }
        Storage::disk(PrivateStorage::disk())->assertExists($expired);
        self::assertSame($this->editor->id, auth('web')->id());
        self::assertFalse(tenancy()->initialized);
    }

    private function variant(string $key, bool $expired, string $scope = 'central'): string
    {
        $path = 'cms-variants/' . hash('sha256', $scope) . '/' . hash('sha256', $key) . '/' . hash('sha256', 'rendition') . '.webp';
        $disk = Storage::disk(PrivateStorage::disk());
        $disk->put($path, 'Owned rendition fixture');
        if ($expired) {
            touch($disk->path($path), time() - 604801);
        }

        return $path;
    }
}

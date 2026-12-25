<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Unit;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Modules\Acct\Filament\Resources\AccountResource;
use Modules\Acct\Models\Account;
use Modules\IAM\Authorization\InspectorOptions;
use ReflectionMethod;
use Tests\TestCase;

class InspectorRecordLabelTest extends TestCase
{
    public function test_account_name_is_used_even_when_name_is_missing_in_strict_mode(): void
    {
        $previous = Model::preventsAccessingMissingAttributes();
        Model::preventAccessingMissingAttributes();

        try {
            $record = new Account;
            $record->setRawAttributes(['id' => 41, 'account_name' => 'Operations Wallet']);
            $record->exists = true;

            self::assertSame('account_name', AccountResource::getRecordTitleAttribute());
            self::assertSame('Operations Wallet (#41)', $this->label($record, AccountResource::class));
        } finally {
            Model::preventAccessingMissingAttributes($previous);
        }
    }

    public function test_missing_or_unloaded_title_attributes_fall_back_without_exceptions(): void
    {
        $previous = Model::preventsAccessingMissingAttributes();
        Model::preventAccessingMissingAttributes();

        try {
            $record = new Account;
            $record->setRawAttributes(['id' => 42]);
            $record->exists = true;

            self::assertSame('Account (#42)', $this->label($record, AccountResource::class));

            $record->setRawAttributes(['id' => 43, 'title' => 'Secondary label']);
            self::assertSame('Secondary label (#43)', $this->label($record, ResourceWithMissingTitle::class));
        } finally {
            Model::preventAccessingMissingAttributes($previous);
        }
    }

    private function label(Model $record, string $resource): string
    {
        return (new ReflectionMethod(InspectorOptions::class, 'recordLabel'))
            ->invoke(new InspectorOptions, $record, $resource);
    }
}

class ResourceWithMissingTitle extends Resource
{
    protected static ?string $recordTitleAttribute = 'missing_name';
}

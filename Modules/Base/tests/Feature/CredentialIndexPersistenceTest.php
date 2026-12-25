<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Traits\HasCredentialIndexes;
use Tests\TestCase;

class CredentialIndexPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('credential_index_test_records', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('email_hash', 64)->nullable()->unique();
        });
    }

    public function test_omitted_nullable_credentials_can_be_saved_and_explicit_changes_update_the_index(): void
    {
        $record = CredentialIndexTestRecord::create(['name' => 'Missing optional email']);
        self::assertNull($record->fresh()->email_hash);
        $record->update(['email' => 'First@example.test']);
        $firstHash = $record->email_hash;
        self::assertNotNull($firstHash);
        self::assertSame($record->id, CredentialIndexTestRecord::whereCredential('email', ' first@EXAMPLE.test ')->sole()->id);
        $record->update(['email' => 'second@example.test']);
        self::assertNotSame($firstHash, $record->email_hash);
        self::assertFalse(CredentialIndexTestRecord::whereCredential('email', 'first@example.test')->exists());
        $record->update(['email' => null]);
        self::assertNull($record->fresh()->email_hash);
    }

    public function test_partial_updates_preserve_credentials_and_their_lookup_hash(): void
    {
        $record = CredentialIndexTestRecord::create(['name' => 'Original', 'email' => 'kept@example.test']);
        $before = $record->email_hash;
        $partial = CredentialIndexTestRecord::select(['id', 'name'])->findOrFail($record->id);
        $partial->update(['name' => 'Updated']);
        $record->refresh();
        self::assertSame('Updated', $record->name);
        self::assertSame('kept@example.test', $record->email);
        self::assertSame($before, $record->email_hash);
        self::assertSame($record->id, CredentialIndexTestRecord::whereCredential('email', 'kept@example.test')->sole()->id);
    }
}

/** Isolated persistence fixture; no application tables or factories. */
class CredentialIndexTestRecord extends Model
{
    use HasCredentialIndexes;

    public $timestamps = false;

    protected $fillable = [
        'name',
        'email',
    ];

    protected $table = 'credential_index_test_records';

    protected function indexedCredentials(): array
    {
        return ['email' => 'email_hash'];
    }
}

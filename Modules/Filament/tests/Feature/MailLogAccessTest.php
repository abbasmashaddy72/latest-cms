<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Backstage\Mails\Laravel\Models\Mail;
use Backstage\Mails\Laravel\Models\MailAttachment;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Services\ModuleManager;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class MailLogAccessTest extends TestCase
{
    use TenantTestFixtures;

    public function test_guest_preview_and_attachment_requests_require_panel_login(): void
    {
        $mail = $this->mail();
        $attachment = $this->attachment($mail);
        $this->get(route('filament.central.mails.preview', ['mail' => $mail->id]))->assertRedirect(route('filament.central.auth.login'));
        $this->get(route('filament.central.mails.attachment.download', [
            'mail' => $mail->id,
            'attachment' => $attachment->id,
            'filename' => $attachment->filename,
        ]))
            ->assertRedirect(route('filament.central.auth.login'));
    }

    public function test_preview_requires_a_current_grant_and_sandboxes_logged_html(): void
    {
        $mail = $this->mail();
        $actor = $this->actor();
        $url = route('filament.central.mails.preview', ['mail' => $mail->id]);
        $this->get($url)
            ->assertOk()
            ->assertSee('Private content')
            ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'; img-src data: https:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");
        $actor->revokePermissionTo('view_mail');
        $this->get($url)->assertForbidden();
    }

    public function test_download_requires_the_attachment_to_belong_to_the_requested_mail(): void
    {
        Storage::fake('local');
        $this->actor();
        $mail = $this->mail();
        $other = $this->mail();
        $attachment = $this->attachment($other);
        Storage::disk('local')->put($attachment->storage_path, 'private');
        $this->get(route('filament.central.mails.attachment.download', [
            'mail' => $mail->id,
            'attachment' => $attachment->id,
            'filename' => $attachment->filename,
        ]))
            ->assertNotFound();
        $response = $this->get(route('filament.central.mails.attachment.download', [
            'mail' => $other->id,
            'attachment' => $attachment->id,
            'filename' => $attachment->filename,
        ]))
            ->assertOk()
            ->assertDownload('private.txt');
        self::assertSame('private', $response->streamedContent());
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_attachment_filename_cannot_redirect_storage_to_another_path(): void
    {
        Storage::fake('local');
        $this->actor();
        $mail = $this->mail();
        $attachment = $this->attachment($mail, filename: '../other.txt');
        $this->get(route('filament.central.mails.attachment.download', [
            'mail' => $mail->id,
            'attachment' => $attachment->id,
            'filename' => 'other.txt',
        ]))
            ->assertNotFound();
    }

    public function test_public_storage_is_rejected_for_private_mail_attachments(): void
    {
        Storage::fake('public');
        config(['filesystems.disks.public.visibility' => 'public']);
        $this->actor();
        $mail = $this->mail();
        $attachment = $this->attachment($mail, 'public');
        $this->get(route('filament.central.mails.attachment.download', [
            'mail' => $mail->id,
            'attachment' => $attachment->id,
            'filename' => $attachment->filename,
        ]))
            ->assertForbidden();
    }

    public function test_logged_mail_resource_requires_list_access_and_rechecks_actor_activation(): void
    {
        $actor = $this->actor();
        $mail = $this->mail();
        self::assertFalse(Gate::forUser($actor)->allows('viewAny', Mail::class));
        $actor->givePermissionTo(Permission::findOrCreate('view_any_mail', 'web'));
        self::assertTrue(Gate::forUser($actor)->allows('viewAny', Mail::class));
        self::assertTrue(Gate::forUser($actor)->allows('view', $mail));
        $actor->newQuery()->whereKey($actor->id)->update(['is_active' => false]);
        self::assertFalse(Gate::forUser($actor)->allows('view', $mail));
    }

    public function test_central_identity_cannot_read_a_tenant_mail_with_a_colliding_id(): void
    {
        $actor = $this->actor();
        $central = $this->mail();
        tenancy()->initialize($this->phaseTenant('mail-logs', ['comms']));
        $tenantMail = $this->mail();
        self::assertSame($central->id, $tenantMail->id);
        self::assertFalse(Gate::forUser($actor)->allows('view', $tenantMail));
        $tenantActor = TenantUser::firstOrFail();
        $tenantActor->syncRoles([]);
        $tenantActor->syncPermissions([]);
        $tenantActor->givePermissionTo(Permission::findOrCreate('view_mail', 'tenant'));
        self::assertTrue(app(ActorBoundary::class)->allows($tenantActor, $tenantMail), 'The tenant actor and mail must share the current database.');
        self::assertTrue(app(ModuleManager::class)->isAvailable('comms'), 'The fixture must have an active Comms entitlement.');
        self::assertTrue($tenantActor->can('view_mail'), 'The tenant mail permission must resolve in the tenant guard.');
        self::assertTrue(Gate::forUser($tenantActor)->allows('view', $tenantMail));
        Filament::setCurrentPanel(Filament::getPanel('insure360'));
        $url = 'http://mail-logs.example.test/insure360/mails/' . $tenantMail->id . '/preview';
        $this->get($url)->assertRedirect()->assertRedirectContains('/insure360/login');
        $this->actingAs($tenantActor, 'tenant')
            ->get($url)
            ->assertOk()
            ->assertSee('Private content');
        $tenantActor->revokePermissionTo('view_mail');
        $this->get($url)->assertForbidden();
    }

    private function mail(): Mail
    {
        return Mail::create([
            'uuid' => (string) Str::uuid(),
            'subject' => 'Private fixture',
            'html' => '<p>Private content</p><script>alert(1)</script>',
            'mailer' => 'fixture',
            'transport' => 'fixture',
        ]);
    }

    private function actor(): CentralUser
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(Permission::findOrCreate('view_mail', 'web'));
        $this->actingAs($actor);

        return $actor;
    }

    private function attachment(Mail $mail, string $disk = 'local', string $filename = 'private.txt'): MailAttachment
    {
        return $mail->attachments()->create([
            'disk' => $disk,
            'uuid' => (string) Str::uuid(),
            'filename' => $filename,
            'mime' => 'text/plain',
            'inline' => false,
            'size' => 7,
        ]);
    }
}

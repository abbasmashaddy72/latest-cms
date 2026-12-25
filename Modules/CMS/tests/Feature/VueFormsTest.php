<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Support\Facades\Queue;
use Modules\CMS\Jobs\DeliverSubmission;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\FormSubmission;
use Modules\CMS\Services\DraftMedia;
use Modules\CMS\Services\FormChallenge;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;

class VueFormsTest extends WebsiteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withSession([]);
        $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
    }

    public function test_submissions_are_validated_encrypted_and_queued(): void
    {
        $form = $this->form();
        $this->postJson(route('cms.forms.submit', $form), ['values' => ['email' => 'invalid']])->assertUnprocessable();
        $this->postJson(route('cms.forms.submit', $form), ['values' => ['email' => 'customer@example.test', 'unregistered' => 'discard']])->assertCreated();
        $submission = FormSubmission::sole();
        self::assertSame(['email' => 'customer@example.test'], $submission->payload);
        self::assertStringNotContainsString('customer@example.test', $submission->getRawOriginal('payload'));
        Queue::assertPushed(DeliverSubmission::class);
    }

    public function test_honeypot_preview_and_missing_challenge_are_rejected(): void
    {
        $form = $this->form(true);
        $this->postJson(route('cms.forms.submit', $form), ['values' => ['email' => 'customer@example.test'], 'website' => 'bot'])->assertUnprocessable();
        $this->postJson(route('cms.forms.submit', $form), ['values' => ['email' => 'customer@example.test'], 'preview' => true])->assertForbidden();
        $this->postJson(route('cms.forms.submit', $form), ['values' => ['email' => 'customer@example.test']])->assertUnprocessable();
        self::assertSame(0, FormSubmission::count());
    }

    public function test_challenge_is_signed_form_bound_and_single_use(): void
    {
        $form = $this->form(true);
        $challenge = app(FormChallenge::class)->create($form);

        for ($number = 0; $number <= 10000; $number++) {
            if (hash('sha256', $challenge['salt'] . $number) === $challenge['challenge']) {
                break;
            }
        }
        $proof = base64_encode(json_encode([...$challenge, 'number' => $number], JSON_THROW_ON_ERROR));
        self::assertTrue(app(FormChallenge::class)->verify($form, $proof));
        self::assertFalse(app(FormChallenge::class)->verify($form, $proof));
    }

    public function test_expired_tampered_and_cross_form_proofs_are_rejected(): void
    {
        $form = $this->form(true);
        $proof = $this->solve($form);
        $other = FormDefinition::create([
            'name' => 'Other',
            'slug' => 'other',
            'fields' => $form->fields,
            'captcha' => true,
            'is_active' => true,
        ]);
        $encoded = base64_encode(json_encode($proof, JSON_THROW_ON_ERROR));
        self::assertFalse(app(FormChallenge::class)->verify($other, $encoded));
        $tampered = [...$proof, 'signature' => str_repeat('0', 64)];
        self::assertFalse(app(FormChallenge::class)->verify($form, base64_encode(json_encode($tampered, JSON_THROW_ON_ERROR))));
        $this->travel(6)->minutes();
        self::assertFalse(app(FormChallenge::class)->verify($form, $encoded));
    }

    public function test_cross_session_proof_is_rejected_without_consuming_the_original_proof(): void
    {
        $form = $this->form(true);
        $session = session()->getId();
        $proof = base64_encode(json_encode($this->solve($form), JSON_THROW_ON_ERROR));
        session()->setId(str_repeat('b', 40));
        self::assertFalse(app(FormChallenge::class)->verify($form, $proof));
        session()->setId($session);
        self::assertTrue(app(FormChallenge::class)->verify($form, $proof));
    }

    public function test_challenge_endpoint_is_private_and_disabled_for_previews(): void
    {
        $form = $this->form(true);
        $response = $this->getJson(route('cms.forms.challenge', $form))
            ->assertOk()
            ->assertJsonStructure(['algorithm', 'challenge', 'salt', 'signature', 'maxnumber', 'expires_at']);
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->getJson(route('cms.forms.challenge', ['form' => $form, 'preview' => true]))->assertNotFound();
        $form->update(['captcha' => false]);
        $this->getJson(route('cms.forms.challenge', $form))->assertNotFound();
    }

    public function test_a_valid_submission_consumes_its_proof_and_replay_creates_no_second_record(): void
    {
        $form = $this->form(true);
        $data = [
            'values' => ['email' => 'customer@example.test'],
            'captcha' => base64_encode(json_encode($this->solve($form), JSON_THROW_ON_ERROR)),
        ];
        $this->postJson(route('cms.forms.submit', $form), $data)->assertCreated();
        $this->postJson(route('cms.forms.submit', $form), $data)->assertUnprocessable()->assertJsonValidationErrors('captcha');
        self::assertSame(1, FormSubmission::count());
    }

    public function test_submission_and_challenge_endpoints_enforce_rate_limits(): void
    {
        $form = $this->form(true);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->getJson(route('cms.forms.challenge', $form))->assertOk();
        }
        $this->getJson(route('cms.forms.challenge', $form))->assertStatus(429);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson(route('cms.forms.submit', $form), ['values' => ['email' => 'invalid']])->assertUnprocessable();
        }
        $this->postJson(route('cms.forms.submit', $form), ['values' => ['email' => 'customer@example.test']])->assertStatus(429);
        self::assertSame(0, FormSubmission::count());
    }

    public function test_proof_is_bound_to_the_current_tenant_context(): void
    {
        $context = 'tenant-a';
        $this->mock(DraftMedia::class, function ($mock) use (&$context): void {
            $mock->shouldReceive('context')->andReturnUsing(function () use (&$context): string {
                return $context;
            });
        });
        $form = $this->form(true);
        $proof = base64_encode(json_encode($this->solve($form), JSON_THROW_ON_ERROR));
        $context = 'tenant-b';
        self::assertFalse(app(FormChallenge::class)->verify($form, $proof));
    }

    private function form(bool $captcha = false): FormDefinition
    {
        return FormDefinition::create([
            'name' => 'Contact',
            'slug' => 'contact',
            'notification_method' => 'database',
            'is_active' => true,
            'captcha' => $captcha,
            'fields' => [[
                'name' => 'email',
                'label' => 'Email',
                'type' => 'email',
                'required' => true,
            ]],
        ]);
    }

    private function solve(FormDefinition $form): array
    {
        $challenge = app(FormChallenge::class)->create($form);

        for ($number = 0; $number <= $challenge['maxnumber']; $number++) {
            if (hash('sha256', $challenge['salt'] . $number) === $challenge['challenge']) {
                return [...$challenge, 'number' => $number];
            }
        }
        self::fail('The server challenge must have a solution within its bound.');
    }
}

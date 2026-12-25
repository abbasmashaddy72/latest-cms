<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Base\Enums\QueueName;
use Modules\CMS\Enums\FormSubmissionStatusEnum;
use Modules\CMS\Http\Requests\SubmitFormRequest;
use Modules\CMS\Jobs\DeliverSubmission;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\FormSubmission;
use Modules\CMS\Services\FormChallenge;

class FormController
{
    public function challenge(FormDefinition $form): JsonResponse
    {
        abort_unless($form->is_active && $form->captcha && ! request()->boolean('preview'), 404);

        return response()->json(app(FormChallenge::class)->create($form))->header('Cache-Control', 'private, no-store');
    }

    public function submit(SubmitFormRequest $request, FormDefinition $form): JsonResponse
    {
        $data = $request->validated();

        // Legitimate users who pass the configured CAPTCHA must not silently lose
        // their messages when a password manager autofills the hidden honeypot.
        if ($form->captcha && ! app(FormChallenge::class)->verify($form, $data['captcha'] ?? null)) {
            throw ValidationException::withMessages(['captcha' => __('cms::messages.website.captcha_failed')]);
        }

        if (! $form->captcha && filled($data['website'] ?? null)) {
            // Forms without CAPTCHA use the honeypot as their spam trap.
            return response()->json(['message' => $form->success_message ?: __('cms::labels.website.form_success')], 201)
                ->header('Cache-Control', 'private, no-store');
        }

        $allowed = array_column($form->fields, 'name');
        $submission = FormSubmission::query()
            ->create([
                'form_definition_id' => $form->id,
                'payload' => array_intersect_key($data['values'], array_flip($allowed)),
                'search_hashes' => FormSubmission::searchTokens(array_intersect_key($data['values'], array_flip($allowed))),
                'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
                'status' => FormSubmissionStatusEnum::New->value,
            ]);
        DeliverSubmission::dispatch($submission->id, tenancy()->initialized ? (string) tenant('id') : null)->onQueue(QueueName::Notifications->value);

        return response()->json(['message' => $form->success_message ?: __('cms::labels.website.form_success')], 201)->header('Cache-Control', 'private, no-store');
    }
}

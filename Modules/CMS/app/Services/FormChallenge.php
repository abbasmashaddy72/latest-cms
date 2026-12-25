<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Support\Facades\Cache;
use Modules\CMS\Models\FormDefinition;

/** Self-hosted proof of work, signed for this form, session and tenant, expiring and single use. */
class FormChallenge
{
    public function create(FormDefinition $form): array
    {
        $expires = now()->addMinutes(5)->timestamp;
        $salt = bin2hex(random_bytes(16)) . '?expires=' . $expires;
        $number = random_int(1000, 9999);
        $challenge = hash('sha256', $salt . $number);

        return [
            'algorithm' => 'SHA-256',
            'challenge' => $challenge,
            'salt' => $salt,
            'maxnumber' => 10000,
            'expires_at' => $expires,
            'signature' => $this->signature($form, $challenge, $salt),
        ];
    }

    public function verify(FormDefinition $form, mixed $proof): bool
    {
        if (! is_string($proof) || strlen($proof) > 2048) {
            return false;
        }
        $decoded = base64_decode($proof, true);
        $data = $decoded === false ? null : json_decode($decoded, true);

        if (! is_array($data) || ($data['algorithm'] ?? '') !== 'SHA-256' || ! is_string($data['salt'] ?? null)
            || ! is_string($data['challenge'] ?? null) || ! is_string($data['signature'] ?? null)
            || ! is_int($data['number'] ?? null) || $data['number'] < 0 || $data['number'] > 10000) {
            return false;
        }

        if (! preg_match('/expires=(\d{10})$/D', $data['salt'], $matches) || (int) $matches[1] < now()->timestamp || (int) $matches[1] > now()->addMinutes(6)->timestamp) {
            return false;
        }

        if (! hash_equals(hash('sha256', $data['salt'] . $data['number']), $data['challenge'])
            || ! hash_equals($this->signature($form, $data['challenge'], $data['salt']), $data['signature'])) {
            return false;
        }

        return Cache::add('website-proof:' . hash('sha256', $data['signature']), true, now()->addMinutes(6));
    }

    private function signature(FormDefinition $form, string $challenge, string $salt): string
    {
        return hash_hmac('sha256', implode('|', [$form->id, app(DraftMedia::class)->context(), session()->getId(), $challenge, $salt]), (string) config('app.key'));
    }
}

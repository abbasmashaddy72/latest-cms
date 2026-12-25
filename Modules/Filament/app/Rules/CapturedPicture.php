<?php

declare(strict_types=1);

namespace Modules\Filament\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

class CapturedPicture implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return;
        }
        $data = is_array($value) ? $value['data'] ?? null : null;

        if (! is_string($data) || strlen($data) > 8 * 1024 * 1024 || ! str_starts_with($data, 'data:image/jpeg;base64,')) {
            $fail(__('filament-infrastructure::labels.camera.invalid'));

            return;
        }
        $decoded = base64_decode(substr($data, 23), true);
        $size = false;

        if ($decoded !== false) {
            try {
                $size = getimagesizefromstring($decoded);
            } catch (Throwable) {
                $size = false;
            }
        }

        if (! $size || ($size['mime']) !== 'image/jpeg' || $size[0] > 8000 || $size[1] > 8000) {
            $fail(__('filament-infrastructure::labels.camera.invalid'));
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Rules\SafeMedia;

class DraftMedia
{
    public function stage(mixed $value): mixed
    {
        if ($value instanceof TemporaryUploadedFile) {
            validator(['image' => $value], ['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240', new SafeMedia]])->validate();
            $path = $value->storeAs($this->prefix(), Str::uuid() . '.' . $value->guessExtension(), PrivateStorage::disk());
            abort_unless(is_string($path), 503);

            return $path;
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (is_array($value)) {
            return array_map(fn ($item) => $this->stage($item), $value);
        }
        abort_unless(is_scalar($value) || $value === null, 422);

        return $value;
    }

    public function path(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        return is_string($value) && str_starts_with($value, $this->prefix() . '/')
            && preg_match('~^[a-zA-Z0-9/_.,-]+$~D', $value) && ! str_contains($value, '..') ? $value : null;
    }

    public function url(mixed $value, bool $preview = false): ?string
    {
        $path = $this->path($value);

        if ($path === null) {
            return null;
        }
        $actor = $preview ? auth(false ? 'tenant' : 'web')->id() : null;
        abort_if($preview && ! $actor, 403);

        return URL::temporarySignedRoute('cms.asset', now()->addHour(), [
            'asset' => rtrim(strtr(Crypt::encryptString($path), '+/', '-_'), '='),
            'context' => $this->context(),
            'actor' => $actor,
        ]);
    }

    public function prefix(): string
    {
        return 'website/uploads/' . hash('sha256', $this->context());
    }

    public function context(): string
    {
        return false ? (string) null : 'central';
    }
}

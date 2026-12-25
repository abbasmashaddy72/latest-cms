<?php

declare(strict_types=1);

namespace Modules\CMS\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Modules\Security\Contracts\UploadValidator;
use Throwable;

class SafeMedia implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('Upload a supported media file.');

            return;
        }

        $temporaryCopy = null;

        try {
            // Remote/private Livewire temporary disks do not always expose a local real path.
            // Materialize bytes only for security validation; never skip the upload scanner.
            if ($value instanceof TemporaryUploadedFile && ! is_file((string) $value->getRealPath())) {
                $temporaryCopy = tempnam(sys_get_temp_dir(), 'cms-upload-');

                if ($temporaryCopy === false) {
                    throw ValidationException::withMessages(['files' => 'Unable to inspect the uploaded file.']);
                }

                if ($value->getSize() > (int) config('security.upload_max_bytes', 10485760)) {
                    throw ValidationException::withMessages(['files' => 'The media file exceeds the allowed upload size.']);
                }
                $content = $value->get();

                if (! is_string($content) || file_put_contents($temporaryCopy, $content) === false) {
                    throw ValidationException::withMessages(['files' => 'Unable to read the temporary upload.']);
                }
                $value = new UploadedFile($temporaryCopy, $value->getClientOriginalName(), (mime_content_type($temporaryCopy) ?: 'application/octet-stream'), null, true);
            }
            app(UploadValidator::class)->validate($value);
        } catch (ValidationException $exception) {
            $fail($exception->errors()['files'][0] ?? 'This media upload was rejected.');
        } catch (Throwable) {
            $fail('The media file could not be validated safely. Please upload it again.');
        } finally {
            if ($temporaryCopy !== null && is_file($temporaryCopy)) {
                @unlink($temporaryCopy);
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\CMS\Services\FormSchema;

class SubmitFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('form')?->is_active && ! $this->boolean('preview');
    }

    public function rules(): array
    {
        return [
            'website' => 'nullable|string|max:2048',
            'values' => 'required|array|max:30',
            'captcha' => 'nullable|string|max:2048',
            ...app(FormSchema::class)->rules($this->route('form')),
        ];
    }
}

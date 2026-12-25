<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Validation\Rule;
use Modules\CMS\Enums\FormNotificationMethodEnum;
use Modules\CMS\Models\FormDefinition;

class FormSchema
{
    public const TYPES = [
        'text',
        'email',
        'tel',
        'textarea',
        'select',
        'checkbox',
        'number',
        'date',
    ];

    public function validate(array $data): void
    {
        validator($data, [
            'fields' => 'required|array|min:1|max:30',
            'fields.*.name' => [
                'required',
                'distinct',
                'regex:/^[a-z][a-z0-9_]{0,49}$/D',
                Rule::notIn(['website', 'captcha', '_token', 'preview']),
            ],
            'fields.*.label' => 'required|string|max:150',
            'fields.*.type' => ['required', Rule::in(self::TYPES)],
            'fields.*.required' => 'nullable|boolean',
            'fields.*.options' => 'nullable|array|max:50',
            'fields.*.options.*' => 'string|max:150',
            'fields.*.max_length' => 'nullable|integer|between:1,5000',
            'fields.*.min' => 'nullable|numeric|between:-1000000,1000000',
            'fields.*.max' => 'nullable|numeric|between:-1000000,1000000',
            'notification_method' => ['required', Rule::in(array_keys(FormNotificationMethodEnum::options()))],
            'recipient_email' => 'nullable|email:rfc|max:254',
            'recipient_ids' => 'nullable|array|max:20',
            'recipient_ids.*' => 'integer|min:1',
        ])->validate();

        if (FormNotificationMethodEnum::from($data['notification_method'])->sendsEmail()) {
            validator($data, ['recipient_email' => 'required|email:rfc|max:254'])->validate();
        }
    }

    public function rules(FormDefinition $form): array
    {
        $rules = [];

        foreach ($form->fields as $field) {
            $type = $field['type'];
            $rule = [$field['required'] ?? false ? ($type === 'checkbox' ? 'accepted' : 'required') : 'nullable'];
            $rule = match ($type) {
                'email' => [...$rule, 'email:rfc', 'max:254'],
                'checkbox' => [...$rule, 'boolean'],
                'select' => [...$rule, 'string', Rule::in(array_values($field['options'] ?? []))],
                'number' => [...$rule, 'numeric', 'min:' . ($field['min'] ?? -1000000), 'max:' . ($field['max'] ?? 1000000)],
                'date' => [...$rule, 'date_format:Y-m-d'],
                default => [...$rule, 'string', 'max:' . min(5000, (int) ($field['max_length'] ?? 2000))],
            };
            $rules['values.' . $field['name']] = $rule;
        }

        return $rules;
    }

    public function public(FormDefinition $form, bool $preview): array
    {
        return [
            'id' => $form->id,
            'name' => $form->name,
            'fields' => $form->fields,
            'success' => $form->success_message ?: __('cms::labels.website.form_success'),
            'captcha' => (bool) $form->captcha,
            'action' => $preview ? null : route('cms.forms.submit', $form),
            'challenge' => $preview || ! $form->captcha ? null : route('cms.forms.challenge', $form),
            'preview' => $preview,
        ];
    }
}

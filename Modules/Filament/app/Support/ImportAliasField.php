<?php

declare(strict_types=1);

namespace Modules\Filament\Support;

use Closure;
use Filament\Forms\Components\TagsInput;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class ImportAliasField
{
    public static function make(): TagsInput
    {
        return TagsInput::make('import_aliases')
            ->label(__('base::labels.import_aliases'))
            ->helperText(__('base::messages.import_alias_help'))
            ->rules([
                'array',
                'max:40',
                fn (TagsInput $component, Get $get): Closure => function (string $_attribute, mixed $value, Closure $fail) use ($component, $get): void {
                    $class = $component->getModel();
                    $record = $component->getRecord();
                    if ($record instanceof Model) {
                        $candidate = clone $record;
                    } elseif (is_string($class) && is_subclass_of($class, Model::class)) {
                        $candidate = new $class;
                    } else {
                        return;
                    }
                    if (! method_exists($candidate, 'validateImportAliases') || ! method_exists($candidate, 'importAliasIdentity')) {
                        return;
                    }
                    foreach ([$candidate->importAliasIdentity(), 'line_of_business', 'rto_state_id', 'vehicle_make_id'] as $field) {
                        if ($candidate->isFillable($field) && filled($get($field))) {
                            $candidate->setAttribute($field, $get($field));
                        }
                    }
                    $candidate->setAttribute('import_aliases', $value);

                    try {
                        $candidate->validateImportAliases();
                    } catch (ValidationException $error) {
                        $fail($error->validator->errors()->first());
                    }
                },
            ])->columnSpanFull();
    }
}

<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Base\Models\BaseModel;
use Modules\Base\Models\Concerns\RetainsBusinessRecord;

class FormSubmission extends BaseModel
{
    use RetainsBusinessRecord;

    protected $fillable = [
        'form_definition_id',
        'payload',
        'search_hashes',
        'status',
        'ip_hash',
        'delivered_at',
    ];

    protected $hidden = [
        'payload',
        'ip_hash',
        'search_hashes',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'search_hashes' => 'array',
            'delivered_at' => 'immutable_datetime',
        ];
    }

    public function formDefinition(): BelongsTo
    {
        return $this->belongsTo(FormDefinition::class);
    }

    public static function searchTokens(array $values): array
    {
        $tokens = [];

        foreach ($values as $value) {
            if (! is_scalar($value)) {
                continue;
            }

            foreach (preg_split('/\s+/u', mb_strtolower((string) $value), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                if (mb_strlen($word) >= 2) {
                    $tokens[] = hash_hmac('sha256', $word, (string) config('app.key'));
                }
            }
        }

        return array_slice(array_values(array_unique($tokens)), 0, 300);
    }
}

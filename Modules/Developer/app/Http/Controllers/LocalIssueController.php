<?php

declare(strict_types=1);

namespace Modules\Developer\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Base\Diagnostics\Redactor;
use Modules\Developer\Models\Issue;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Filament\Diagnostics\LocalErrorPages;

class LocalIssueController
{
    public function __invoke(int $issue, Request $request, DeveloperAccess $access, Redactor $redactor, LocalErrorPages $pages): Response
    {
        abort_unless(app()->isLocal(), 404);
        $access->authorize();
        $record = Issue::query()->findOrFail($issue);

        $evidence = (array) $record->evidence;
        $requestId = $record->request_key;
        $observedAt = $record->last_seen_at?->toIso8601String();

        if ($request->query->has('occurrence')) {
            $occurrence = $record->getConnection()
                ->table('issue_occurrences')
                ->where('developer_issue_id', $record->getKey())
                ->where('id', $request->integer('occurrence'))
                ->first();
            abort_if($occurrence === null, 404);
            $metadata = json_decode((string) $occurrence->metadata, true);
            $requestId = $occurrence->request_key;
            $observedAt = $occurrence->created_at;
            $evidence = [
                'module' => $record->module,
                'category' => $record->kind,
                'operation' => $record->operation,
                'request_id' => $requestId,
                'job_id' => $occurrence->job_key,
                'actor_id' => $occurrence->actor_key,
                'release' => $occurrence->release,
                'environment' => $metadata['environment'] ?? [],
                'details' => $metadata['details'] ?? [],
            ];
        }

        return response()->view('developer::filament.local-issue', [
            'record' => $record,
            'evidence' => $redactor->diagnostic($evidence),
            'observedAt' => $observedAt,
            'originalUrl' => $pages->linkedUrl($requestId, $request),
        ], 200, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}

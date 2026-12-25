<?php

declare(strict_types=1);

namespace Modules\Filament\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Filament\Diagnostics\LocalErrorPages;
use Symfony\Component\HttpFoundation\Response;

class LocalErrorPageController
{
    public function __invoke(string $id, Request $request, LocalErrorPages $pages): Response
    {
        $snapshot = $pages->read($id, $request);

        $html = match (true) {
            config('app.debug') && isset($snapshot['debug_html']) => $snapshot['debug_html'],
            isset($snapshot['diagnostics']) => view('filament-infrastructure::diagnostics.local-error-page', ['snapshot' => $snapshot])->render(),
            default => $snapshot['html'],
        };

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline' 'unsafe-eval'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Original-Status' => (string) $snapshot['status'],
            'X-Original-Request-ID' => (string) ($snapshot['request_id'] ?? $id),
        ]);
    }
}

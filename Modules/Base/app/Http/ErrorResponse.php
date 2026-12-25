<?php

declare(strict_types=1);

namespace Modules\Base\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ErrorResponse
{
    public static function expectsJson(Request $request): bool
    {
        return $request->expectsJson()
            || $request->is(
                'api',
                'api/*',
                'livewire/*',
                'livewire-*/*',
                'developer/api/console',
                'payments/razorpay/webhook',
                'website-forms/*',
                '_data-management/status/*'
            );
    }

    /**
     * @param array<string, string|string[]> $headers
     */
    public static function make(Request $request, int $status, array $headers = [], ?string $code = null, ?string $message = null, bool $forceHtml = false): Response
    {
        $copy = __('http.statuses');
        $reason = $code === null ? null : (__('http.reasons')[$code] ?? null);
        $title = $copy[$status][0] ?? $copy[$status >= 500 ? 500 : 400][0];
        $description = $message ?? ($reason[1] ?? $copy[$status][1] ?? $copy[$status >= 500 ? 500 : 400][1]);
        $jsonMessage = $message === null && $reason !== null ? $reason[0] . '. ' . $description : $description;
        $requestId = $request->attributes->get('request_id');

        $response = ! $forceHtml && self::expectsJson($request)
            ? response()->json([
                'message' => $jsonMessage,
                ...($code === null ? [] : ['code' => $code]),
                ...($requestId === null && $code === null ? [] : ['request_id' => $requestId]),
            ], $status, $headers)
            : response()->view('errors.minimal', [
                'statusCode' => $status,
                'errorTitle' => is_array($reason) ? $reason[0] : $title,
                'errorMessage' => $description,
                'requestId' => $requestId,
            ], $status, $headers);

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

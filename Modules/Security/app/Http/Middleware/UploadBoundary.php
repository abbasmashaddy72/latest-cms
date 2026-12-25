<?php

declare(strict_types=1);

namespace Modules\Security\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Modules\Security\Input\UploadGuard;
use Symfony\Component\HttpFoundation\Response;

class UploadBoundary
{
    public function handle(Request $request, Closure $next): Response
    {
        $files = $request->allFiles();
        array_walk_recursive($files, function ($file): void {
            if ($file instanceof UploadedFile) {
                app(UploadGuard::class)->validate($file);
            }
        });

        return $next($request);
    }
}

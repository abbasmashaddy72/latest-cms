<?php

declare(strict_types=1);

namespace Modules\Base\Storage;

use Illuminate\Contracts\Filesystem\Filesystem;
use InvalidArgumentException;
use RuntimeException;

class VerifiedFileTransfer
{
    public function copy(Filesystem $source, Filesystem $destination, string $path, string $sha256, bool $apply = false): string
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\') || str_contains($path, "\x00") || in_array('..', explode('/', $path), true) || ! preg_match('/^[a-f0-9]{64}$/D', $sha256)) {
            throw new InvalidArgumentException('Provide a relative path and a lowercase SHA-256 checksum.');
        }
        $sourceRoot = realpath($source->path(''));
        $sourcePath = realpath($source->path($path));

        if (! $sourceRoot || ! $sourcePath || ! str_starts_with($sourcePath, rtrim($sourceRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) || ! is_file($sourcePath)) {
            throw new RuntimeException('Source file is missing or outside the approved disk root.');
        }

        if (! hash_equals($sha256, hash_file('sha256', $sourcePath))) {
            throw new RuntimeException('Source checksum does not match the reviewed manifest.');
        }
        $segments = explode('/', $path);
        $candidate = rtrim($destination->path(''), DIRECTORY_SEPARATOR);

        foreach ($segments as $segment) {
            $candidate .= DIRECTORY_SEPARATOR . $segment;

            if (is_link($candidate)) {
                throw new RuntimeException('Destination paths must not contain symlinks.');
            }
        }

        if ($destination->exists($path)) {
            if (! hash_equals($sha256, hash_file('sha256', $destination->path($path)))) {
                throw new RuntimeException('Destination contains different data; no file was overwritten.');
            }

            return 'verified';
        }

        if (! $apply) {
            return 'eligible';
        }
        $stream = fopen($sourcePath, 'rb');

        try {
            if (! $destination->writeStream($path, $stream)) {
                throw new RuntimeException('File copy failed.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! hash_equals($sha256, hash_file('sha256', $destination->path($path)))) {
            $destination->delete($path);

            throw new RuntimeException('Copied file failed checksum verification.');
        }

        return 'copied';
    }
}

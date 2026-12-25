<?php

declare(strict_types=1);

namespace Modules\Filament\Forms\Components\RichContent;

use Filament\Forms\Components\RichEditor\EditorCommand;
use Illuminate\Validation\ValidationException;

class LegacyMediaCommand
{
    /** @param array<string, mixed> $data */
    public static function make(array $data): EditorCommand
    {
        $url = (string) ($data['url'] ?? '');

        if (! filter_var($url, FILTER_VALIDATE_URL) || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            throw ValidationException::withMessages(['url' => __('Use a valid HTTP or HTTPS media URL.')]);
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $responsive = (bool) ($data['responsive'] ?? true);
        $options = [
            'src' => $url,
            'width' => (int) $data['width'] * ($responsive ? 100 : 1),
            'height' => (int) $data['height'] * ($responsive ? 100 : 1),
            'responsive' => $responsive,
            'data-aspect-width' => (int) $data['width'],
            'data-aspect-height' => (int) $data['height'],
        ];

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtube-nocookie.com'], true)) {
            return EditorCommand::make('setYoutubeVideo', arguments: [[
                ...$options,
                'controls' => in_array('controls', $data['youtube_options'] ?? [], true),
                'nocookie' => in_array('nocookie', $data['youtube_options'] ?? [], true),
                'start' => (int) ($data['start_at'] ?? 0),
            ]]);
        }

        $isVimeo = in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true);
        $flags = $data[$isVimeo ? 'vimeo_options' : 'native_options'] ?? [];

        return EditorCommand::make($isVimeo ? 'setVimeoVideo' : 'setVideo', arguments: [[
            ...$options,
            'autoplay' => in_array('autoplay', $flags, true),
            'loop' => in_array('loop', $flags, true),
            'controls' => in_array('controls', $flags, true),
            'title' => in_array('show_title', $flags, true),
            'byline' => in_array('byline', $flags, true),
            'portrait' => in_array('portrait', $flags, true),
        ]]);
    }
}

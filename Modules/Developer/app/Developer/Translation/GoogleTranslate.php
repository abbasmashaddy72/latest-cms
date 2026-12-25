<?php

declare(strict_types=1);

namespace Modules\Developer\Developer\Translation;

use Exception;
use Illuminate\Support\Facades\Http;

class GoogleTranslate
{
    public static function translate($source, $target, $text)
    {
        // Validate text length
        if (strlen($text) >= 5000) {
            throw new Exception('Maximum number of characters exceeded: 5000');
        }
        // Request translation
        $response = self::requestTranslation($source, $target, $text);

        // Extract translation
        return self::extractTranslationFromResponse($response);
    }

    protected static function requestTranslation($source, $target, $text)
    {
        $url = 'https://translate.googleapis.com/translate_a/single?client=gtx&dt=t';
        $response = Http::asForm()
            ->post($url, [
                'sl' => $source,
                'tl' => $target,
                'q' => $text,
            ]);

        if ($response->failed()) {
            throw new Exception('Failed to connect to the translation service.');
        }

        return $response->body();
    }

    protected static function extractTranslationFromResponse($json)
    {
        $sentencesArray = json_decode($json, true);

        if (! (bool) ($sentencesArray ?? null) || ! isset($sentencesArray[0])) {
            throw new Exception('Google detected unusual traffic from your computer network. Try again later (2 - 48 hours).');
        }
        $translatedText = '';

        foreach ($sentencesArray[0] as $sentence) {
            $translatedText .= $sentence[0] ?? '';
        }

        return $translatedText;
    }
}

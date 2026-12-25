<?php

declare(strict_types=1);

namespace Modules\Developer\Developer\Translation;

use GuzzleHttp\Client;

class LibreTranslate
{
    protected $client;

    public function __construct()
    {
        $this->client = new Client(['base_uri' => 'http://127.0.0.1:5000/']);
    }

    public function translate($text, $sourceLang, $targetLang)
    {
        $response = $this->client->post('translate', [
            'json' => [
                'q' => $text,
                'source' => $sourceLang,
                'target' => $targetLang,
                'format' => 'text',
            ],
        ]);
        $responseBody = json_decode($response->getBody()->getContents(), true);

        // Extract the translated text if it exists in the response
        if (isset($responseBody['translatedText'])) {
            return $responseBody['translatedText'];
        }

        // If the response structure is different, handle accordingly
        return $responseBody;
    }
}

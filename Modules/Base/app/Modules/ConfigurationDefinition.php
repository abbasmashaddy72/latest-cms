<?php

declare(strict_types=1);

namespace Modules\Base\Modules;

use InvalidArgumentException;
use Modules\Base\Settings\SettingCodec;

readonly class ConfigurationDefinition
{
    public function __construct(public string $key, public string $category, public string $type, public mixed $default, public string $scope = 'central', public bool $secret = false, public array $rules = [])
    {
        if (! preg_match('/^[a-z][a-z0-9_.]*$/D', $key) || $category === '' || ! in_array($scope, [
            'central',
            'tenant',
            'runtime',
        ], true)) {
            throw new InvalidArgumentException('Invalid configuration metadata.');
        }
        $codec = new SettingCodec;
        $codec->decode($codec->encode($default, $type), $type);
    }
}

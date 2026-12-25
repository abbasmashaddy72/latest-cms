<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface HasLabel
{
    public function getLabel(): ?string;
}

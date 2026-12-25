<?php

declare(strict_types=1);

namespace Modules\Filament\Forms\Components;

use Closure;
use Filament\Forms\Components\Field;
use Modules\Filament\Rules\CapturedPicture;

class TakePicture extends Field
{
    protected string $view = 'filament-infrastructure::forms.components.take-picture';

    protected string $aspect = '4:3';

    protected int $imageQuality = 85;

    protected ?int $captureMaxWidth = 1600;

    protected ?int $captureMaxHeight = 1200;

    protected bool|Closure $captureInitiallyEnabled = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rule(new CapturedPicture);
    }

    public function aspect(string $aspect): static
    {
        $this->aspect = $aspect;

        return $this;
    }

    public function imageQuality(int $quality): static
    {
        $this->imageQuality = max(1, min(100, $quality));

        return $this;
    }

    public function captureMaxDimensions(?int $width, ?int $height): static
    {
        $this->captureMaxWidth = $width;
        $this->captureMaxHeight = $height;

        return $this;
    }

    public function captureInitiallyEnabled(bool|Closure $condition = true): static
    {
        $this->captureInitiallyEnabled = $condition;

        return $this;
    }

    public function getCaptureInitiallyEnabled(): bool
    {
        return (bool) $this->evaluate($this->captureInitiallyEnabled);
    }

    public function getAspect(): string
    {
        return $this->aspect;
    }

    public function getImageQuality(): int
    {
        return $this->imageQuality;
    }

    public function getCaptureMaxWidth(): ?int
    {
        return $this->captureMaxWidth;
    }

    public function getCaptureMaxHeight(): ?int
    {
        return $this->captureMaxHeight;
    }
}

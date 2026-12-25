@php
    $statusValue = isset($value) && (is_string($value) || is_numeric($value)) ? (string) $value : null;
    $statusName = \Modules\Developer\Enums\OperationalStatusEnum::labelFor($statusValue);
    $statusColor = \Modules\Developer\Enums\OperationalStatusEnum::colorFor($statusValue);
@endphp
<x-filament::badge class="w-max max-w-none" :color="$statusColor">{{ $statusName }}</x-filament::badge>

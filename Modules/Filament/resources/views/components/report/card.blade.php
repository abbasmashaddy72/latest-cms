@props ([
    'label' => '',
    'value' => '',
    'color' => 'primary',
    'progress' => null,
    'icon' => null,
    'description' => null,
])

@livewire (\Modules\Filament\Widgets\StatisticsOverview::class,
    [
        'statistics' => [
            [
                'label' => $label,
                'value' => $value,
                'color' => $color,
                'progress' => $progress,
                'icon' => $icon,
                'description' => $description
            ]
        ]
    ],
    key('stat-' . hash('sha256', $label . serialize([$value, $color, $progress, $description, array_column($__env->getLoopStack(), 'index')]))))

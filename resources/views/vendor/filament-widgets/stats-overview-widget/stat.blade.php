@php
    use Filament\Support\Enums\IconPosition;
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Widgets\View\Components\StatsOverviewWidgetComponent\StatComponent\DescriptionComponent;
    use Filament\Widgets\View\Components\StatsOverviewWidgetComponent\StatComponent\StatsOverviewWidgetStatChartComponent;

    $chartColor = $getChartColor() ?? 'gray';
    $iconColor = $getColor() ?? $chartColor;
    $descriptionColor = $getDescriptionColor() ?? 'gray';
    $descriptionIcon = $getDescriptionIcon();
    $descriptionIconPosition = $getDescriptionIconPosition();
    $url = $getUrl();
    $tag = $url ? 'a' : 'div';
@endphp

<{!! $tag !!}
    @if ($url)
        {{ \Filament\Support\generate_href_html($url, $shouldOpenUrlInNewTab()) }}
    @endif
    {{
        $getExtraAttributeBag()
            ->class([
                'fi-wi-stats-overview-stat group/stat isolate relative block h-full min-h-24 min-w-0 overflow-hidden p-5! transition-shadow duration-200 hover:shadow-md',
            ])
    }}
>
    @if ($icon = $getIcon())
        {{-- Decorative icon: kept behind the readable text and never intercepts clicks. --}}
        <div class="pointer-events-none absolute inset-y-0 right-3 z-0 flex items-center sm:right-4" aria-hidden="true">
            {{
                \Filament\Support\generate_icon_html(
                    $icon,
                    attributes: (new FilamentComponentAttributeBag())
                        ->color(StatsOverviewWidgetStatChartComponent::class, $iconColor)
                        ->class([
                            'fi-wi-stats-overview-stat-icon size-12! shrink-0 -rotate-6 opacity-60 transition-[rotate,opacity] duration-300 ease-out sm:size-14! group-hover/stat:rotate-12 group-hover/stat:opacity-80 group-focus-within/stat:rotate-12 group-focus-within/stat:opacity-80 dark:opacity-65 dark:group-hover/stat:opacity-85 dark:group-focus-within/stat:opacity-85 motion-reduce:rotate-0! motion-reduce:transition-none',
                            'text-gray-400! dark:text-gray-500!' => $iconColor === 'gray',
                            'text-color-500! dark:text-color-400!' => $iconColor !== 'gray',
                        ]),
                )
            }}
        </div>
    @endif

    <div @class([
        'fi-wi-stats-overview-stat-content relative z-10 min-w-0',
        'pr-12 sm:pr-16' => filled($icon),
    ])>
        <div class="fi-wi-stats-overview-stat-label-ctn min-w-0">
            <span class="fi-wi-stats-overview-stat-label min-w-0 break-words">
                {{ $getLabel() }}
            </span>
        </div>

        @if (filled($value = $getValue()))
            <div class="fi-wi-stats-overview-stat-value min-w-0 break-words text-2xl!">
                {{ $value }}
            </div>
        @else
            <div class="fi-wi-stats-overview-stat-placeholder min-w-0 break-words text-2xl!">
                {{ $getPlaceholder() }}
            </div>
        @endif

        @if ($description = $getDescription())
            <div
                {{
                    (new FilamentComponentAttributeBag())
                        ->color(DescriptionComponent::class, $descriptionColor)
                        ->class([
                            'fi-wi-stats-overview-stat-description min-w-0',
                        ])
                }}
            >
                @if ($descriptionIcon && in_array($descriptionIconPosition, [IconPosition::Before, 'before'], true))
                    {{
                        \Filament\Support\generate_icon_html(
                            $descriptionIcon,
                            attributes: (new FilamentComponentAttributeBag())
                                ->class([
                                    'fi-wi-stats-overview-stat-description-icon size-5 shrink-0',
                                ]),
                        )
                    }}
                @endif

                <span class="min-w-0 break-words">{{ $description }}</span>

                @if ($descriptionIcon && in_array($descriptionIconPosition, [IconPosition::After, 'after'], true))
                    {{
                        \Filament\Support\generate_icon_html(
                            $descriptionIcon,
                            attributes: (new FilamentComponentAttributeBag())
                                ->class([
                                    'fi-wi-stats-overview-stat-description-icon size-5 shrink-0',
                                ]),
                        )
                    }}
                @endif
            </div>
        @endif
    </div>

    @if ($chart = $getChart())
        {{-- Preserve Filament 5's lazy chart initialization and Livewire state boundary. --}}
        <div x-data="{ statsOverviewStatChart() {} }">
            <div
                x-load
                x-load-src="{{ FilamentAsset::getAlpineComponentSrc('stats-overview/stat/chart', 'filament/widgets') }}"
                wire:ignore
                x-data="statsOverviewStatChart({
                    key: @js($getKey(false)),
                    labels: @js(array_keys($chart)),
                    values: @js(array_values($chart)),
                })"
                {{
                    (new FilamentComponentAttributeBag())
                        ->color(StatsOverviewWidgetStatChartComponent::class, $chartColor)
                        ->class([
                            'fi-wi-stats-overview-stat-chart pointer-events-none',
                        ])
                }}
            >
                <canvas x-ref="canvas" aria-hidden="true"></canvas>
                <span x-ref="backgroundColorElement" class="fi-wi-stats-overview-stat-chart-bg-color" aria-hidden="true"></span>
                <span x-ref="borderColorElement" class="fi-wi-stats-overview-stat-chart-border-color" aria-hidden="true"></span>
            </div>
        </div>
    @endif
</{!! $tag !!}>

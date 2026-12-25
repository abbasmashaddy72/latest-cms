<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Header & Stats Overview --}}
        <div
            class="flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between dark:border-gray-800 dark:bg-gray-900">
            <div>
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                    {{
                        $activeTab === 'developer'
                            ? __('filament-infrastructure::labels.changelog.developer_title')
                            : __('filament-infrastructure::labels.changelog.title')
                    }}
                </h2>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    {{
                        match ($activeTab) {
                            'central' => __('filament-infrastructure::labels.changelog.central_desc'),
                            'developer' => __('filament-infrastructure::labels.changelog.developer_desc'),
                            'insure360', 'client' => __('filament-infrastructure::labels.changelog.client_desc'),
                            'cms' => __('filament-infrastructure::labels.changelog.cms_desc'),
                            default => __('filament-infrastructure::labels.changelog.central_desc'),
                        }
                    }}
                </p>
            </div>
            <div class="flex items-center gap-3">
                <x-filament::badge color="info" size="md"> {{ __('filament-infrastructure::labels.changelog.stats.total') }}: {{ $this->stats['total'] }} </x-filament::badge>
                <x-filament::badge color="success" icon="heroicon-m-check-badge" size="md">
                    {{ __('filament-infrastructure::labels.changelog.stats.verified') }}: {{ $this->stats['verified'] }}
                </x-filament::badge>
                @if ($this->stats['unverified'] > 0)
                    <x-filament::badge color="warning" icon="heroicon-m-clock" size="md">
                        {{ __('filament-infrastructure::labels.changelog.stats.unverified') }}: {{ $this->stats['unverified'] }}
                    </x-filament::badge>
                @else
                    <x-filament::badge color="gray" icon="heroicon-m-clock" size="md">
                        {{ __('filament-infrastructure::labels.changelog.stats.unverified') }}: 0
                    </x-filament::badge>
                @endif
            </div>
        </div>

        {{-- Tabs for Central Panel (Central + Developer) --}}
        @if ($showTabs)
            <x-filament::tabs label="{{ __('filament-infrastructure::labels.changelog.title') }}">
                <x-filament::tabs.item :active="$activeTab === 'central'" wire:click="setTab('central')" icon="heroicon-m-building-office">
                    {{ __('filament-infrastructure::labels.changelog.tabs.central') }}
                </x-filament::tabs.item>

                @if ($this->canAccessDeveloperTab())
                    <x-filament::tabs.item :active="$activeTab === 'developer'" wire:click="setTab('developer')" icon="heroicon-m-code-bracket">
                        {{ __('filament-infrastructure::labels.changelog.tabs.developer') }}
                    </x-filament::tabs.item>
                @endif
            </x-filament::tabs>
        @endif

        {{-- Search & Filter Toolbar --}}
        <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                {{-- Search --}}
                <div class="md:col-span-1">
                    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                        <x-filament::input
                            type="search"
                            placeholder="{{ __('filament-infrastructure::labels.changelog.filters.search_placeholder') }}"
                            wire:model.live.debounce.300ms="search" />
                    </x-filament::input.wrapper>
                </div>

                {{-- Status Filter --}}
                <div>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="statusFilter">
                            <option value="all">{{ __('filament-infrastructure::labels.changelog.filters.all_statuses') }}</option>
                            <option value="verified">{{ __('filament-infrastructure::labels.changelog.filters.verified_only') }}</option>
                            <option value="unverified">{{ __('filament-infrastructure::labels.changelog.filters.unverified_only') }}</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                {{-- Category Filter --}}
                <div>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="categoryFilter">
                            <option value="all">{{ __('filament-infrastructure::labels.changelog.filters.all_categories') }}</option>
                            @foreach ($this->categories as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                {{-- Year Filter --}}
                <div>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="yearFilter">
                            <option value="all">{{ __('filament-infrastructure::labels.changelog.filters.all_years') }}</option>
                            @foreach ($this->years as $year => $label)
                                <option value="{{ $year }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </div>

            {{-- Active Filter Pills & Reset --}}
            @if ($search !== '' || $statusFilter !== 'all' || $categoryFilter !== 'all' || $yearFilter !== 'all')
                <div class="flex items-center justify-between border-t border-gray-100 pt-2 text-xs dark:border-gray-800">
                    <div class="flex flex-wrap items-center gap-2 text-gray-500 dark:text-gray-400">
                        <span>{{ __('filament-infrastructure::labels.changelog.filters.active_filters') }}</span>
                        @if ($search !== '')
                            <span class="inline-flex items-center rounded bg-gray-100 px-2 py-0.5 text-gray-800 dark:bg-gray-800 dark:text-gray-200">"{{ $search }}"</span>
                        @endif
                        @if ($statusFilter !== 'all')
                            <span class="inline-flex items-center rounded bg-gray-100 px-2 py-0.5 text-gray-800 dark:bg-gray-800 dark:text-gray-200">
                                {{ ucfirst($statusFilter) }}
                            </span>
                        @endif
                        @if ($categoryFilter !== 'all')
                            <span class="inline-flex items-center rounded bg-gray-100 px-2 py-0.5 text-gray-800 dark:bg-gray-800 dark:text-gray-200">{{ $categoryFilter }}</span>
                        @endif
                        @if ($yearFilter !== 'all')
                            <span class="inline-flex items-center rounded bg-gray-100 px-2 py-0.5 text-gray-800 dark:bg-gray-800 dark:text-gray-200">{{ $yearFilter }}</span>
                        @endif
                    </div>

                    <button type="button" wire:click="resetFilters" class="text-primary-600 dark:text-primary-400 font-medium hover:underline">
                        {{ __('filament-infrastructure::labels.changelog.filters.reset') }}
                    </button>
                </div>
            @endif
        </div>

        {{-- Changelog Entries Timeline --}}
        @php
            $grouped = $this->paginatedEntries->groupBy('date');
        @endphp

        @if ($grouped->isNotEmpty())
            <div class="space-y-6">
                @foreach ($grouped as $date => $dateEntries)
                    <div class="space-y-3">
                        {{-- Date Separator Header --}}
                        <div class="flex items-center gap-3">
                            <div class="h-px flex-1 bg-gray-200 dark:bg-gray-800"></div>
                            <span class="rounded-full border border-gray-200 bg-gray-100 px-3 py-1 text-xs font-bold tracking-wider text-gray-500 uppercase dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400">
                                {{ $date }}
                            </span>
                            <div class="h-px flex-1 bg-gray-200 dark:bg-gray-800"></div>
                        </div>

                        {{-- Cards for Entries under this date --}}
                        @foreach ($dateEntries as $entry)
                            <div
                                wire:key="changelog-entry-{{ $entry['id'] }}"
                                class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-gray-300 dark:border-gray-800 dark:bg-gray-900 dark:hover:border-gray-700">
                                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3 dark:border-gray-800">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if (str_starts_with($entry['status'], 'Verified'))
                                            <x-filament::badge color="success" icon="heroicon-m-check-badge" size="sm">
                                                {{ __('filament-infrastructure::labels.changelog.stats.verified') }}
                                            </x-filament::badge>
                                        @else
                                            <x-filament::badge color="warning" icon="heroicon-m-clock" size="sm"> {{ $entry['status'] }} </x-filament::badge>
                                        @endif

                                        <x-filament::badge color="info" size="sm"> {{ $entry['category'] }} </x-filament::badge>

                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded text-xs font-mono font-medium {{ $entry['commit'] === 'Pending' ? 'bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-800' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-700' }}">
                                            #{{ $entry['commit'] }}
                                        </span>
                                    </div>

                                    <div class="flex items-center gap-2 text-xs text-gray-400">
                                        @if (!empty($entry['verified_at']))
                                            <span class="font-medium text-emerald-600 dark:text-emerald-400">
                                                {{ __('filament-infrastructure::labels.changelog.stats.verified') }}: {{ $entry['verified_at'] }}
                                            </span>
                                        @endif
                                        <span>{{ $entry['date'] }}</span>
                                    </div>
                                </div>

                                <div class="mt-3">
                                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ $entry['title'] }}</h3>

                                    <div class="changelog-points mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                                        {!! \Illuminate\Support\Str::markdown($entry['description']) !!}
                                    </div>

                                    @if (!empty($entry['impact']))
                                        <div
                                            class="mt-3 p-3 rounded-lg text-xs leading-relaxed {{ $activeTab === 'developer' ? 'bg-gray-50 dark:bg-gray-800/60 border border-gray-200 dark:border-gray-700 text-gray-800 dark:text-gray-200' : 'bg-primary-50 dark:bg-primary-950/40 border border-primary-200 dark:border-primary-800 text-primary-900 dark:text-primary-200' }}">
                                            <div class="mb-1 font-bold">
                                                {{
                                                    $activeTab === 'developer'
                                                        ? __('filament-infrastructure::labels.changelog.technical_notes')
                                                        : __('filament-infrastructure::labels.changelog.user_impact')
                                                }}
                                            </div>
                                            <div class="changelog-impact-points text-xs leading-relaxed">{!! \Illuminate\Support\Str::markdown($entry['impact']) !!}</div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>

            {{-- Load More Pagination --}}
            @if ($this->hasMoreEntries())
                <div class="flex justify-center pt-4">
                    <x-filament::button wire:click="loadMore" color="gray" icon="heroicon-m-arrow-down-circle">
                        {{ __('filament-infrastructure::labels.changelog.load_more') }} ({{ $this->paginatedEntries->count() }} / {{ $this->entries->count() }})
                    </x-filament::button>
                </div>
            @endif
        @else
            {{-- Empty State --}}
            <div class="rounded-xl border border-gray-200 bg-white p-6 py-12 text-center shadow-sm dark:border-gray-800 dark:bg-gray-900">
                <x-filament::icon icon="heroicon-o-document-magnifying-glass" class="mx-auto h-12 w-12 text-gray-400" />
                <h3 class="mt-2 text-sm font-semibold text-gray-900 dark:text-white">{{ __('filament-infrastructure::labels.changelog.empty.title') }}</h3>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::labels.changelog.empty.description') }}</p>
                <div class="mt-4">
                    <x-filament::button wire:click="resetFilters" color="gray" size="sm"> {{ __('filament-infrastructure::labels.changelog.empty.button') }} </x-filament::button>
                </div>
            </div>
        @endif
    </div>

    <style>
        .changelog-points ul {
            list-style-type: disc !important;
            padding-left: 1.25rem !important;
            margin-top: 0.375rem !important;
            margin-bottom: 0.375rem !important;
        }
        .changelog-points ol {
            list-style-type: decimal !important;
            padding-left: 1.25rem !important;
            margin-top: 0.375rem !important;
            margin-bottom: 0.375rem !important;
        }
        .changelog-points li {
            display: list-item !important;
            list-style-type: disc !important;
            margin-top: 0.25rem !important;
            margin-bottom: 0.25rem !important;
            padding-left: 0.25rem !important;
            line-height: 1.5 !important;
        }
        .changelog-points li::marker {
            color: var(--primary-500, #0284c7) !important;
        }
        .changelog-points p {
            margin-top: 0.25rem !important;
            margin-bottom: 0.25rem !important;
        }
        .changelog-points hr {
            display: none !important;
        }
        .changelog-points code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
            font-size: 0.85em !important;
            padding: 0.125rem 0.375rem !important;
            border-radius: 0.25rem !important;
            background-color: rgba(156, 163, 175, 0.15) !important;
        }

        .changelog-impact-points ul {
            list-style-type: disc !important;
            padding-left: 1.25rem !important;
            margin-top: 0.25rem !important;
            margin-bottom: 0.25rem !important;
        }
        .changelog-impact-points ol {
            list-style-type: decimal !important;
            padding-left: 1.25rem !important;
            margin-top: 0.25rem !important;
            margin-bottom: 0.25rem !important;
        }
        .changelog-impact-points li {
            display: list-item !important;
            list-style-type: disc !important;
            margin-top: 0.25rem !important;
            margin-bottom: 0.25rem !important;
            padding-left: 0.25rem !important;
            line-height: 1.45 !important;
        }
        .changelog-impact-points li::marker {
            color: currentColor !important;
            opacity: 0.75 !important;
        }
        .changelog-impact-points p {
            margin-top: 0.25rem !important;
            margin-bottom: 0.25rem !important;
        }
        .changelog-impact-points hr {
            display: none !important;
        }
        .changelog-impact-points code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
            font-size: 0.85em !important;
            padding: 0.1rem 0.3rem !important;
            border-radius: 0.25rem !important;
            background-color: rgba(156, 163, 175, 0.2) !important;
        }
    </style>
</x-filament-panels::page>

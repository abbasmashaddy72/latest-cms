@php
    use Illuminate\Support\Js;

    $id = $field->getId();
    $state = $field->getStatePath();
    $disabled = $field->isDisabled();
@endphp

<div
    wire:key="{{ $id }}.tree.{{ hash('xxh128', serialize([$nodes, $disabled, $field->isSearchable(), $field->isMultiple(), $field->getMaxItems(), $field->hasValidationError(), $expandByDefault, $stayOpenOnSelect])) }}"
    wire:ignore
    x-data="insure360SelectTree({{ Js::from($nodes) }}, $wire.{{ $field->applyStateBindingModifiers("\$entangle('{$state}')") }}, {{ Js::from($field->isMultiple()) }}, {{ Js::from($field->getMaxItems()) }}, {{ Js::from($expandByDefault) }}, {{ Js::from($stayOpenOnSelect) }})"
    x-on:focus-input.stop="$refs.treeTrigger.focus()"
    {{ $field->getExtraAttributeBag()->class(['fi-select-tree', 'fi-select-input']) }}>
    <x-filament::input.wrapper :disabled="$disabled" :valid="!$field->hasValidationError()">
        <x-filament::dropdown :menu="false" :shift="true" :offset="4" placement="bottom-start" class="w-full">
            <x-slot name="trigger" class="w-full">
                <button
                    id="{{ $id }}"
                    type="button"
                    x-ref="treeTrigger"
                    x-on:keydown.down.prevent.stop="isOpen ? moveOptionFocus($event.target, 1) : open($event)"
                    x-on:keydown.up.prevent.stop="isOpen ? moveOptionFocus($event.target, -1) : open($event)"
                    @disabled ($disabled)
                    @if ($field->hasValidationError()) aria-invalid="true" @endif
                    class="fi-select-input-btn">
                    <span class="sr-only">{{ $field->getLabel() }}</span>
                    <span class="min-w-0 truncate" x-show="selectedLabels.length" x-text="selectedLabels.join(', ')" x-bind:title="selectedLabels.join(', ')"></span>
                    <span x-show="!selectedLabels.length" class="fi-select-input-placeholder">{{ $field->getPlaceholder() }}</span>
                </button>
            </x-slot>

            <div
                x-effect="
                    if (isOpen) {
                        $nextTick(() => isOpen && $refs.treeSearch?.focus({ preventScroll: true }));
                    } else {
                        resetSearch();
                    }
                "
                x-on:keydown.down="
                    if ($event.target !== $refs.treeSearch) {
                        $event.preventDefault();
                        $event.stopPropagation();
                        moveOptionFocus($event.target, 1);
                    }
                "
                x-on:keydown.up="
                    if ($event.target !== $refs.treeSearch) {
                        $event.preventDefault();
                        $event.stopPropagation();
                        moveOptionFocus($event.target, -1);
                    }
                ">
                @if ($field->isSearchable())
                    <div class="fi-select-input-search-ctn px-2 py-1">
                        <input
                            type="search"
                            x-ref="treeSearch"
                            x-model="query"
                            x-on:input="activeRowId = null"
                            x-on:blur="activeRowId = null"
                            x-on:keydown="handleSearchKeydown($event)"
                            role="combobox"
                            aria-autocomplete="list"
                            aria-haspopup="tree"
                            aria-controls="{{ $id }}-tree-options"
                            x-bind:aria-expanded="isOpen.toString()"
                            x-bind:aria-activedescendant="activeRowId"
                            aria-label="{{ __('filament-forms::components.select.search_label', ['label' => $field->getLabel()]) }}"
                            placeholder="{{ $field->getSearchPrompt() }}"
                            class="w-full rounded-md bg-transparent px-2 py-1 text-sm text-gray-950 dark:text-white" />
                    </div>
                @endif

                <ul
                    id="{{ $id }}-tree-options"
                    x-ref="treeOptions"
                    role="tree"
                    class="p-1"
                    aria-label="{{ $field->getLabel() }}"
                    @if ($field->isMultiple()) aria-multiselectable="true" @endif>
                    <template x-for="(node, index) in visibleRows.slice(0, limit)" :key="node.value">
                        <li
                            role="treeitem"
                            x-bind:id="$refs.treeOptions.id + '-' + index"
                            x-bind:aria-label="node.label"
                            x-bind:aria-level="node.depth + 1"
                            x-bind:aria-selected="selected.includes(node.value).toString()"
                            x-bind:aria-expanded="hasChildren(node.value) ? (query.trim() || expanded.has(node.value) ? 'true' : 'false') : null"
                            class="flex min-w-0 items-center rounded-md"
                            x-bind:class="activeRowId === $el.id ? 'bg-primary-100 dark:bg-primary-400/20' : 'hover:bg-gray-50 dark:hover:bg-white/5'"
                            x-bind:style="{ paddingInlineStart: 'min(' + node.depth * 0.75 + 'rem, 30%)' }">
                            <span x-show="!hasChildren(node.value) || query.trim()" aria-hidden="true" class="w-6 shrink-0"></span>
                            <button
                                type="button"
                                data-tree-branch
                                x-show="hasChildren(node.value) && !query.trim()"
                                x-bind:aria-expanded="expanded.has(node.value).toString()"
                                x-bind:aria-label="node.label"
                                x-on:click="toggleBranch(node.value)"
                                class="grid h-8 w-6 shrink-0 place-items-center rounded-md text-gray-500 focus-visible:ring-2 dark:text-gray-400">
                                <x-filament::icon icon="heroicon-m-chevron-right" class="size-4 rtl:rotate-180" x-show="!expanded.has(node.value)" />
                                <x-filament::icon icon="heroicon-m-chevron-down" class="size-4" x-show="expanded.has(node.value)" />
                            </button>
                            <button
                                type="button"
                                data-tree-option
                                x-bind:disabled="cannotChoose(node)"
                                x-bind:aria-pressed="selected.includes(node.value).toString()"
                                x-on:click="
                                    if (choose(node)) {
                                        close();
                                        $refs.treeTrigger.focus();
                                    }
                                "
                                class="fi-select-input-option aria-pressed:bg-primary-50 dark:aria-pressed:bg-primary-400/10 flex min-h-8 min-w-0 flex-1 items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm text-gray-950 focus-visible:ring-2 disabled:opacity-50 dark:text-white">
                                <span class="min-w-0 flex-1" x-text="node.label"></span>
                                <x-filament::icon icon="heroicon-m-check" class="text-primary-600 dark:text-primary-400 size-4 shrink-0" x-show="selected.includes(node.value)" />
                            </button>
                        </li>
                    </template>
                </ul>
                <p
                    class="fi-select-input-message"
                    x-show="!visibleRows.length"
                    x-text="query.trim() ? {{ Js::from($field->getNoSearchResultsMessage()) }} : {{ Js::from($field->getNoOptionsMessage()) }}"></p>
                <button type="button" class="fi-select-tree-action" x-show="visibleRows.length > limit" x-on:click="more()">
                    {{ __('filament::components/pagination.actions.next.label') }}
                </button>

                @if ($field->canSelectPlaceholder() && !$field->isRequired())
                    <button
                        type="button"
                        class="fi-select-tree-action"
                        x-show="selected.length"
                        x-on:click="
                            clear();
                            if (!stayOpenOnSelect) {
                                close();
                                $refs.treeTrigger.focus();
                            }
                        ">
                        {{ __('filament-forms::components.select.actions.clear.label') }}
                    </button>
                @endif
            </div>
        </x-filament::dropdown>
    </x-filament::input.wrapper>
</div>

<?php

declare(strict_types=1);

namespace Modules\Filament\Forms\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\Filament\Forms\HistoricalSelect;

class SelectTree extends HistoricalSelect
{
    /** @var class-string<Model>|Closure|null */
    protected string|Closure|null $treeModel = null;

    /** @var array<int|string, int|string|null>|Closure|null */
    protected array|Closure|null $treeParents = null;

    protected ?string $ancestorLabelColumn = null;

    protected bool|Closure $expandByDefault = false;

    protected bool|Closure|null $stayOpenOnSelect = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preload();
    }

    /** @param class-string<Model>|Closure $model */
    public function treeModel(string|Closure $model): static
    {
        $this->treeModel = $model;

        return $this;
    }

    /** @param array<int|string, int|string|null>|Closure $parents */
    public function treeParents(array|Closure $parents): static
    {
        $this->treeParents = $parents;

        return $this;
    }

    public function showMissingAncestors(string $labelColumn): static
    {
        $this->ancestorLabelColumn = $labelColumn;

        return $this;
    }

    public function expandByDefault(bool|Closure $condition = true): static
    {
        $this->expandByDefault = $condition;

        return $this;
    }

    public function stayOpenOnSelect(bool|Closure $condition = true): static
    {
        $this->stayOpenOnSelect = $condition;

        return $this;
    }

    /** Tree search uses the loaded hierarchy, so the ordinary Select search limit does not apply. */
    public function getSearchColumns(): array
    {
        return [];
    }

    public function toEmbeddedHtml(): string
    {
        $options = $this->getOptions();
        $related = $this->getRelationship()?->getRelated();
        $model = $this->evaluate($this->treeModel) ?? ($related === null ? null : $related::class);
        $parents = $this->evaluate($this->treeParents)
            ?? ($options === [] || $model === null ? [] : $model::query()
                ->whereKey(array_keys($options))
                ->pluck('parent_id', (new $model)->getKeyName())
                ->all());
        $ancestry = $model !== null && $this->ancestorLabelColumn !== null
            ? $this->loadMissingAncestors($model, $parents, $options, $this->ancestorLabelColumn)
            : [];

        foreach ($ancestry as $value => $ancestor) {
            $parents[$value] = $ancestor['parent'];
        }

        $labels = $options + array_column($ancestry, 'label', 'value');
        $nodes = [];

        foreach ($labels as $value => $label) {
            $parent = $parents[$value] ?? null;
            $nodes[] = [
                'value' => (string) $value,
                'parent' => $parent !== null && isset($labels[$parent]) ? (string) $parent : null,
                'label' => (string) $label,
                'disabled' => isset($ancestry[$value]) || $this->isOptionDisabled($value, $label),
            ];
        }

        return $this->wrapEmbeddedHtml(view('filament-infrastructure::forms.components.select-tree', [
            'field' => $this,
            'nodes' => $nodes,
            'expandByDefault' => (bool) $this->evaluate($this->expandByDefault),
            'stayOpenOnSelect' => (bool) ($this->evaluate($this->stayOpenOnSelect) ?? $this->isMultiple()),
        ])->render());
    }

    /**
     * @param class-string<Model> $model
     * @param array<int|string, int|string|null> $parents
     * @param array<int|string, mixed> $options
     * @return array<int|string, array{value: int|string, parent: int|string|null, label: string}>
     */
    private function loadMissingAncestors(string $model, array $parents, array $options, string $labelColumn): array
    {
        $key = (new $model)->getKeyName();
        $seen = array_fill_keys(array_keys($options), true);
        $ancestors = [];

        while ($parents !== []) {
            $missing = array_values(array_filter(array_unique($parents), fn (int|string|null $parent): bool => $parent !== null && ! isset($seen[$parent])));
            $parents = [];

            if ($missing === []) {
                break;
            }

            foreach ($model::query()->whereKey($missing)->get([$key, 'parent_id', $labelColumn]) as $record) {
                $value = $record->getKey();
                $parent = $record->getAttribute('parent_id');
                $ancestors[$value] = [
                    'value' => $value,
                    'parent' => $parent,
                    'label' => (string) $record->getAttribute($labelColumn),
                ];
                $parents[] = $parent;
            }

            $seen += array_fill_keys($missing, true);
        }

        return $ancestors;
    }
}

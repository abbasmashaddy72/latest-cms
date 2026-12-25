export default (nodes, state, multiple, maxItems, expandByDefault = false, stayOpenOnSelect = multiple) => {
    const byValue = new Map(nodes.map((node) => [node.value, node]));
    const children = new Map();
    const ordered = [];
    const visited = new Set();

    for (const node of nodes) {
        if (!children.has(node.parent)) children.set(node.parent, []);
        children.get(node.parent).push(node);
    }

    // Use an iterative walk so deeply nested and malformed data cannot exhaust the stack.
    for (const root of [...(children.get(null) ?? []), ...nodes]) {
        const pending = [{ node: root, parent: null, depth: 0 }];
        while (pending.length) {
            const { node, parent, depth } = pending.pop();
            if (visited.has(node.value)) continue;
            visited.add(node.value);
            const row = { ...node, parent, depth, search: node.label.toLocaleLowerCase() };
            ordered.push(row);
            byValue.set(row.value, row);
            const descendants = children.get(node.value) ?? [];
            for (let index = descendants.length - 1; index >= 0; index--) {
                pending.push({ node: descendants[index], parent: node.value, depth: depth + 1 });
            }
        }
    }
    const branches = new Set(ordered.map((node) => node.parent).filter((parent) => parent !== null));

    const batchSize = 80;

    return {
        state,
        query: '',
        activeRowId: null,
        expanded: expandByDefault ? new Set(branches) : new Set(),
        limit: batchSize,
        multiple,
        stayOpenOnSelect,

        get selected() {
            const values = this.multiple ? (this.state ?? []) : [this.state];
            return values.filter((value) => value !== null && value !== undefined).map(String);
        },

        get selectedLabels() {
            return this.selected.map((value) => byValue.get(value)?.label ?? value);
        },

        get visibleRows() {
            const query = this.query.trim().toLocaleLowerCase();
            const visible = new Set();
            if (query) {
                for (const node of ordered) {
                    if (!node.search.includes(query)) continue;
                    for (let match = node; match && !visible.has(match.value); match = byValue.get(match.parent)) {
                        visible.add(match.value);
                    }
                }
            } else {
                for (const node of ordered) {
                    if (node.parent === null || (visible.has(node.parent) && this.expanded.has(node.parent))) {
                        visible.add(node.value);
                    }
                }
            }
            return ordered.filter((node) => visible.has(node.value));
        },

        init() {
            for (const value of this.selected) {
                for (let node = byValue.get(value); node?.parent != null; node = byValue.get(node.parent)) {
                    this.expanded.add(node.parent);
                }
            }
        },

        resetSearch() {
            this.query = '';
            this.activeRowId = null;
            this.limit = batchSize;
        },

        optionTargets() {
            return Array.from(this.$refs.treeOptions.children, (row) => {
                const option = row.querySelector('[data-tree-option]:enabled');
                const branch = row.querySelector('[data-tree-branch]');

                return { row, button: option ?? branch };
            }).filter(({ button }) => button?.getClientRects().length);
        },

        handleSearchKeydown(event) {
            if (event.isComposing || !['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;

            event.preventDefault();
            event.stopPropagation();

            const targets = this.optionTargets();
            const current = targets.findIndex(({ row }) => row.id === this.activeRowId);

            if (event.key === 'Enter') {
                targets[current]?.button.click();
                return;
            }

            const next =
                event.key === 'ArrowDown'
                    ? targets[Math.min(current + 1, targets.length - 1)]
                    : targets[current < 0 ? targets.length - 1 : Math.max(current - 1, 0)];

            this.activeRowId = next?.row.id ?? null;
            next?.row.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        },

        moveOptionFocus(from, direction) {
            const targets = this.optionTargets();
            const search = this.$refs.treeSearch;
            if (search) targets.unshift({ row: search, button: search });
            if (!targets.length) return;

            const current = targets.findIndex(({ row }) => row.contains(from));
            const next =
                current === -1
                    ? direction > 0
                        ? 0
                        : targets.length - 1
                    : (current + direction + targets.length) % targets.length;

            targets[next].button.focus();
        },

        more() {
            this.limit += batchSize;
        },

        hasChildren(value) {
            return branches.has(value);
        },

        toggleBranch(value) {
            if (this.expanded.has(value)) this.expanded.delete(value);
            else this.expanded.add(value);
        },

        cannotChoose(node) {
            return (
                node.disabled ||
                (this.multiple &&
                    maxItems != null &&
                    this.selected.length >= maxItems &&
                    !this.selected.includes(node.value))
            );
        },

        choose(node) {
            if (this.cannotChoose(node)) return false;
            this.state = this.multiple
                ? this.selected.includes(node.value)
                    ? this.selected.filter((value) => value !== node.value)
                    : [...this.selected, node.value]
                : node.value;

            return !this.stayOpenOnSelect;
        },

        clear() {
            this.state = this.multiple ? [] : null;
        },
    };
};

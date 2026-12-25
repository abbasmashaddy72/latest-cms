import assert from 'node:assert/strict';
import test from 'node:test';
import selectTree from '../../resources/js/select-tree.js';

const nodes = [
    { value: '1', parent: null, label: 'Motor', disabled: true },
    { value: '2', parent: '1', label: 'Commercial' },
    { value: '3', parent: '2', label: 'Light Commercial Vehicle' },
    { value: '4', parent: null, label: 'Private Car' },
];

test('existing values expand their ancestors, and searching exposes the path to a collapsed child', () => {
    const field = selectTree(nodes, 3, false);
    field.init();
    assert.deepEqual(field.selectedLabels, ['Light Commercial Vehicle']);
    assert.deepEqual(
        field.visibleRows.map(({ value }) => value),
        ['1', '2', '3', '4'],
    );

    field.toggleBranch('1');
    assert.deepEqual(
        field.visibleRows.map(({ value }) => value),
        ['1', '4'],
    );

    field.query = 'LIGHT COMMERCIAL';
    assert.deepEqual(
        field.visibleRows.map(({ value }) => value),
        ['1', '2', '3'],
    );
    field.choose(nodes[0]);
    assert.equal(field.state, 3);
    field.choose(nodes[1]);
    assert.equal(field.state, '2');
});

test('multiple selection respects disabled options and the maximum, and can remove a selection', () => {
    const field = selectTree(nodes, [2], true, 2);
    field.choose(nodes[0]);
    field.choose(nodes[2]);
    field.choose(nodes[3]);
    assert.deepEqual(field.state, ['2', '3']);
    field.choose(nodes[1]);
    assert.deepEqual(field.selectedLabels, ['Light Commercial Vehicle']);
    field.clear();
    assert.deepEqual(field.state, []);
});

test('branch expansion and closing on selection can be configured independently', () => {
    const expandedSingle = selectTree(nodes, null, false, null, true, true);
    expandedSingle.init();
    assert.deepEqual(
        expandedSingle.visibleRows.map(({ value }) => value),
        ['1', '2', '3', '4'],
    );
    assert.equal(expandedSingle.choose(nodes[2]), false);
    assert.equal(expandedSingle.state, '3');

    const collapsedMultiple = selectTree(nodes, [], true, null, false, false);
    collapsedMultiple.init();
    assert.deepEqual(
        collapsedMultiple.visibleRows.map(({ value }) => value),
        ['1', '4'],
    );
    assert.equal(collapsedMultiple.choose(nodes[3]), true);
    assert.deepEqual(collapsedMultiple.state, ['4']);
    assert.equal(collapsedMultiple.choose(nodes[0]), false);

    assert.equal(selectTree(nodes, null, false).choose(nodes[3]), true);
    assert.equal(selectTree(nodes, [], true).choose(nodes[3]), false);
});

test('arrow navigation follows visible options and expandable branches in both directions', () => {
    let focused;
    const button = (visible = true) => ({
        getClientRects: () => (visible ? [{}] : []),
        focus() {
            focused = this;
        },
        contains(target) {
            return this === target;
        },
    });
    const row = (option, branch) => ({
        querySelector: (selector) => (selector === '[data-tree-option]:enabled' ? option : branch),
        contains: (target) => target === option || target === branch,
    });
    const search = button();
    const first = button();
    const expandable = button();
    const last = button();
    const field = selectTree(nodes, null, false);
    field.$refs = {
        treeSearch: search,
        treeOptions: { children: [row(first), row(null, button(false)), row(null, expandable), row(last)] },
    };

    field.moveOptionFocus(search, 1);
    assert.equal(focused, first);
    field.moveOptionFocus(focused, 1);
    assert.equal(focused, expandable);
    field.moveOptionFocus(focused, -1);
    assert.equal(focused, first);
    field.moveOptionFocus(focused, -1);
    assert.equal(focused, search);
    field.moveOptionFocus(focused, -1);
    assert.equal(focused, last);
});

test('large and malformed hierarchies remain searchable with a bounded first render', () => {
    const rows = Array.from({ length: 2000 }, (_, index) => ({
        value: String(index),
        parent: index === 0 ? '1' : '0',
        label: `Option ${index}`,
    }));
    const field = selectTree(rows, null, false);
    field.toggleBranch('0');
    assert.equal(field.visibleRows.length, 2000);
    assert.equal(field.visibleRows.slice(0, field.limit).length, 80);
    field.more();
    assert.equal(field.limit, 160);
    field.query = 'option 1999';
    assert.deepEqual(
        field.visibleRows.map(({ value }) => value),
        ['0', '1999'],
    );
});

test('search arrows highlight rows without moving focus, and Enter activates the highlighted result', () => {
    const field = selectTree(nodes, null, false);
    const scrolled = [];
    const row = (id, node) => ({
        id,
        scrollIntoView() {
            scrolled.push(id);
        },
        querySelector: (selector) =>
            selector === '[data-tree-option]:enabled'
                ? { getClientRects: () => [{}], click: () => field.choose(node) }
                : null,
    });
    field.$refs = { treeOptions: { children: [row('commercial', nodes[1]), row('private-car', nodes[3])] } };
    const key = (pressed, isComposing = false) => ({
        key: pressed,
        isComposing,
        preventDefault() {},
        stopPropagation() {},
    });

    field.handleSearchKeydown(key('ArrowDown'));
    assert.equal(field.activeRowId, 'commercial');
    field.handleSearchKeydown(key('ArrowDown'));
    assert.equal(field.activeRowId, 'private-car');
    field.handleSearchKeydown(key('ArrowUp'));
    field.handleSearchKeydown(key('Enter', true));
    assert.equal(field.state, null);
    field.handleSearchKeydown(key('Enter'));
    assert.equal(field.state, nodes[1].value);
    assert.deepEqual(scrolled, ['commercial', 'private-car', 'commercial']);
});

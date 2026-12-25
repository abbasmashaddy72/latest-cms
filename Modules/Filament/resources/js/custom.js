import '../../../../vendor/asmit/resized-column/resources/js/resized-column.js';
import textareaFormComponent from '../../../../vendor/filament/forms/resources/js/components/textarea.js';
import selectTree from './select-tree.js';

const registerFormComponents = () => {
    window.Alpine?.data('textareaFormComponent', textareaFormComponent);
    window.Alpine?.data('insure360SelectTree', selectTree);
};

document.addEventListener('alpine:init', registerFormComponents, { once: true });
registerFormComponents();

const mobileSidebarBreakpoint = window.matchMedia('(max-width: 1023px)');
const desktopSidebarPreferenceKey = 'desktopSidebarIsOpen';
let desktopSidebarPreferenceWatcherInitialized = false;

document.addEventListener('alpine:initialized', syncSidebarForViewport, { once: true });

document.addEventListener('DOMContentLoaded', () => {
    syncSidebarForViewport();
    mobileSidebarBreakpoint.addEventListener('change', syncSidebarForViewport);
    updatePageClasses();
    observeTableUpdates();
});

document.addEventListener('livewire:navigated', () => {
    updatePageClasses();
    observeTableUpdates();
});

function syncSidebarForViewport() {
    const sidebar = window.Alpine?.store('sidebar');

    if (!sidebar) {
        return;
    }

    if (localStorage.getItem(desktopSidebarPreferenceKey) === null) {
        localStorage.setItem(desktopSidebarPreferenceKey, String(sidebar.isOpen));
    }

    if (mobileSidebarBreakpoint.matches) {
        sidebar.close();

        return;
    }

    sidebar.isOpen = localStorage.getItem(desktopSidebarPreferenceKey) === 'true';

    if (!desktopSidebarPreferenceWatcherInitialized) {
        window.Alpine.effect(() => {
            const isOpen = sidebar.isOpen;

            if (!mobileSidebarBreakpoint.matches) {
                localStorage.setItem(desktopSidebarPreferenceKey, String(isOpen));
            }
        });

        desktopSidebarPreferenceWatcherInitialized = true;
    }
}

/**
 * Prevents default behavior when arrow keys are pressed inside "choices" elements.
 */
window.addEventListener(
    'keydown',
    (e) => {
        const target = e.target;
        const key = e.key;

        if (!target.classList.contains('choices')) return;

        if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(key)) {
            e.preventDefault();
            e.stopPropagation();
            return;
        }

        const selectId = target.querySelector('.choices__input')?.id?.trim();
        if (!selectId)
            return window.Insure360Diagnostics?.emit('filament', 'javascript', 'choices.input_missing', 'debug');

        const selectInstance = globalThis.vars?.choices?.get(selectId);
        if (!selectInstance)
            return window.Insure360Diagnostics?.emit('filament', 'javascript', 'choices.instance_missing', 'debug');

        selectInstance.showDropdown();
    },
    true,
);

/**
 * Updates body classes based on the current URL and table row count.
 */
function updatePageClasses() {
    const url = window.location.pathname;
    const body = document.body;

    body.classList.toggle('dashboard-page', url.includes('dashboard'));
    body.classList.toggle('policy-page', /\/[-a-z]+-policies\/\d+(\/edit)?$/.test(url));

    const table = document.querySelector('.fi-ta-table tbody');
    if (table) {
        const rowCount = table.querySelectorAll('tr').length;
        body.classList.toggle('table-has-many-rows', rowCount >= 10);
    }
}

function observeTableUpdates() {
    const table = document.querySelector('.fi-ta-table tbody');

    if (!table) {
        setTimeout(observeTableUpdates, 1200);
        return;
    }

    const observer = new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            if (mutation.type === 'childList') {
                updatePageClasses();
            }
        }
    });

    observer.observe(table, { childList: true, subtree: true });

    updatePageClasses();
}

(() => {
    let pendingFrame = null;
    let pendingTimer = null;
    let lastCenteredKey = null;

    const findSidebarNav = () => document.querySelector('.fi-sidebar-nav');

    const findActiveItem = (nav) => {
        if (!nav) {
            return null;
        }

        return (
            nav.querySelector('.fi-sidebar-item.fi-active') ||
            nav.querySelector('.fi-sidebar-item a[aria-current="page"]')?.closest('.fi-sidebar-item') ||
            nav.querySelector('a[aria-current="page"]')
        );
    };

    const isElementVisible = (element) => {
        if (!element) {
            return false;
        }

        const style = window.getComputedStyle(element);
        if (style.display === 'none' || style.visibility === 'hidden') {
            return false;
        }

        const rect = element.getBoundingClientRect();

        return rect.width > 0 && rect.height > 0;
    };

    const centerActiveSidebarItem = ({ behavior = 'smooth', force = false } = {}) => {
        const nav = findSidebarNav();
        if (!nav || !isElementVisible(nav)) {
            return;
        }

        if (nav.scrollHeight <= nav.clientHeight + 2) {
            return;
        }

        const activeItem = findActiveItem(nav);
        if (!activeItem || !isElementVisible(activeItem)) {
            return;
        }

        const activeHref = activeItem.querySelector('a')?.getAttribute('href') || window.location.pathname;
        if (!force && lastCenteredKey === `${activeHref}:${nav.clientHeight}`) {
            const navRect = nav.getBoundingClientRect();
            const itemRect = activeItem.getBoundingClientRect();
            const centerDelta = Math.abs(itemRect.top + itemRect.height / 2 - (navRect.top + navRect.height / 2));
            const maxScroll = Math.max(0, nav.scrollHeight - nav.clientHeight);
            const nearEdge =
                (nav.scrollTop <= 2 && itemRect.top >= navRect.top) ||
                (nav.scrollTop >= maxScroll - 2 && itemRect.bottom <= navRect.bottom);

            if (centerDelta <= 12 || nearEdge) {
                return;
            }
        }

        const navRect = nav.getBoundingClientRect();
        const itemRect = activeItem.getBoundingClientRect();
        const itemOffsetInsideNav = itemRect.top - navRect.top + nav.scrollTop;
        const maxScrollTop = Math.max(0, nav.scrollHeight - nav.clientHeight);
        const targetScrollTop = Math.min(
            maxScrollTop,
            Math.max(0, itemOffsetInsideNav - nav.clientHeight / 2 + itemRect.height / 2),
        );

        lastCenteredKey = `${activeHref}:${nav.clientHeight}`;

        if (Math.abs(nav.scrollTop - targetScrollTop) <= 4) {
            return;
        }

        nav.scrollTo({
            top: targetScrollTop,
            behavior,
        });
    };

    const scheduleCenter = ({ behavior = 'smooth', delay = 0, force = false } = {}) => {
        if (pendingTimer !== null) {
            clearTimeout(pendingTimer);
            pendingTimer = null;
        }

        if (pendingFrame !== null) {
            cancelAnimationFrame(pendingFrame);
            pendingFrame = null;
        }

        const run = () => {
            pendingFrame = requestAnimationFrame(() => {
                pendingFrame = requestAnimationFrame(() => {
                    pendingFrame = null;
                    centerActiveSidebarItem({ behavior, force });
                });
            });
        };

        if (delay > 0) {
            pendingTimer = setTimeout(() => {
                pendingTimer = null;
                run();
            }, delay);

            return;
        }

        run();
    };

    document.addEventListener('DOMContentLoaded', () => {
        scheduleCenter({ behavior: 'auto', delay: 40, force: true });
    });

    document.addEventListener(
        'alpine:initialized',
        () => {
            scheduleCenter({ behavior: 'auto', delay: 20, force: true });
        },
        { once: true },
    );

    document.addEventListener('livewire:navigated', () => {
        scheduleCenter({ behavior: 'smooth', delay: 50, force: true });
    });

    window.addEventListener('popstate', () => {
        scheduleCenter({ behavior: 'smooth', delay: 80, force: true });
    });

    document.addEventListener('click', (event) => {
        const trigger = event.target?.closest?.('.fi-sidebar-group-btn, .fi-sidebar-group-collapse-btn');
        if (!trigger) {
            return;
        }

        if (!trigger.closest('.fi-sidebar-nav .fi-sidebar-group')) {
            return;
        }

        // A different group can move the active row too.
        scheduleCenter({ behavior: 'smooth', delay: 220, force: true });
    });
})();

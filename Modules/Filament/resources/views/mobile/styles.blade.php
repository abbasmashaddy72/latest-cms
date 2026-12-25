<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<style data-navigate-track>
    .fi-internal-mobile-nav {
        display: none;
    }

    /* Touch support is global even on touch-enabled desktop devices. */
    @if (config('filament-infrastructure.mobile_ui.touch_targets', true))
    @media (pointer: coarse) {
        .fi-ta-actions .fi-icon-btn,
        .fi-ta-actions .fi-link,
        .fi-ac .fi-icon-btn,
        .fi-ac .fi-link {
            min-block-size: 2.75rem;
            min-inline-size: 2.75rem;
        }
        .fi-ta-actions .fi-link > .fi-link-label,
        .fi-ac .fi-link > .fi-link-label {
            align-self: center;
        }
    }
    @endif

    @media (max-width: 1023px) {
        /* Keep the native topbar Quick Create mounted only on desktop. */
        .fi-topbar .quick-create-component {
            display: none !important;
        }

        .fi-internal-mobile-nav {
            position: fixed;
            display: flex;
            align-items: stretch;
            justify-content: space-between;
            inset-inline: 0;
            bottom: 0;
            z-index: 40;
            box-sizing: border-box;
            padding: 0.35rem 0.75rem calc(0.35rem + env(safe-area-inset-bottom, 0px));
            min-height: calc(4.25rem + env(safe-area-inset-bottom, 0px));
            border-top: 1px solid var(--gray-200, #e5e7eb);
            background-color: var(--color-white, #fff);
            box-shadow: 0 -3px 16px rgb(0 0 0 / 0.06);
        }
        .dark .fi-internal-mobile-nav {
            border-top-color: var(--gray-700, #374151);
            background-color: var(--gray-900, #111827);
        }
        .fi-internal-mobile-nav__item {
            min-width: 0;
            min-height: 3.5rem;
            flex: 1 1 0;
            color: var(--gray-500, #6b7280);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            gap: 0.25rem;
            text-align: center;
            font-size: 0.675rem;
            font-weight: 500;
            line-height: 1.1;
            cursor: pointer;
        }
        .fi-internal-mobile-nav__item--active,
        .fi-internal-mobile-nav__item:hover {
            color: var(--primary-600, #2563eb);
        }
        .fi-internal-mobile-nav__icon {
            width: 1.35rem;
            height: 1.35rem;
            flex-shrink: 0;
        }
        /* Quick Create is one Livewire dropdown, with a separate visible nav label. */
        .fi-internal-mobile-nav__create {
            color: var(--primary-600, #2563eb);
        }
        .fi-internal-mobile-nav__create .quick-create-component,
        .fi-internal-mobile-nav__create .fi-dropdown {
            display: flex;
            justify-content: center;
            align-items: center;
            max-width: 100%;
        }
        .fi-internal-mobile-nav__create .fi-dropdown-trigger > button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2rem;
            height: 2rem;
            min-width: 2rem;
            min-height: 2rem;
            padding: 0;
            border-radius: 9999px;
            background: var(--primary-50, #eff6ff);
            color: var(--primary-600, #2563eb);
            box-shadow: none;
        }
        .dark .fi-internal-mobile-nav__create .fi-dropdown-trigger > button {
            background: var(--primary-950, #172554);
            color: var(--primary-400, #60a5fa);
        }
        .fi-internal-mobile-nav__create .fi-dropdown-trigger > button .fi-icon,
        .fi-internal-mobile-nav__create .fi-dropdown-trigger > button svg {
            width: 1.35rem;
            height: 1.35rem;
        }
        /* Quick Create's floating panel may be teleported to <body>. Scope to its
           action classes instead of styling every dropdown in the application. */
        body:has(.fi-internal-mobile-nav__create) .fi-dropdown-panel:has(.fi-dropdown-list-item[class*='quick-create-action-']) {
            position: fixed !important;
            inset-inline-start: 50% !important;
            inset-inline-end: auto !important;
            top: auto !important;
            bottom: calc(4.75rem + env(safe-area-inset-bottom, 0px)) !important;
            transform: translateX(-50%) !important;
            box-sizing: border-box;
            width: min(19rem, calc(100vw - 1.5rem)) !important;
            min-width: 0;
            max-width: calc(100vw - 1.5rem);
            max-height: calc(100dvh - 6rem - env(safe-area-inset-bottom, 0px));
            overflow-x: hidden;
            overflow-y: auto;
            overscroll-behavior: contain;
            z-index: 60;
            text-align: start;
        }
        /* The last entry is a Livewire action button, not a link. Keep its
           label and icon in the same full-width row as the resource links. */
        body:has(.fi-internal-mobile-nav__create) .fi-dropdown-panel:has(.fi-dropdown-list-item[class*='quick-create-action-']) .fi-dropdown-list-item {
            width: 100%;
            min-width: 0;
            max-width: 100%;
            border-radius: 0;
        }
        body:has(.fi-internal-mobile-nav__create) .fi-dropdown-panel:has(.fi-dropdown-list-item[class*='quick-create-action-']) .fi-dropdown-list-item-label {
            min-width: 0;
            white-space: normal;
            overflow-wrap: anywhere;
            text-align: start;
        }
        .fi-internal-mobile-nav__item:focus-visible,
        .fi-internal-mobile-nav__create :focus-visible {
            outline: 2px solid var(--primary-600, #2563eb);
            outline-offset: 2px;
        }
        .fi-main-ctn {
            padding-bottom: calc(5.25rem + env(safe-area-inset-bottom, 0px));
        }
        .fi-topbar-open-sidebar-btn,
        .fi-topbar-close-sidebar-btn {
            display: none !important;
        }
        .fi-ta-table-stacked-on-mobile .fi-ta-selection-cell + .fi-ta-cell {
            padding-inline-end: 3rem;
        }
        @if (config('filament-infrastructure.mobile_ui.thumb_alignment', true))
        .fi-header-actions-ctn > .fi-ac:not(.fi-width-full) {
            flex-direction: row-reverse;
        }
        .fi-modal-footer-actions,
        .fi-form-actions > .fi-ac.fi-align-start,
        .fi-ta-actions.fi-align-start {
            justify-content: flex-end;
        }
        .fi-ta-table-stacked-on-mobile .fi-ta-actions {
            justify-content: flex-end !important;
        }
        @endif
    }
    @media (prefers-reduced-motion: reduce) {
        .fi-internal-mobile-nav * {
            transition-duration: 0s !important;
        }
    }
    /* Policy Register Color Ledger left border indicators */
    .color-ledger-claims > td:first-child,
    .fi-ta-record.color-ledger-claims {
        border-left: 4px solid #3b82f6 !important;
    }
    .color-ledger-endorsements > td:first-child,
    .fi-ta-record.color-ledger-endorsements {
        border-left: 4px solid #facc15 !important;
    }
    .color-ledger-bounced > td:first-child,
    .fi-ta-record.color-ledger-bounced {
        border-left: 4px solid #f43f5e !important;
    }
    .color-ledger-claims-endorsements > td:first-child,
    .fi-ta-record.color-ledger-claims-endorsements {
        border-left: 4px solid #6366f1 !important;
    }
    .color-ledger-claims-bounced > td:first-child,
    .fi-ta-record.color-ledger-claims-bounced {
        border-left: 4px solid #ec4899 !important;
    }
    .color-ledger-endorsements-bounced > td:first-child,
    .fi-ta-record.color-ledger-endorsements-bounced {
        border-left: 4px solid #f97316 !important;
    }
    .color-ledger-claims-endorsements-bounced > td:first-child,
    .fi-ta-record.color-ledger-claims-endorsements-bounced {
        border-left: 4px solid #9333ea !important;
    }

    /* Color Ledger dark mode overrides */
    .dark .color-ledger-claims > td:first-child,
    .dark .fi-ta-record.color-ledger-claims {
        border-left-color: #60a5fa !important;
    }
    .dark .color-ledger-endorsements > td:first-child,
    .dark .fi-ta-record.color-ledger-endorsements {
        border-left-color: #fde047 !important;
    }
    .dark .color-ledger-bounced > td:first-child,
    .dark .fi-ta-record.color-ledger-bounced {
        border-left-color: #fb7185 !important;
    }
    .dark .color-ledger-claims-endorsements > td:first-child,
    .dark .fi-ta-record.color-ledger-claims-endorsements {
        border-left-color: #818cf8 !important;
    }
    .dark .color-ledger-claims-bounced > td:first-child,
    .dark .fi-ta-record.color-ledger-claims-bounced {
        border-left-color: #f472b6 !important;
    }
    .dark .color-ledger-endorsements-bounced > td:first-child,
    .dark .fi-ta-record.color-ledger-endorsements-bounced {
        border-left-color: #fb923c !important;
    }
    .dark .color-ledger-claims-endorsements-bounced > td:first-child,
    .dark .fi-ta-record.color-ledger-claims-endorsements-bounced {
        border-left-color: #c084fc !important;
    }
</style>

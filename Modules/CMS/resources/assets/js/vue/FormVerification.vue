<script setup>
import { useText } from '../composables/website.js';
defineProps({ state: { type: String, default: 'idle' }, error: String, disabled: Boolean });
defineEmits(['verify']);
const t = useText();
</script>
<template>
    <div
        class="mt-6 max-w-md rounded-[var(--radius)] border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-950"
        data-form-verification>
        <button
            type="button"
            class="flex min-h-11 w-full items-center gap-3 text-start text-sm font-semibold disabled:cursor-default"
            :disabled="disabled || state === 'verifying' || state === 'verified'"
            :aria-busy="state === 'verifying'"
            :aria-label="
                t(
                    state === 'verified'
                        ? 'verification_complete'
                        : state === 'verifying'
                          ? 'verifying'
                          : state === 'error'
                            ? 'verification_retry'
                            : 'verify_form',
                )
            "
            @click="$emit('verify')">
            <i
                class="text-2xl text-[var(--brand-ink)]"
                :class="
                    state === 'verified'
                        ? 'ri-checkbox-circle-line'
                        : state === 'verifying'
                          ? 'ri-loader-4-line animate-spin motion-reduce:animate-none'
                          : 'ri-shield-check-line'
                "
                aria-hidden="true"></i>
            <span
                role="status"
                aria-live="polite">
                {{
                    t(
                        state === 'verified'
                            ? 'verification_complete'
                            : state === 'verifying'
                              ? 'verifying'
                              : state === 'error'
                                ? 'verification_retry'
                                : 'verify_form',
                    )
                }}
            </span>
        </button>
        <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ t('verification_help') }}</p>
        <p
            v-if="error"
            role="alert"
            class="mt-3 text-sm text-red-600 dark:text-red-400">
            {{ error }}
        </p>
    </div>
</template>

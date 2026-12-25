<script setup>
import { computed, reactive, ref, unref } from 'vue';
import FormVerification from './FormVerification.vue';
import { readFormResponse } from '../composables/formResponse.js';
import { useFormVerification } from '../composables/formVerification.js';
import { useText, useWebsite } from '../composables/website.js';
const props = defineProps({ form: { type: Object, required: true }, uid: { type: String, required: true } });
const t = useText(),
    context = useWebsite();
const values = reactive({}),
    errors = ref({}),
    message = ref(''),
    outcome = ref(''),
    busy = ref(false),
    honeypot = ref('');
const preview = computed(() => unref(context).preview || props.form.preview);
const verification = useFormVerification(
    computed(() => props.form),
    t,
);
const { state: verificationState, error: verificationError } = verification;
const fieldError = (field) => errors.value[`values.${field.name}`]?.[0];
async function submit() {
    if (preview.value || !props.form.action || busy.value) return;
    busy.value = true;
    errors.value = {};
    message.value = '';
    outcome.value = '';
    try {
        const captcha = props.form.captcha ? await verification.verify() : null;
        if (props.form.captcha && !captcha) return;
        const response = await fetch(props.form.action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
            },
            body: JSON.stringify({ values, website: honeypot.value, captcha }),
        });
        const result = await readFormResponse(response, t);
        outcome.value = result.saved ? 'success' : 'error';
        message.value = result.message;
        if (result.saved) {
            for (const key of Object.keys(values)) delete values[key];
        } else {
            errors.value = result.errors;
        }
    } catch {
        outcome.value = 'error';
        message.value = t('form_unconfirmed');
    } finally {
        if (verificationState.value === 'verified') verification.reset();
        busy.value = false;
    }
}
</script>
<template>
    <form
        class="surface p-6 md:p-9"
        :aria-label="form.name"
        :aria-busy="busy"
        @submit.prevent="submit">
        <h3 class="font-heading mb-6 text-2xl font-bold">{{ form.name }}</h3>
        <fieldset
            :disabled="busy || preview"
            class="grid min-w-0 gap-5 md:grid-cols-2">
            <legend class="sr-only">{{ form.name }}</legend>
            <div
                v-for="field in form.fields"
                :key="field.name"
                :class="field.type === 'textarea' ? 'md:col-span-2' : ''">
                <label
                    :for="`${uid}-${field.name}`"
                    class="mb-2 block text-sm font-semibold">
                    {{ field.label }}
                    <span
                        v-if="field.required"
                        aria-hidden="true">
                        *
                    </span>
                </label>
                <textarea
                    v-if="field.type === 'textarea'"
                    :id="`${uid}-${field.name}`"
                    v-model="values[field.name]"
                    :name="field.name"
                    :required="field.required"
                    :maxlength="field.max_length || 2000"
                    :aria-invalid="!!fieldError(field)"
                    :aria-describedby="fieldError(field) ? `${uid}-${field.name}-error` : undefined"
                    class="form-control min-h-36"></textarea>
                <select
                    v-else-if="field.type === 'select'"
                    :id="`${uid}-${field.name}`"
                    v-model="values[field.name]"
                    :name="field.name"
                    :required="field.required"
                    :aria-invalid="!!fieldError(field)"
                    :aria-describedby="fieldError(field) ? `${uid}-${field.name}-error` : undefined"
                    class="form-control">
                    <option value="">{{ t('choose_option') }}</option>
                    <option
                        v-for="option in field.options"
                        :key="option"
                        :value="option">
                        {{ option }}
                    </option>
                </select>
                <input
                    v-else-if="field.type === 'checkbox'"
                    :id="`${uid}-${field.name}`"
                    v-model="values[field.name]"
                    :name="field.name"
                    type="checkbox"
                    :required="field.required"
                    :aria-invalid="!!fieldError(field)"
                    :aria-describedby="fieldError(field) ? `${uid}-${field.name}-error` : undefined"
                    class="size-5 rounded border-slate-300 text-[var(--brand)]" />
                <input
                    v-else
                    :id="`${uid}-${field.name}`"
                    v-model="values[field.name]"
                    :name="field.name"
                    :type="field.type"
                    :required="field.required"
                    :maxlength="field.max_length || 2000"
                    :min="field.min"
                    :max="field.max"
                    :aria-invalid="!!fieldError(field)"
                    :aria-describedby="fieldError(field) ? `${uid}-${field.name}-error` : undefined"
                    class="form-control" />
                <p
                    v-if="fieldError(field)"
                    :id="`${uid}-${field.name}-error`"
                    class="mt-2 text-sm text-red-600 dark:text-red-400"
                    role="alert">
                    {{ fieldError(field) }}
                </p>
            </div>
        </fieldset>
        <div
            class="absolute h-px w-px overflow-hidden"
            aria-hidden="true">
            <label :for="`${uid}-website`">{{ t('website') }}</label>
            <input
                :id="`${uid}-website`"
                v-model="honeypot"
                name="website"
                tabindex="-1"
                autocomplete="off" />
        </div>
        <p
            v-if="preview"
            class="mt-5 text-sm text-amber-700 dark:text-amber-300">
            {{ t('preview_form_disabled') }}
        </p>
        <FormVerification
            v-else-if="form.captcha"
            :state="verificationState"
            :error="verificationError || errors.captcha?.[0]"
            :disabled="busy"
            @verify="verification.verify" />
        <button
            type="submit"
            class="button-primary mt-6 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="busy || preview">
            {{ busy ? t(verificationState === 'verifying' ? 'verifying' : 'sending') : t('submit') }}
        </button>
        <p
            v-if="message"
            :role="outcome === 'error' ? 'alert' : 'status'"
            class="mt-4 text-sm"
            :class="outcome === 'error' ? 'text-red-600 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400'">
            {{ message }}
        </p>
    </form>
</template>

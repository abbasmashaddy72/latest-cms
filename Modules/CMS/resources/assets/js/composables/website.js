import { inject, unref } from 'vue';
export const useWebsite = () => inject('website', { site: {}, preview: false });
export const useText = () => {
    const context = useWebsite();
    return (key, values = {}) =>
        Object.entries(values).reduce(
            (text, [name, value]) => text.replaceAll(`:${name}`, value),
            unref(context).site.translations?.[key] || key.replaceAll('_', ' '),
        );
};
export const safeUrl = (value) => (/^(https?:\/\/|mailto:|tel:|\/(?!\/)|#)/i.test(value || '') ? value : '#');
export const safeIcon = (value) => (/^ri-[a-z0-9-]{1,80}$/.test(value || '') ? value : 'ri-shield-check-line');
export const grid = (value) =>
    ({ 1: 'md:grid-cols-1', 2: 'md:grid-cols-2', 3: 'md:grid-cols-3', 4: 'md:grid-cols-4' })[value] || 'md:grid-cols-3';

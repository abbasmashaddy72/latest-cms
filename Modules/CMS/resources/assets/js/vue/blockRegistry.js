import definitions from '../../../../config/block-types.json';

const modules = import.meta.glob('./blocks/**/*.vue', { eager: true, import: 'default' });
export const blockDefinitions = Object.freeze(definitions);
export const blockComponents = Object.freeze(
    Object.fromEntries(
        definitions.map((definition) => {
            const component = modules[`./blocks/${definition.component}`];
            if (!component)
                throw new Error(`Missing Vue component for ${definition.block_name}: ${definition.component}`);
            return [definition.block_name, component];
        }),
    ),
);

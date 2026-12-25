import { access, readFile, readdir } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const projectRoot = dirname(fileURLToPath(import.meta.url));

async function collectModuleAssetsPaths(basePaths = [], modulesDirectory = 'Modules') {
    const paths = [...basePaths];

    const modulesPath = join(projectRoot, modulesDirectory);

    const moduleStatusesPath = join(projectRoot, 'modules_statuses.json');

    const moduleStatuses = JSON.parse(await readFile(moduleStatusesPath, 'utf-8'));

    // Filesystem enumeration order varies across environments; stable inputs make
    // the generated manifest and module build order deterministic.
    const moduleDirectories = await readdir(modulesPath, {
        withFileTypes: true,
    });

    moduleDirectories.sort((left, right) => (left.name < right.name ? -1 : left.name > right.name ? 1 : 0));

    for (const moduleDirectory of moduleDirectories) {
        if (!moduleDirectory.isDirectory() || moduleStatuses[moduleDirectory.name] !== true) {
            continue;
        }

        const viteConfigPath = join(modulesPath, moduleDirectory.name, 'vite.config.js');

        try {
            await access(viteConfigPath);
        } catch (error) {
            if (error?.code === 'ENOENT') {
                continue;
            }

            throw error;
        }

        let moduleConfig;

        try {
            moduleConfig = await import(pathToFileURL(viteConfigPath).href);
        } catch (error) {
            throw new Error(`Unable to load Vite configuration for module [${moduleDirectory.name}].`, {
                cause: error,
            });
        }

        if (moduleConfig.paths === undefined) {
            continue;
        }

        if (!Array.isArray(moduleConfig.paths)) {
            throw new TypeError(`Module [${moduleDirectory.name}] must export "paths" as an array.`);
        }

        for (const assetPath of moduleConfig.paths) {
            const absoluteAssetPath = join(projectRoot, assetPath);

            try {
                await access(absoluteAssetPath);
            } catch (error) {
                throw new Error(
                    `Vite asset [${assetPath}] configured by module [${moduleDirectory.name}] does not exist.`,
                    {
                        cause: error,
                    },
                );
            }

            paths.push(assetPath);
        }
    }

    return [...new Set(paths)];
}

export default collectModuleAssetsPaths;

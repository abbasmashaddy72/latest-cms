import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import collectModuleAssetsPaths from './vite-module-loader.js';

async function getConfig() {
    const basePaths = ['resources/css/app.css', 'resources/js/app.js'];

    const allPaths = await collectModuleAssetsPaths(basePaths, 'Modules');

    return defineConfig({
        build: {
            target: ['es2020', 'edge88', 'firefox78', 'chrome87', 'safari14'],
            rolldownOptions: {
                preserveEntrySignatures: 'strict',
                output: {
                    codeSplitting: {
                        groups: [
                            {
                                name: 'vendor-vue',
                                test: /node_modules[\\/](vue|@vue)[\\/]/,
                                priority: 30,
                            },
                            {
                                name: 'vendor-codemirror',
                                test: /node_modules[\\/](@codemirror|@lezer|codemirror)[\\/]/,
                                priority: 25,
                                maxSize: 400000,
                            },
                            {
                                name: 'vendor-markdown',
                                test: /node_modules[\\/](marked|micromark|mdast|remark|rehype|unified|highlight\.js|shiki)[\\/]/,
                                priority: 20,
                            },
                            {
                                name: 'vendor-scalar',
                                test: /node_modules[\\/]@scalar[\\/]/,
                                priority: 15,
                                maxSize: 450000,
                            },
                            {
                                name: 'vendor-leaflet',
                                test: /node_modules[\\/]leaflet[\\/]/,
                                priority: 15,
                            },
                        ],
                    },
                },
            },
        },
        plugins: [
            vue(),
            laravel({
                input: allPaths,
                refresh: true,
                hotFile: process.env.VITE_HOT_FILE || 'public/hot',
            }),
        ],
    });
}

export default getConfig();

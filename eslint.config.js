import prettier from '@vue/eslint-config-prettier';
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript';
import vue from 'eslint-plugin-vue';

export default defineConfigWithVueTs(
    vue.configs['flat/essential'],
    vueTsConfigs.recommended,
    {
        ignores: [
            'vendor',
            'node_modules',
            'public',
            'bootstrap/ssr',
            'storage',
            'resources/js/routes',
            'resources/js/wayfinder',
            'resources/js/actions',
        ],
    },
    {
        rules: {
            // Pages are named after their route (Index, Show, Edit), not multi-word
            'vue/multi-word-component-names': 'off',
            '@typescript-eslint/no-explicit-any': 'warn',
            // Partials fill in the parent's Inertia form (form.name = …); replacing the prop itself is still an error
            'vue/no-mutating-props': ['error', { shallowOnly: true }],
        },
    },
    prettier,
);

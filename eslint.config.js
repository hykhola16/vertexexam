import js from '@eslint/js';
import globals from 'globals';

export default [
    {
        ignores: [
            'node_modules/**',
            'public/build/**',
            'vendor/**',
        ],
    },
    {
        files: ['tests/performance/**/*.mjs'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: {
                ...globals.node,
            },
        },
        rules: {
            'no-console': 'off',
        },
    },
    {
        ...js.configs.recommended,
        files: [
            'resources/js/services/**/*.js',
            'resources/js/student/**/*.js',
            'vite.config.js',
            'scripts/*.mjs',
        ],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: {
                ...globals.browser,
                ...globals.node,
            },
            parserOptions: {
                ecmaFeatures: {
                    jsx: true,
                },
            },
        },
        rules: {
            'no-console': ['error', { allow: ['error', 'warn'] }],
        },
    },
];

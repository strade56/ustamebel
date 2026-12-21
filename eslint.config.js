import js from '@eslint/js';
import tseslint from 'typescript-eslint';
import vue from 'eslint-plugin-vue';
import vueParser from 'vue-eslint-parser';

export default [
    { ignores: ['UstaMebel-dizayn/**', 'public/**', 'vendor/**', 'node_modules/**', 'storage/**', 'bootstrap/ssr/**', 'test-results/**', 'playwright-report/**'] },
    js.configs.recommended,
    ...tseslint.configs.recommended,
    ...vue.configs['flat/recommended'],
    {
        files: ['**/*.vue'],
        languageOptions: { parser: vueParser, parserOptions: { parser: tseslint.parser, sourceType: 'module' } },
    },
    {
        files: ['resources/js/**/*.{ts,vue}'],
        // Aniqlanmagan nomlarni TypeScript (vue-tsc) tekshiradi
        rules: { 'no-undef': 'off', 'vue/require-default-prop': 'off' },
    },
    {
        files: ['tests/e2e/**/*.mjs'],
        // Brauzer kodi (page.evaluate) va Node global'lari; Playwright o‘zi tekshiradi
        rules: { 'no-undef': 'off' },
    },
    {
        files: ['scripts/**/*.mjs'],
        languageOptions: { globals: { console: 'readonly' } },
    },
    {
        rules: {
            // Prettier bilan formatlanmaydi — tartib qoidalarini o‘chiramiz, faqat xatolarni ushlaymiz
            'vue/max-attributes-per-line': 'off',
            'vue/singleline-html-element-content-newline': 'off',
            'vue/multiline-html-element-content-newline': 'off',
            'vue/html-self-closing': 'off',
            'vue/html-indent': 'off',
            'vue/html-closing-bracket-newline': 'off',
            'vue/attributes-order': 'off',
            'vue/multi-word-component-names': 'off',
            // Ikonkalar — o‘zimizning statik SVG yo‘llari, foydalanuvchi matni emas
            'vue/no-v-html': ['error', { ignorePattern: '^svg$' }],
        },
    },
];

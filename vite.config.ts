import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { configDefaults, defineConfig, lazyPlugins } from 'vite-plus';

// Vitest (npm test) chỉ chạy unit test TypeScript thuần nên bỏ các plugin build; laravel-vite-plugin còn
// từ chối chạy khi có biến CI ("should not run the Vite HMR server in CI").
const testing = process.env.VITEST !== undefined;

export default defineConfig({
    test: {
        // These suites are run separately by `npm run test:frontend` (node --test).
        exclude: [
            ...configDefaults.exclude,
            'tests/Frontend/**',
            '**/.codex/**',
        ],
    },
    plugins: testing
        ? []
        : lazyPlugins(() => [
              laravel({
                  input: ['resources/css/app.css', 'resources/js/app.tsx'],
                  refresh: true,
                  fonts: [
                      // Be Vietnam Pro: font thiết kế cho tiếng Việt, nạp kèm subset
                      // `vietnamese` để chữ có dấu không phải mượn font hệ thống.
                      bunny('Be Vietnam Pro', {
                          weights: [400, 500, 600, 700],
                          subsets: ['latin', 'latin-ext', 'vietnamese'],
                      }),
                  ],
              }),
              inertia(),
              react({ compiler: true }),
              tailwindcss(),
              wayfinder({
                  formVariants: true,
              }),
          ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});

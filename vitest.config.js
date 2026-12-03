// ══════════════════════════════════════════════════════════════════
//  vitest.config.js — settings for the JavaScript tests (npm test)
//
//  Kept separate from vite.config.js on purpose, so the production
//  build is never affected by test settings.
//  Tests live in tests/js and end with .test.js
//  '@' means resources/js, exactly as in the application.
// ══════════════════════════════════════════════════════════════════

import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.dirname(fileURLToPath(import.meta.url))

export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: { '@': path.resolve(root, 'resources/js') },
    },
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.js'],
        setupFiles: ['tests/js/_setup.js'],
        restoreMocks: true,
        testTimeout: 60000, // compiling every page is slow on some machines
    },
})

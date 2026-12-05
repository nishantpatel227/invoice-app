import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

// Unit tests for the plain TypeScript in resources/js (no Laravel/Vite plugins needed).
export default defineConfig({
    resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
    test: { include: ['resources/js/**/*.test.ts'], environment: 'node' },
});

import { createRequire } from 'node:module';
import { dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';
import { words } from '../scripts/lang.mjs';

// From the folder of the extension: npx vitest run --config tests/vitest.config.mjs
const at = (name) => fileURLToPath(new URL(name, import.meta.url));
// One React for everything: the one the testing library has. blx installs another beside the extension, and two do not work together.
const library = createRequire(createRequire(import.meta.url).resolve('@testing-library/react'));
const one = Object.fromEntries(['react', 'react-dom', '@tanstack/react-query'].map((name) => [name, dirname(library.resolve(`${name}/package.json`))]));
export default defineConfig({
    root: at('..'),
    plugins: [words()],
    resolve: { alias: { '@pterodactyl/sdk': at('./sdk.tsx'), ...one }, preserveSymlinks: true },
    oxc: { jsx: { runtime: 'automatic' } },
    test: { environment: 'jsdom', include: ['tests/*.test.tsx'], css: false, pool: 'threads', maxWorkers: 1 },
});

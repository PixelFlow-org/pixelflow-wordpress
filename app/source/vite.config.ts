import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import * as path from 'path';
import * as fs from 'fs';

// The WordPress script handles `react` and `react-dom` expose these globals.
const WORDPRESS_GLOBALS: Record<string, string> = {
  react: 'React',
  'react-dom': 'ReactDOM',
  'react-dom/client': 'ReactDOM',
};

// ES imports of React stay external and `output.globals` maps them to the globals, but a
// CommonJS dependency (use-sync-external-store, pulled in by react-redux) calls
// `require('react')`, which the IIFE would leave as a bare `require` the page does not have.
// Resolve those calls to the same globals. This lives in a plugin rather than in
// `rollupOptions.external` because that option decides before plugins see the import kind.
const VIRTUAL_PREFIX = '\0wordpress-global:';
const wordpressReact = {
  name: 'wordpress-react',
  apply: 'build' as const,
  enforce: 'pre' as const,
  resolveId(source: string, _importer: string | undefined, options: { kind?: string }) {
    if (!(source in WORDPRESS_GLOBALS)) return null;
    return options.kind === 'require-call'
      ? `${VIRTUAL_PREFIX}${source}`
      : { id: source, external: true };
  },
  load(id: string) {
    if (!id.startsWith(VIRTUAL_PREFIX)) return null;
    return `module.exports = window.${WORDPRESS_GLOBALS[id.slice(VIRTUAL_PREFIX.length)]};`;
  },
};

// https://vitejs.dev/config/
export default defineConfig({
  plugins: [
    react(),
    tailwindcss(),
    wordpressReact,
    {
      name: 'empty-index-html',
      closeBundle() {
        const outPath = path.resolve(__dirname, '../dist/index.html');
        fs.writeFileSync(outPath, '');
      },
    },
  ],
  build: {
    target: 'es2022',
    outDir: '../dist',
    emptyOutDir: true,
    cssCodeSplit: false,
    rollupOptions: {
      // React comes from the `react` and `react-dom` scripts WordPress registers (see the
      // `wordpressReact` plugin); the page loads this file as a classic script after them.
      output: {
        format: 'iife',
        globals: WORDPRESS_GLOBALS,
        entryFileNames: 'index.js',
        assetFileNames: (assetInfo) => {
          if (assetInfo.name && assetInfo.name.endsWith('.css')) {
            return 'style.css';
          }
          return assetInfo.name || '[name].[ext]';
        },
        chunkFileNames: 'index.js',
      },
    },
  },
  resolve: {
    alias: [
      { find: '@', replacement: path.resolve(__dirname, 'src') },
      // React 19's JSX runtime stamps elements React 18 rejects, and WordPress before 6.6 has no
      // `react-jsx-runtime` script, so every JSX import (ours and the @pixelflow-org packages')
      // goes to a runtime over React.createElement.
      {
        find: /^react\/jsx-(dev-)?runtime$/,
        replacement: path.resolve(__dirname, 'src/jsx-runtime.ts'),
      },
    ],
  },
});

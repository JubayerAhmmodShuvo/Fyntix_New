import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { resolve } from 'path';
const here = new URL('.', import.meta.url).pathname;
export default defineConfig({
  root: here,
  publicDir: false,
  plugins: [react()],
  build: {
    outDir: resolve(here, '../fyntix-blocks/assets/app'),
    emptyOutDir: true,
    cssCodeSplit: false,
    assetsInlineLimit: 0,
    rollupOptions: {
      input: resolve(here, 'wp-main.tsx'),
      preserveEntrySignatures: false,
      output: {
        format: 'es',
        entryFileNames: 'fyntix-app.js',
        chunkFileNames: (c) => c.name === 'three' ? 'fyntix-three.js' : 'fyntix-[name].js',
        assetFileNames: (a) => a.names?.[0]?.endsWith('.css') ? 'fyntix-app.css' : '[name][extname]',
        manualChunks: (id) => id.includes('node_modules/three') ? 'three' : undefined,
      },
    },
  },
});

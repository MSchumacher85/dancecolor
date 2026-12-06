import { fileURLToPath, URL } from 'node:url'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'

// https://vite.dev/config/
export default defineConfig({
  base: './',
  server: {
    proxy: { '^/\\?r=api/cart/': 'http://localhost:8080' },
  },
  build: {
    outDir: '../web/build',
    emptyOutDir: true,
    cssCodeSplit: false,
    rollupOptions: {
      output: {
        entryFileNames: 'cart.js',
        assetFileNames: (asset) => asset.names.some((name) => name.endsWith('.css'))
          ? 'cart.css'
          : 'assets/[name]-[hash][extname]',
      },
    },
  },
  plugins: [
    vue(),
    vueDevTools(),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
})

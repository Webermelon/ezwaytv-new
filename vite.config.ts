import path from 'node:path'
import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { spacesCdn } from './resources/react/lib/cdn.js'

export default defineConfig({
  // spacesCdn: Spaces links written into the app's code load from the CDN.
  plugins: [react(), tailwindcss(), spacesCdn()],
  publicDir: false,
  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'resources/react'),
    },
  },
  build: {
    manifest: 'manifest.json',
    outDir: 'public/build',
    rollupOptions: {
      input: ['resources/react/main.tsx', 'resources/react/live-embed-telemetry.mjs'],
    },
  },
  server: {
    host: '127.0.0.1',
    port: 5174,
  },
})

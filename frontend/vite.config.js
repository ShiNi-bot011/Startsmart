import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  base: './',
  server: {
    port: 5173,
    proxy: {
      '/api_garden.php': {
        target: 'http://localhost:8888/newest%20startsmart/backend/public',
        changeOrigin: true,
      },
    },
  },
  build: {
    outDir: '../backend/public/app',
    emptyOutDir: true,
  },
});

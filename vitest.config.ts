import { defineConfig } from 'vitest/config';
import path from 'path';

export default defineConfig({
  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'assets/ts'),
      '@domain': path.resolve(__dirname, 'assets/ts/domain'),
      '@api': path.resolve(__dirname, 'assets/ts/api'),
      '@features': path.resolve(__dirname, 'assets/ts/features'),
    },
  },
  test: {
    environment: 'jsdom',
    include: ['assets/ts/**/*.test.ts'],
  },
});

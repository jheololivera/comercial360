import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), 'API_')
  const backend = {
    target: env.API_PROXY_TARGET || 'http://127.0.0.1:8000',
    changeOrigin: true,
  }
  const proxy = { '/api': backend, '/sanctum': backend }

  return {
    plugins: [react()],
    server: { host: '127.0.0.1', port: 5173, strictPort: true, proxy },
    preview: { host: '127.0.0.1', proxy },
    test: { environment: 'jsdom' },
  }
})

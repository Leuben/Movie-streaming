
import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'

const DEFAULT_API_PATH = '/RwandaFlix/api';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), 'VITE_');
    const apiPath = (env.VITE_API_BASE_URL || DEFAULT_API_PATH).replace(/\/+$/, '');
    if (!apiPath.startsWith('/') || apiPath.startsWith('//') || /[?#]/.test(apiPath)) {
        throw new Error('VITE_API_BASE_URL must be a same-origin path, such as /RwandaFlix/api.');
    }
    if (mode === 'development' && apiPath !== DEFAULT_API_PATH) {
        throw new Error(`Development API access is restricted to ${DEFAULT_API_PATH} through the isolated local API vhost.`);
    }

    return {
        base: '/RwandaFlix/',
        plugins: [react()],
        css: {
            preprocessorOptions: {
                scss: {
                    api: 'modern-compiler'
                }
            }
        },
        server: {
            host: '127.0.0.1',
            port: 5173,
            strictPort: true,
            open: false,
            proxy: {
                // This is the dedicated test PHP vhost, never Apache's production vhost.
                [DEFAULT_API_PATH]: {
                    target: 'http://127.0.0.1:8008',
                    changeOrigin: false,
                    secure: false,
                }
            }
        },
        build: {
            rollupOptions: {
                output: {
                    manualChunks: {
                        react: ['react', 'react-dom', 'react-router-dom'],
                        mui: ['@mui/material'],
                        charts: ['recharts']
                    }
                }
            }
        }
    };
})

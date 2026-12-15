import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig, loadEnv } from 'vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), 'VITE_');
    const inSail = process.env.LARAVEL_SAIL === '1';

    return {
        plugins: [laravel({ input: 'resources/js/app.ts', refresh: true }), vue()],
        server: {
            host: inSail ? '0.0.0.0' : 'localhost',
            hmr: inSail ? { host: 'localhost' } : undefined,
            port: Number(env.VITE_PORT ?? 5173),
            strictPort: true,
        },
    };
});

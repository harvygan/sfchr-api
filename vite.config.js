import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.js'],
      refresh: true,
    }),
  ],

  server: {
    host: true,
    port: 5175,        // IMPORTANT: match your current Vite port
    strictPort: true,  // IMPORTANT: don't auto-change ports
    cors: true,        // IMPORTANT: fixes CORS

    hmr: {
<<<<<<< HEAD
      host: 'localhost',
=======
      host: '192.168.254.109', 
>>>>>>> 27e3799cd45fa5292bd98828724e079ce4e641d6
      port: 5175,
    },
  },
});

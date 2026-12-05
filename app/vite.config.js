import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  resolve: {
    // '@' pointe toujours sur src/ : plus de '../../' qui s'allongent
    // quand on descend dans features/xxx/
    // `__dirname` n'existe pas dans un module ES : on part de l'URL du fichier.
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
})

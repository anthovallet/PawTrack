import { useState } from 'react'

const STORAGE_KEY = 'theme'

/**
 * Thème clair ou sombre.
 *
 * Le thème de départ est déjà posé sur <html> par le script de index.html : le
 * hook se contente de le lire. Changer de thème est une action de l'utilisateur,
 * donc tout se passe dans le gestionnaire de clic, sans effet.
 *
 * @returns {{theme: 'light'|'dark', toggleTheme: () => void}}
 */
export function useTheme() {
  const [theme, setTheme] = useState(() =>
    document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light',
  )

  function toggleTheme() {
    const next = theme === 'dark' ? 'light' : 'dark'

    document.documentElement.dataset.theme = next
    try {
      localStorage.setItem(STORAGE_KEY, next)
    } catch {
      // Stockage bloqué : le choix vaut pour cette visite seulement.
    }
    setTheme(next)
  }

  return { theme, toggleTheme }
}

import { useState, useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import FlashMessage from '@/components/ui/FlashMessage'
import Header from './Header'

/**
 * Coque commune à toutes les pages : en-tête, message flash transporté par
 * navigate('/x', { state: { flash } }), puis rend la page courante.
 */
function Layout() {
  const location = useLocation()
  // Chaque navigation a une `key` unique : fermer un flash, c'est retenir la clé
  // de la navigation qui l'a apporté.
  const [dismissedKey, setDismissedKey] = useState(null)

  // État dérivé : le flash est lu dans la navigation courante, pas recopié
  // dans un state par un effet.
  const flash = location.key !== dismissedKey ? location.state?.flash : null

  useEffect(() => {
    // Effet légitime, il touche l'historique du navigateur : le flash est retiré
    // pour qu'un rafraîchissement ou un retour arrière ne le réaffiche pas.
    if (location.state?.flash) {
      window.history.replaceState({}, '')
    }
  }, [location])

  return (
    <>
      {flash && (
        <FlashMessage
          type={flash.type}
          message={flash.message}
          onClose={() => setDismissedKey(location.key)}
        />
      )}

      <Header />

      <main>
        <Outlet />
      </main>
    </>
  )
}

export default Layout

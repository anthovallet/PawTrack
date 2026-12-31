import { useState, useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import FlashMessage from '@/components/ui/FlashMessage'
import Header from './Header'
import styles from './Layout.module.css'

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
  // dans un state par un effet. Il disparaît donc à la navigation suivante, ce
  // qui est voulu : un message concerne la page où il arrive.
  const flash = location.key !== dismissedKey ? location.state?.flash : null

  useEffect(() => {
    // Effet légitime, il touche l'historique du navigateur : le flash est retiré
    // pour qu'un rafraîchissement ou un retour arrière ne le réaffiche pas.
    // Seul `usr` (le state de navigate) est vidé : React Router range aussi
    // dans l'historique la clé et la position de l'entrée, qu'il faut garder.
    if (location.state?.flash) {
      window.history.replaceState({ ...window.history.state, usr: null }, '')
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

      <main className={styles.main}>
        <Outlet />
      </main>
    </>
  )
}

export default Layout

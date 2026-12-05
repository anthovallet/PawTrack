import ButtonLink from '@/components/ui/ButtonLink'
import Icon from '@/components/ui/Icon'
import { useAuth } from '@/context/AuthContext'
import UserMenu from '@/features/auth/UserMenu'
import Logo from './Logo'
import styles from './Header.module.css'

/**
 * Bandeau commun à toutes les pages : le logo, puis le menu du compte ou les
 * accès connexion et inscription.
 */
function Header() {
  const { user, loading } = useAuth()

  return (
    <header className={styles.header}>
      <Logo />

      {/* Rien tant que /api/me n'a pas répondu : sinon les boutons visiteur
          s'afficheraient une fraction de seconde chez un utilisateur connecté. */}
      {!loading &&
        (user ? (
          <UserMenu />
        ) : (
          <nav className={styles.guestNav} aria-label="Compte">
            <ButtonLink to="/login" variant="secondary" icon={<Icon name="login" />}>
              Connexion
            </ButtonLink>
            <ButtonLink to="/register" icon={<Icon name="register" />}>
              Inscription
            </ButtonLink>
          </nav>
        ))}
    </header>
  )
}

export default Header

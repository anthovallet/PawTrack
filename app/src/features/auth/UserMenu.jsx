import Dropdown from '@/components/ui/Dropdown'
import DropdownItem from '@/components/ui/DropdownItem'
import Icon from '@/components/ui/Icon'
import { useAuth } from '@/context/AuthContext'
import { useMutation } from '@/hooks/useMutation'
import { useTheme } from '@/hooks/useTheme'
import styles from './UserMenu.module.css'

/**
 * Menu de l'utilisateur connecté : thème et déconnexion.
 *
 * Après la déconnexion, aucune navigation ici : `user` passe à null et
 * ProtectedRoute redirige.
 */
function UserMenu() {
  const { user, logout } = useAuth()
  const { theme, toggleTheme } = useTheme()
  const { mutate: logoutNow, submitting, error } = useMutation(logout)

  // Les comptes créés avant l'inscription n'ont pas de prénom.
  const name = user.firstName || user.email
  const nextTheme = theme === 'dark' ? 'light' : 'dark'

  return (
    <div className={styles.userMenu}>
      {error && (
        <p role="alert" className={styles.error}>
          La déconnexion a échoué, réessayez.
        </p>
      )}

      <Dropdown
        label={
          <>
            <Icon name="user" />
            <span className={styles.name}>{name}</span>
          </>
        }
      >
        <DropdownItem icon={<Icon name={nextTheme} />} onClick={toggleTheme}>
          {nextTheme === 'dark' ? 'Mode sombre' : 'Mode clair'}
        </DropdownItem>
        <DropdownItem icon={<Icon name="logout" />} disabled={submitting} onClick={() => logoutNow()}>
          Se déconnecter
        </DropdownItem>
      </Dropdown>
    </div>
  )
}

export default UserMenu

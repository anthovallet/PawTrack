import Button from '@/components/ui/Button'
import Icon from '@/components/ui/Icon'
import { useAuth } from '@/context/AuthContext'
import { useMutation } from '@/hooks/useMutation'
import styles from './LogoutButton.module.css'

/**
 * Bouton de déconnexion. Aucune navigation ici : une fois l'utilisateur retiré
 * du contexte, ProtectedRoute redirige vers /login.
 */
function LogoutButton() {
  const { logout } = useAuth()
  const { mutate, submitting, error } = useMutation(logout)

  return (
    <div className={styles.logout}>
      {error && (
        <p role="alert" className={styles.error}>
          La déconnexion a échoué, réessaie.
        </p>
      )}

      <Button
        variant="secondary"
        icon={<Icon name="logout" />}
        disabled={submitting}
        onClick={() => mutate()}
      >
        {submitting ? 'Déconnexion…' : 'Se déconnecter'}
      </Button>
    </div>
  )
}

export default LogoutButton

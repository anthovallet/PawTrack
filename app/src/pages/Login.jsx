import { useForm } from 'react-hook-form'
import { Link } from 'react-router-dom'
import Button from '@/components/ui/Button'
import Field from '@/components/ui/Field'
import Icon from '@/components/ui/Icon'
import { useAuth } from '@/context/AuthContext'
import { useMutation } from '@/hooks/useMutation'
import formStyles from '@/styles/forms.module.css'
import styles from './Auth.module.css'

/**
 * Connexion. Aucune redirection ici : dès que `user` est rempli, GuestRoute
 * envoie vers le tableau de bord.
 */
function Login() {
  const { login } = useAuth()
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm()

  const { mutate, submitting, error } = useMutation(({ email, password }) => login(email, password))

  return (
    <section className={styles.page}>
      <div className={styles.card}>
        <h1 className={styles.title}>Connexion</h1>
        <p className={styles.intro}>Retrouvez le carnet de santé de vos animaux.</p>

        <form onSubmit={handleSubmit(mutate)} className={formStyles.form} noValidate>
          {error && (
            <p role="alert" className={formStyles.submitError}>
              {error}
            </p>
          )}

          <Field label="Email" error={errors.email}>
            <input
              type="email"
              autoComplete="email"
              placeholder="vous@exemple.com"
              {...register('email', { required: "L'email est requis" })}
            />
          </Field>

          <Field label="Mot de passe" error={errors.password}>
            <input
              type="password"
              autoComplete="current-password"
              {...register('password', { required: 'Le mot de passe est requis' })}
            />
          </Field>

          <div className={styles.submit}>
            <Button type="submit" icon={<Icon name="login" />} disabled={submitting}>
              {submitting ? 'Connexion…' : 'Se connecter'}
            </Button>
          </div>
        </form>

        <p className={styles.switch}>
          Pas encore de compte ? <Link to="/register">Inscrivez-vous</Link>
        </p>
      </div>
    </section>
  )
}

export default Login

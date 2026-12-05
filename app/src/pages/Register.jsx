import { useForm } from 'react-hook-form'
import { Link } from 'react-router-dom'
import Button from '@/components/ui/Button'
import Field from '@/components/ui/Field'
import Icon from '@/components/ui/Icon'
import { useAuth } from '@/context/AuthContext'
import { useMutation } from '@/hooks/useMutation'
import formStyles from '@/styles/forms.module.css'
import styles from './Auth.module.css'

/** Mot de passe minimal, identique à la contrainte de l'API. */
const PASSWORD_MIN_LENGTH = 8

/** Nom du champ API → nom du champ du formulaire, pour placer chaque erreur 422. */
const FIELD_BY_PROPERTY = {
  firstName: 'firstName',
  email: 'email',
  plainPassword: 'password',
}

/**
 * Inscription, suivie d'une connexion automatique. Comme pour la connexion,
 * GuestRoute redirige dès que `user` est rempli.
 */
function Register() {
  // `register` désigne déjà la fonction de React Hook Form, d'où le renommage.
  const { register: createAccount } = useAuth()
  const {
    register,
    handleSubmit,
    setError,
    getValues,
    formState: { errors },
  } = useForm()

  const { mutate, submitting, error } = useMutation(async (data) => {
    try {
      await createAccount(data)
    } catch (err) {
      // Les erreurs de validation de l'API s'affichent sous leur champ, comme
      // celles du front : l'utilisateur ne voit pas la différence.
      const fieldErrors = (err.violations ?? []).filter((v) => FIELD_BY_PROPERTY[v.propertyPath])
      fieldErrors.forEach((v) => setError(FIELD_BY_PROPERTY[v.propertyPath], { message: v.message }))

      if (fieldErrors.length > 0) {
        throw new Error('Corrigez les champs signalés.', { cause: err })
      }
      throw err
    }
  })

  return (
    <section className={styles.page}>
      <div className={styles.card}>
        <h1 className={styles.title}>Créer un compte</h1>
        <p className={styles.intro}>Quelques secondes, et le carnet de santé est prêt.</p>

        <form onSubmit={handleSubmit(mutate)} className={formStyles.form} noValidate>
          {error && (
            <p role="alert" className={formStyles.submitError}>
              {error}
            </p>
          )}

          <Field label="Prénom" error={errors.firstName}>
            <input
              type="text"
              autoComplete="given-name"
              {...register('firstName', {
                required: 'Le prénom est requis',
                maxLength: { value: 100, message: '100 caractères au maximum' },
              })}
            />
          </Field>

          <Field label="Email" error={errors.email}>
            <input
              type="email"
              autoComplete="email"
              placeholder="vous@exemple.com"
              {...register('email', { required: "L'email est requis" })}
            />
          </Field>

          <Field label="Mot de passe" error={errors.password} hint={`Au moins ${PASSWORD_MIN_LENGTH} caractères.`}>
            <input
              type="password"
              autoComplete="new-password"
              {...register('password', {
                required: 'Le mot de passe est requis',
                minLength: {
                  value: PASSWORD_MIN_LENGTH,
                  message: `Au moins ${PASSWORD_MIN_LENGTH} caractères`,
                },
              })}
            />
          </Field>

          <Field label="Confirmation du mot de passe" error={errors.passwordConfirm}>
            <input
              type="password"
              autoComplete="new-password"
              {...register('passwordConfirm', {
                // `validate` reçoit la valeur du champ ; getValues lit les autres.
                validate: (value) =>
                  value === getValues('password') || 'Les mots de passe ne correspondent pas',
              })}
            />
          </Field>

          <div className={styles.submit}>
            <Button type="submit" icon={<Icon name="register" />} disabled={submitting}>
              {submitting ? 'Création…' : 'Créer mon compte'}
            </Button>
          </div>
        </form>

        <p className={styles.switch}>
          Déjà un compte ? <Link to="/login">Connectez-vous</Link>
        </p>
      </div>
    </section>
  )
}

export default Register

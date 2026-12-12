import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { useApi } from '@/hooks/useApi'
import { useMutation } from '@/hooks/useMutation'
import { apiDelete, apiPatch, apiPost } from '@/api'
import Button from '@/components/ui/Button'
import ConfirmDialog from '@/components/ui/ConfirmDialog'
import Field from '@/components/ui/Field'
import Icon from '@/components/ui/Icon'
import styles from '@/styles/forms.module.css'
import { toDateInput, todayInput } from '@/utils/dates'

/**
 * Formulaire d'un animal, en création ou en édition.
 *
 * @param {{
 *   animal?: object,
 *   onSuccess: (animal: object) => void,
 *   onDeleted?: () => void
 * }} props
 */
function AnimalForm({ animal, onSuccess, onDeleted }) {
  const isEdit = Boolean(animal)
  const [confirmingDelete, setConfirmingDelete] = useState(false)

  const {
    register,
    handleSubmit,
    control,
    resetField,
    setError,
    formState: { errors },
  } = useForm({
    // Les <select> manipulent des chaînes : un id numérique ne retrouverait
    // pas son <option>.
    defaultValues: {
      name: animal?.name ?? '',
      animalType: animal ? String(animal.animalType.id) : '',
      breed: animal?.breed ? String(animal.breed.id) : '',
      gender: animal?.gender ?? '',
      birthdate: toDateInput(animal?.birthdate),
    },
  })

  const today = todayInput()

  const { data: animalTypes } = useApi('/api/animal_types')

  // L'abonnement au champ espèce provoque le re-rendu qui recalcule le chemin
  // des races ci-dessous. useWatch plutôt que watch() : l'abonnement reste
  // local au composant au lieu de re-rendre tout le formulaire.
  const animalTypeId = useWatch({ control, name: 'animalType' })

  // Tant qu'aucune espèce n'est choisie, le hook reste en veille (path null).
  const { data: breeds, loading: breedsLoading } = useApi(
    animalTypeId ? `/api/breeds?animalType=${animalTypeId}` : null,
  )

  const { mutate, submitting, error: submitError } = useMutation(
    (body) => (isEdit ? apiPatch(`/api/animals/${animal.id}`, body) : apiPost('/api/animals', body)),
    { onSuccess, setError, fields: ['name', 'animalType', 'breed', 'gender', 'birthdate'] },
  )

  const { mutate: remove, submitting: deleting, error: deleteError } = useMutation(
    () => apiDelete(`/api/animals/${animal.id}`),
    { onSuccess: onDeleted },
  )

  // La race enregistrée sert d'option de départ : sans elle, le <select> serait
  // monté avant l'arrivée de la liste des races et perdrait sa valeur. Quand la
  // liste arrive, l'<option> de même `key` est conservée, la sélection aussi.
  const breedOptions = breeds ?? (animal?.breed ? [animal.breed] : [])

  function onSubmit(data) {
    mutate({
      name: data.name,
      // Les <option> portent l'identifiant brut, nécessaire au filtre
      // ?animalType= ; l'IRI est reconstruite au moment de l'envoi.
      animalType: `/api/animal_types/${data.animalType}`,
      breed: data.breed ? `/api/breeds/${data.breed}` : null,
      gender: data.gender,
      birthdate: data.birthdate,
      // `owner` est volontairement absent : AnimalProcessor l'affecte côté
      // serveur à partir de l'utilisateur authentifié.
    })
  }

  if (confirmingDelete) {
    return (
      <ConfirmDialog
        title={`Supprimer ${animal.name} ?`}
        detail="Son carnet médical, ses automatisations, ses rappels et ses pesées seront définitivement effacés."
        onConfirm={remove}
        onCancel={() => setConfirmingDelete(false)}
        submitting={deleting}
        error={deleteError}
      />
    )
  }

  // Le <select> d'espèce ne retrouverait pas sa valeur par défaut avant
  // l'arrivée de ses <option>.
  if (!animalTypes) return <p className={styles.loading}>Chargement…</p>

  return (
    <form onSubmit={handleSubmit(onSubmit)} className={styles.form}>
      <Field label="Nom" error={errors.name}>
        <input
          type="text"
          placeholder="Ex : Vangogh"
          {...register('name', { required: 'Le nom est requis' })}
        />
      </Field>

      <Field label="Espèce" error={errors.animalType}>
        <select
          {...register('animalType', {
            required: "Choisis une espèce",
            // Sans ce reset, une race sélectionnée pour l'espèce précédente
            // resterait dans le formulaire après changement d'espèce.
            // `defaultValue: ''` : en édition, revenir à la race enregistrée
            // proposerait une race d'une autre espèce.
            onChange: () => resetField('breed', { defaultValue: '' }),
          })}
        >
          <option value="">— Choisir —</option>
          {animalTypes?.map((type) => (
            <option key={type.id} value={type.id}>
              {type.name}
            </option>
          ))}
        </select>
      </Field>

      <Field label="Race (facultatif)" error={errors.breed}>
        <select {...register('breed')} disabled={!animalTypeId || breedsLoading}>
          <option value="">
            {!animalTypeId
              ? '— Choisis d’abord une espèce —'
              : breedsLoading
                ? 'Chargement…'
                : '— Aucune / inconnue —'}
          </option>
          {breedOptions.map((breed) => (
            <option key={breed.id} value={breed.id}>
              {breed.name}
            </option>
          ))}
        </select>
      </Field>

      <Field label="Sexe" error={errors.gender}>
        <select {...register('gender', { required: 'Choisis un sexe' })}>
          <option value="">— Choisir —</option>
          <option value="M">Mâle</option>
          <option value="F">Femelle</option>
        </select>
      </Field>

      <Field label="Date de naissance" error={errors.birthdate}>
        <input
          type="date"
          max={today}
          {...register('birthdate', {
            required: 'La date de naissance est requise',
            // L'attribut `max` ne contraint que le sélecteur natif : la saisie
            // clavier doit être revalidée.
            validate: (value) =>
              value <= today || 'La date ne peut pas être dans le futur',
          })}
        />
      </Field>

      {submitError && <p className={styles.submitError}>{submitError}</p>}

      <Button type="submit" disabled={submitting}>
        {submitting ? 'Enregistrement…' : isEdit ? 'Enregistrer' : "Créer l'animal"}
      </Button>

      {isEdit && (
        <button
          type="button"
          className={styles.deleteLink}
          onClick={() => setConfirmingDelete(true)}
        >
          <Icon name="delete" />
          Supprimer cet animal
        </button>
      )}
    </form>
  )
}

export default AnimalForm

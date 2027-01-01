import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { useApi } from '@/hooks/useApi'
import { useMutation } from '@/hooks/useMutation'
import { apiPost, apiPatch, apiDelete } from '@/api'
import Button from '@/components/ui/Button'
import ConfirmDialog from '@/components/ui/ConfirmDialog'
import Field from '@/components/ui/Field'
import Icon from '@/components/ui/Icon'
import styles from '@/styles/forms.module.css'
import { toDateInput, todayInput } from '@/utils/dates'

const PLAN_LOCKED_HINT = 'Fixé par le soin récurrent dont cette échéance est issue.'

/**
 * Formulaire d'un événement médical, en création ou en édition.
 *
 * `animalTypeIri` filtre les protections proposées sur l'espèce de l'animal.
 *
 * @param {{
 *   animalId: string,
 *   animalTypeIri?: string,
 *   medicalEvent?: object,
 *   onSuccess: (medicalEvent: object) => void
 * }} props `medicalEvent` absent = création (POST), présent = édition (PATCH).
 */
function EventForm({ animalId, animalTypeIri, medicalEvent, onSuccess }) {
  const isEdit = Boolean(medicalEvent)

  // Une échéance engendrée par un soin récurrent tient de lui son type et sa
  // protection : l'API refuse de les changer (422), on les verrouille ici aussi.
  const fromPlan = Boolean(medicalEvent?.medicalPlan)

  // La confirmation remplace le formulaire dans la modale déjà ouverte, plutôt
  // que d'en empiler une seconde.
  const [confirmingDelete, setConfirmingDelete] = useState(false)

  const {
    register,
    handleSubmit,
    control,
    setError,
    formState: { errors },
  } = useForm({
    // Équivalent React du `createForm(EventType::class, $event)` de Symfony :
    // le même formulaire part vide ou pré-rempli selon l'entité qu'on lui donne.
    defaultValues: {
      name: medicalEvent?.name ?? '',
      medicalType: medicalEvent ? String(medicalEvent.medicalType.id) : '',
      // Chaîne vide = « aucune » : une visite de contrôle ne protège de rien.
      protection: medicalEvent?.protection ? String(medicalEvent.protection.id) : '',
      date: toDateInput(medicalEvent?.date),
      description: medicalEvent?.description ?? '',
      isDone: medicalEvent?.isDone ?? false,
      doneAt: toDateInput(medicalEvent?.doneAt) || todayInput(),
    },
  })

  const isDone = useWatch({ control, name: 'isDone' })
  const protectionId = useWatch({ control, name: 'protection' })

  const { data: types } = useApi('/api/medical_types')
  const { data: protections } = useApi(`/api/protections?animalTypes=${animalTypeIri}`)

  const selectedProtection = protections?.find((p) => String(p.id) === protectionId)

  const { mutate, submitting, error: submitError } = useMutation(
    (body) =>
      isEdit
        ? apiPatch(`/api/medical_events/${medicalEvent.id}`, body)
        : apiPost('/api/medical_events', body),
    {
      onSuccess,
      setError,
      fields: ['name', 'medicalType', 'protection', 'date', 'description', 'isDone', 'doneAt'],
    },
  )

  // Une seconde mutation, avec son propre `submitting` et sa propre erreur :
  // mutualiser les deux ferait clignoter « Enregistrement… » pendant une
  // suppression, et afficherait l'erreur de l'une sous le bouton de l'autre.
  const { mutate: remove, submitting: deleting, error: deleteError } = useMutation(
    () => apiDelete(`/api/medical_events/${medicalEvent.id}`),
    { onSuccess },
  )

  function onSubmit(data) {
    mutate({
      name: data.name,
      // Champs verrouillés : `disabled` les rend `undefined` à la soumission,
      // on ne les envoie donc pas. Le PATCH les laisse alors inchangés.
      ...(!fromPlan && {
        medicalType: `/api/medical_types/${data.medicalType}`,
        protection: data.protection ? `/api/protections/${data.protection}` : null,
      }),
      // L'animal ne se choisit pas dans ce formulaire : il vient de la fiche, et
      // n'a de sens qu'à la création. Comme dans PlanForm.
      ...(!isEdit && { animal: `/api/animals/${animalId}` }),
      date: data.date,
      isDone: data.isDone,
      // Chaîne vide → null : on efface la valeur côté API plutôt que d'y
      // stocker une chaîne vide qui se ferait passer pour une description.
      description: data.description || null,
      // Facultatif côté API : omis, le processor retombe sur maintenant.
      doneAt: data.doneAt || null,
    })
  }

  if (confirmingDelete) {
    return (
      <ConfirmDialog
        title={`Supprimer « ${medicalEvent.name} » ?`}
        detail="Cet élément et son compte-rendu seront définitivement effacés du carnet."
        onConfirm={remove}
        onCancel={() => setConfirmingDelete(false)}
        submitting={deleting}
        error={deleteError}
      />
    )
  }

  // Le <select> ne peut pas retrouver sa valeur par défaut tant que ses <option>
  // n'existent pas : on attend les deux référentiels avant de monter le formulaire.
  if (!types || !protections) return <p className={styles.loading}>Chargement…</p>

  return (
    <form onSubmit={handleSubmit(onSubmit)} className={styles.form}>
      <Field label="Nom" error={errors.name}>
        <input
          type="text"
          placeholder="Ex : Rappel vaccin"
          {...register('name', { required: 'Le nom est requis' })}
        />
      </Field>

      <Field label="Type" error={errors.medicalType} hint={fromPlan ? PLAN_LOCKED_HINT : undefined}>
        <select {...register('medicalType', { required: 'Choisis un type', disabled: fromPlan })}>
          <option value="">— Choisir —</option>
          {types.map((type) => (
            <option key={type.id} value={type.id}>
              {type.name}
            </option>
          ))}
        </select>
      </Field>

      <Field
        label="Protection (facultatif)"
        error={errors.protection}
        hint={fromPlan ? PLAN_LOCKED_HINT : selectedProtection?.description}
      >
        <select {...register('protection', { disabled: fromPlan })}>
          <option value="">— Aucune —</option>
          {protections.map((protection) => (
            <option key={protection.id} value={protection.id}>
              {protection.name}
            </option>
          ))}
        </select>
      </Field>

      <Field label="Date prévue" error={errors.date}>
        <input type="date" {...register('date', { required: 'La date est requise' })} />
      </Field>

      <Field label="Description (facultatif)" error={errors.description}>
        <textarea
          rows={4}
          placeholder="Compte-rendu, traitement prescrit, effets constatés…"
          {...register('description')}
        />
      </Field>

      <label className={styles.checkbox}>
        <input type="checkbox" {...register('isDone')} />
        <span>C’est fait</span>
      </label>
      {errors.isDone && <p className={styles.fieldError}>{errors.isDone.message}</p>}

      {isDone && (
        <Field label="Fait le" error={errors.doneAt}>
          <input
            type="date"
            {...register('doneAt', {
              required: 'Indique quand ça a été fait',
            })}
          />
        </Field>
      )}

      {submitError && <p className={styles.submitError}>{submitError}</p>}

      <Button type="submit" disabled={submitting}>
        {submitting ? 'Enregistrement…' : isEdit ? 'Enregistrer' : 'Ajouter'}
      </Button>

      {/* Rien à supprimer tant que l'élément n'existe pas. Volontairement en
          retrait du bouton principal : une action destructrice ne doit pas
          avoir le même poids visuel que l'action attendue. */}
      {isEdit && (
        <button
          type="button"
          className={styles.deleteLink}
          onClick={() => setConfirmingDelete(true)}
        >
          <Icon name="delete" />
          Supprimer cet élément
        </button>
      )}
    </form>
  )
}

export default EventForm

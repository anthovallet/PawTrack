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

const UNITS = [
  { value: 'day', label: 'jour(s)' },
  { value: 'week', label: 'semaine(s)' },
  { value: 'month', label: 'mois' },
  { value: 'year', label: 'an(s)' },
]

const LOCKED_HINT = 'Fixé à la création du soin récurrent.'

/**
 * Formulaire d'un soin récurrent (MedicalPlan), en création ou en édition.
 *
 * En édition, le type et la protection sont verrouillés : ils définissent la
 * série, et l'API refuse de les changer (422, MedicalPlanProcessor). La première
 * échéance l'est aussi dès que le soin a été réalisé une fois.
 *
 * @param {{
 *   animalId: string,
 *   animalTypeIri: string,
 *   medicalPlan?: object,
 *   onSuccess: (plan: object) => void,
 *   onDeleted?: () => void
 * }} props `medicalPlan` absent = création (POST), présent = édition (PATCH).
 */
function PlanForm({ animalId, animalTypeIri, medicalPlan, onSuccess, onDeleted }) {
  const isEdit = Boolean(medicalPlan)

  // Après la première réalisation, la série suit `lastExecutedAt` : modifier
  // `startsAt` n'aurait plus d'effet, et l'API le refuse.
  const startsAtLocked = isEdit && medicalPlan.lastExecutedAt != null

  // La confirmation remplace le formulaire dans la modale déjà ouverte.
  const [confirmingDelete, setConfirmingDelete] = useState(false)

  const {
    register,
    handleSubmit,
    control,
    setValue,
    getValues,
    setError,
    formState: { errors },
  } = useForm({
    defaultValues: {
      name: medicalPlan?.name ?? '',
      medicalType: medicalPlan ? String(medicalPlan.medicalType.id) : '',
      protection: medicalPlan?.protection ? String(medicalPlan.protection.id) : '',
      frequency: medicalPlan?.frequency ?? 'day',
      frequencyValue: medicalPlan?.frequencyValue ?? '',
      startsAt: toDateInput(medicalPlan?.startsAt) || todayInput(),
    },
  })

  const protectionId = useWatch({ control, name: 'protection' })

  const { data: types } = useApi('/api/medical_types')
  const { data: protections } = useApi(`/api/protections?animalTypes=${animalTypeIri}`)

  // Valeurs enregistrées en options de départ : sans elles, les <select>
  // seraient montés avant l'arrivée des listes et perdraient leur valeur.
  const typeOptions = types ?? (medicalPlan ? [medicalPlan.medicalType] : [])
  const protectionOptions = protections ?? (medicalPlan?.protection ? [medicalPlan.protection] : [])

  const selectedProtection = protections?.find((p) => String(p.id) === protectionId)

  /**
   * Choisir une protection pré-remplit le rythme depuis le référentiel. Simples
   * défauts : l'utilisateur reste libre de les modifier ensuite.
   */
  function applyProtectionDefaults(event) {
    const protection = protections?.find((p) => String(p.id) === event.target.value)

    if (!protection) return

    setValue('frequency', protection.defaultFrequency)
    setValue('frequencyValue', protection.defaultFrequencyValue)

    // Champ libre : jamais écrasé s'il a déjà été rempli.
    if (!getValues('name')) {
      setValue('name', protection.name)
    }
  }

  const { mutate, submitting, error: submitError } = useMutation(
    (body) =>
      isEdit
        ? apiPatch(`/api/medical_plans/${medicalPlan.id}`, body)
        : apiPost('/api/medical_plans', body),
    {
      onSuccess,
      setError,
      fields: ['name', 'medicalType', 'protection', 'frequency', 'frequencyValue', 'startsAt'],
    },
  )

  // Mutation séparée : son propre état d'envoi et sa propre erreur.
  const { mutate: remove, submitting: deleting, error: deleteError } = useMutation(
    () => apiDelete(`/api/medical_plans/${medicalPlan.id}`),
    { onSuccess: onDeleted },
  )

  function onSubmit(data) {
    const rhythm = {
      name: data.name,
      frequency: data.frequency,
      frequencyValue: data.frequencyValue,
    }

    if (isEdit) {
      // Un champ `disabled` de React Hook Form vaut `undefined` à la soumission :
      // on n'envoie que ce qui reste modifiable.
      mutate(startsAtLocked ? rhythm : { ...rhythm, startsAt: data.startsAt })
      return
    }

    mutate({
      ...rhythm,
      medicalType: `/api/medical_types/${data.medicalType}`,
      protection: data.protection ? `/api/protections/${data.protection}` : null,
      animal: `/api/animals/${animalId}`,
      startsAt: data.startsAt,
    })
  }

  if (confirmingDelete) {
    return (
      <ConfirmDialog
        title={`Supprimer l'automatisation « ${medicalPlan.name} » ?`}
        // Le serveur supprime l'échéance ouverte et détache les échéances
        // faites : c'est ce que l'utilisateur doit savoir avant de confirmer.
        detail="Sa prochaine échéance et ses rappels seront supprimés. Les soins déjà faits restent dans l'historique."
        onConfirm={remove}
        onCancel={() => setConfirmingDelete(false)}
        submitting={deleting}
        error={deleteError}
      />
    )
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className={styles.form}>
      <Field label="Nom" error={errors.name}>
        <input
          type="text"
          placeholder="Ex : Vermifuge trimestriel"
          {...register('name', { required: 'Le nom est requis' })}
        />
      </Field>

      <Field label="Type" error={errors.medicalType} hint={isEdit ? LOCKED_HINT : undefined}>
        {/* `disabled` passé à register() et non en attribut : React Hook Form
            sait alors que le champ est inactif et ne le valide pas. */}
        <select {...register('medicalType', { required: 'Choisis un type', disabled: isEdit })}>
          <option value="">— Choisir —</option>
          {typeOptions.map((t) => (
            <option key={t.id} value={t.id}>
              {t.name}
            </option>
          ))}
        </select>
      </Field>

      {/* Avant la fréquence : le choix pré-remplit les deux champs suivants. */}
      <Field
        label="Protection (facultatif)"
        error={errors.protection}
        hint={isEdit ? LOCKED_HINT : selectedProtection?.description}
      >
        <select {...register('protection', { onChange: applyProtectionDefaults, disabled: isEdit })}>
          <option value="">— Aucune —</option>
          {protectionOptions.map((protection) => (
            <option key={protection.id} value={protection.id}>
              {protection.name}
            </option>
          ))}
        </select>
      </Field>

      <Field label="Tous les (nombre)" error={errors.frequencyValue}>
        {/* valueAsNumber : le back attend un entier, pas la chaîne saisie. */}
        <input
          type="number"
          min="1"
          placeholder="3"
          {...register('frequencyValue', {
            required: 'Requis',
            valueAsNumber: true,
            min: { value: 1, message: 'Au moins 1' },
          })}
        />
      </Field>

      <Field label="Unité" error={errors.frequency}>
        <select {...register('frequency', { required: 'Choisis une unité' })}>
          {UNITS.map((u) => (
            <option key={u.value} value={u.value}>
              {u.label}
            </option>
          ))}
        </select>
      </Field>

      <Field
        label="Première échéance le"
        error={errors.startsAt}
        hint={startsAtLocked ? 'Le soin a déjà été fait : la suite se calcule depuis sa dernière réalisation.' : undefined}
      >
        <input
          type="date"
          {...register('startsAt', { required: 'La date est requise', disabled: startsAtLocked })}
        />
      </Field>

      {submitError && <p className={styles.submitError}>{submitError}</p>}

      <Button type="submit" disabled={submitting}>
        {submitting ? 'Enregistrement…' : isEdit ? 'Enregistrer' : 'Ajouter'}
      </Button>

      {isEdit && (
        <button
          type="button"
          className={styles.deleteLink}
          onClick={() => setConfirmingDelete(true)}
        >
          <Icon name="delete" />
          Supprimer cette automatisation
        </button>
      )}
    </form>
  )
}

export default PlanForm

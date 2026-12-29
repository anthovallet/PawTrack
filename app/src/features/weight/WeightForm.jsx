import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useMutation } from '@/hooks/useMutation'
import { apiDelete, apiPatch, apiPost } from '@/api'
import Button from '@/components/ui/Button'
import ConfirmDialog from '@/components/ui/ConfirmDialog'
import Field from '@/components/ui/Field'
import Icon from '@/components/ui/Icon'
import styles from '@/styles/forms.module.css'
import { formatDateLong, toDateInput, todayInput } from '@/utils/dates'
import { formatKg, gramsToKg, kgToGrams } from '@/utils/weight'

const MAX_KG = 2000

/**
 * Formulaire d'une pesée, en création ou en édition, saisie en kilogrammes.
 *
 * @param {{
 *   animalId: string,
 *   birthdate: string,
 *   weightRecord?: {id: number, weight: number, recordedAt: string},
 *   onSuccess: (weightRecord: object) => void,
 *   onDeleted?: () => void
 * }} props
 */
function WeightForm({ animalId, birthdate, weightRecord, onSuccess, onDeleted }) {
  const isEdit = Boolean(weightRecord)
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const today = todayInput()
  const birthDay = toDateInput(birthdate)

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm({
    defaultValues: {
      weight: isEdit ? gramsToKg(weightRecord.weight) : '',
      recordedAt: isEdit ? toDateInput(weightRecord.recordedAt) : today,
    },
  })

  const { mutate, submitting, error: submitError } = useMutation(
    (body) =>
      isEdit
        ? apiPatch(`/api/weight_records/${weightRecord.id}`, body)
        : apiPost('/api/weight_records', body),
    { onSuccess, setError, fields: ['weight', 'recordedAt'] },
  )

  const { mutate: remove, submitting: deleting, error: deleteError } = useMutation(
    () => apiDelete(`/api/weight_records/${weightRecord.id}`),
    { onSuccess: onDeleted },
  )

  function onSubmit(data) {
    mutate({
      // Le formulaire parle en kilos, l'API en grammes : la conversion se fait
      // ici, au moment de l'envoi, et nulle part ailleurs.
      weight: kgToGrams(data.weight),
      recordedAt: data.recordedAt,
      animal: `/api/animals/${animalId}`,
    })
  }

  if (confirmingDelete) {
    return (
      <ConfirmDialog
        title="Supprimer cette pesée ?"
        detail={`${formatKg(weightRecord.weight)}, le ${formatDateLong(weightRecord.recordedAt)}.`}
        onConfirm={remove}
        onCancel={() => setConfirmingDelete(false)}
        submitting={deleting}
        error={deleteError}
      />
    )
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className={styles.form}>
      <Field label="Poids (kg)" error={errors.weight}>
        {/* step : au gramme près, sinon le navigateur refuse les décimales. */}
        <input
          type="number"
          inputMode="decimal"
          step="0.001"
          placeholder="Ex : 4,35"
          {...register('weight', {
            valueAsNumber: true,
            required: 'Le poids est requis',
            validate: {
              positive: (kg) => kgToGrams(kg) > 0 || 'Le poids doit être supérieur à 0',
              max: (kg) => kg <= MAX_KG || `Le poids ne peut pas dépasser ${MAX_KG} kg`,
            },
          })}
        />
      </Field>

      <Field label="Pesé le" error={errors.recordedAt}>
        <input
          type="date"
          min={birthDay}
          max={today}
          {...register('recordedAt', {
            required: 'La date est requise',
            // `min` et `max` ne contraignent que le sélecteur natif, pas la saisie
            // clavier. Au format YYYY-MM-DD, l'ordre du texte est celui des dates.
            validate: {
              notFuture: (value) => value <= today || 'La date ne peut pas être dans le futur',
              afterBirth: (value) => value >= birthDay || 'La date ne peut pas précéder la naissance',
            },
          })}
        />
      </Field>

      {submitError && <p className={styles.submitError}>{submitError}</p>}

      <Button type="submit" disabled={submitting}>
        {submitting ? 'Enregistrement…' : 'Enregistrer la pesée'}
      </Button>

      {isEdit && (
        <button
          type="button"
          className={styles.deleteLink}
          onClick={() => setConfirmingDelete(true)}
        >
          <Icon name="delete" />
          Supprimer cette pesée
        </button>
      )}
    </form>
  )
}

export default WeightForm

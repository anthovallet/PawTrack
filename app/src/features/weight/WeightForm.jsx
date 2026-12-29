import { useForm } from 'react-hook-form'
import { useMutation } from '@/hooks/useMutation'
import { apiPost } from '@/api'
import Button from '@/components/ui/Button'
import Field from '@/components/ui/Field'
import styles from '@/styles/forms.module.css'
import { todayInput } from '@/utils/dates'
import { kgToGrams } from '@/utils/weight'

const MAX_KG = 2000

/**
 * Formulaire d'ajout d'une pesée, saisie en kilogrammes.
 *
 * @param {{animalId: string, onSuccess: (weightRecord: object) => void}} props
 */
function WeightForm({ animalId, onSuccess }) {
  const today = todayInput()

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm({ defaultValues: { weight: '', recordedAt: today } })

  const { mutate, submitting, error: submitError } = useMutation(
    (body) => apiPost('/api/weight_records', body),
    { onSuccess, setError, fields: ['weight', 'recordedAt'] },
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
          max={today}
          {...register('recordedAt', {
            required: 'La date est requise',
            // `max` ne contraint que le sélecteur natif, pas la saisie clavier.
            validate: (value) => value <= today || 'La date ne peut pas être dans le futur',
          })}
        />
      </Field>

      {submitError && <p className={styles.submitError}>{submitError}</p>}

      <Button type="submit" disabled={submitting}>
        {submitting ? 'Enregistrement…' : 'Enregistrer la pesée'}
      </Button>
    </form>
  )
}

export default WeightForm

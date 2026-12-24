import Icon from '@/components/ui/Icon'
import styles from './MedicalPlanList.module.css'

// Accord en genre et en nombre des unités de fréquence.
const UNITS = {
  day: { one: 'jour', many: 'jours', article: 'Tous les' },
  week: { one: 'semaine', many: 'semaines', article: 'Toutes les' },
  month: { one: 'mois', many: 'mois', article: 'Tous les' },
  year: { one: 'an', many: 'ans', article: 'Tous les' },
}

/**
 * Met en forme la fréquence d'un plan : (3, 'month') → "Tous les 3 mois".
 */
function formatFrequency(value, unit) {
  const u = UNITS[unit]
  if (!u) return `${value} ${unit}`
  return value === 1 ? `${u.article} ${u.one}` : `${u.article} ${value} ${u.many}`
}

/**
 * Liste des soins récurrents configurés pour un animal.
 *
 * Avec `onSelect`, chaque ligne devient un bouton : la liste signale le clic,
 * la page décide quoi en faire (data down, events up).
 *
 * @param {{
 *   plans: Array<object>,
 *   onSelect?: (plan: object) => void
 * }} props
 */
function MedicalPlanList({ plans, onSelect }) {
  return (
    <ul className={styles.list}>
      {plans.map((plan) => {
        const content = (
          <>
            <span className={styles.icon}><Icon name="automation" /></span>
            <div className={styles.body}>
              <span className={styles.name}>{plan.name}</span>
              <span className={styles.meta}>
                {plan.medicalType.name} · {formatFrequency(plan.frequencyValue, plan.frequency)}
              </span>
            </div>
          </>
        )

        return (
          <li key={plan.id}>
            {onSelect ? (
              <button
                type="button"
                className={`${styles.item} ${styles.trigger}`}
                onClick={() => onSelect(plan)}
              >
                {content}
              </button>
            ) : (
              <div className={styles.item}>{content}</div>
            )}
          </li>
        )
      })}
    </ul>
  )
}

export default MedicalPlanList

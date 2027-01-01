import Icon from '@/components/ui/Icon'
import styles from './ProtectionStatusList.module.css'
import { formatDate } from '@/utils/dates'

/** Clés alignées sur les constantes STATUS_* de ProtectionStatus côté API. */
const STATUS = {
  expired: { label: 'Expiré', className: 'expired', prefix: 'valable jusqu’au' },
  expiring_soon: { label: 'À renouveler', className: 'soon', prefix: 'avant le' },
  up_to_date: { label: 'À jour', className: 'ok', prefix: 'jusqu’au' },
  never: { label: 'Jamais fait', className: 'never' },
}

// La première à expirer en tête, celles jamais faites à la fin. Les dates ISO se
// comparent comme du texte.
function byExpiry(a, b) {
  if (!a.expiresAt || !b.expiresAt) return Boolean(b.expiresAt) - Boolean(a.expiresAt)
  return a.expiresAt.localeCompare(b.expiresAt)
}

/**
 * État de protection d'un animal, une ligne par protection de son espèce, la
 * plus urgente d'abord.
 *
 * @param {{ statuses: Array<object> }} props
 */
function ProtectionStatusList({ statuses }) {
  return (
    <ul className={styles.list}>
      {/* toSorted copie le tableau : sort() modifierait les données de useApi. */}
      {statuses.toSorted(byExpiry).map((status) => {
        // Repli si l'API ajoute un statut que cette table ne connaît pas.
        const config = STATUS[status.status] ?? STATUS.never

        return (
          <li key={status.id} className={styles.item}>
            <span className={styles.body}>
              <span className={styles.name} title={status.protection.description ?? undefined}>
                {status.protection.name}
              </span>
              {status.expiresAt && config.prefix && (
                <span className={styles.date}>
                  {config.prefix} {formatDate(status.expiresAt)}
                </span>
              )}
            </span>

            {/* Une étiquette seulement quand il y a quelque chose à faire : sur
                une fiche en règle, rien ne doit attirer l'œil. */}
            {config.className === 'ok' ? (
              <Icon name="visit" className={styles.check} role="img" aria-label={config.label} />
            ) : (
              <span className={`${styles.label} ${styles[config.className]}`}>{config.label}</span>
            )}
          </li>
        )
      })}
    </ul>
  )
}

export default ProtectionStatusList

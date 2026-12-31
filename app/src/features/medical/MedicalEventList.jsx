import Icon from '@/components/ui/Icon'
import CalendarDay from './CalendarDay'
import styles from './MedicalEventList.module.css'
import { daysUntil, formatDate, formatDaysUntil, toDateInput } from '@/utils/dates'

// L'échéance passe en orange une semaine avant, en même temps que part le
// premier rappel par e-mail.
const SOON_IN_DAYS = 7

/** Échéance à faire : sa date en feuille de calendrier et le temps restant. */
function TodoContent({ event, type }) {
  // En retard à partir du lendemain : il reste toute la journée pour agir.
  const days = daysUntil(event.date)
  const overdue = days < 0
  const urgency = overdue ? styles.overdue : days <= SOON_IN_DAYS ? styles.soon : ''

  return (
    <>
      <CalendarDay date={event.date} late={overdue} />
      <span className={styles.name}>{event.name}</span>
      <span className={styles.type}>{type}</span>
      <span className={`${styles.when} ${urgency}`}>{formatDaysUntil(event.date)}</span>
    </>
  )
}

/** Événement fait, en une ligne : un historique est long, il doit être dense. */
function DoneContent({ event, type }) {
  // Signalé seulement si la réalisation a glissé par rapport au prévu. Comparaison
  // au JOUR : `doneAt` peut porter l'heure du clic, qui diffère toujours de
  // l'heure prévue.
  const offSchedule = event.doneAt && toDateInput(event.date) !== toDateInput(event.doneAt)

  return (
    <>
      <span className={styles.doneDate}>{formatDate(event.doneAt ?? event.date)}</span>
      <span className={styles.name}>{event.name}</span>
      <span className={styles.type}>{type}</span>
      {offSchedule && <span className={styles.planned}>prévu le {formatDate(event.date)}</span>}
    </>
  )
}

/**
 * Liste d'événements médicaux, utilisée aussi bien sur le tableau de bord que
 * sur la fiche d'un animal.
 *
 * Le composant ne connaît pas l'API : il signale seulement qu'une ligne a été
 * choisie, et laisse le parent décider de la suite.
 *
 * `onValidate` ajoute un raccourci sur les lignes ouvertes, distinct de
 * `onSelect` : la ligne ouvre l'édition, le ✓ enregistre une visite.
 *
 * @param {{
 *   events: Array<object>,
 *   showAnimal?: boolean,
 *   onSelect?: (event: object) => void,
 *   onValidate?: (event: object) => void
 * }} props showAnimal masque le nom de l'animal lorsqu'on est déjà sur sa fiche.
 */
function MedicalEventList({ events, showAnimal = true, onSelect, onValidate }) {
  return (
    <ul className={styles.list}>
      {events.map((event) => {
        const type = showAnimal
          ? `${event.animal.name}, ${event.medicalType.name}`
          : event.medicalType.name
        // Le statut est dérivé de la donnée plutôt que reçu en prop : le
        // composant reste cohérent quel que soit l'écran qui l'utilise.
        const Content = event.isDone ? DoneContent : TodoContent
        const bodyClass = `${styles.body} ${event.isDone ? styles.done : styles.todo}`

        return (
          // Côte à côte et non imbriquées : un <button> dans un <button> est du
          // HTML invalide.
          <li key={event.id} className={styles.item}>
            {onSelect ? (
              <button
                type="button"
                className={`${bodyClass} ${styles.trigger}`}
                onClick={() => onSelect(event)}
              >
                <Content event={event} type={type} />
              </button>
            ) : (
              <div className={bodyClass}>
                <Content event={event} type={type} />
              </div>
            )}

            {onValidate && !event.isDone && (
              <button
                type="button"
                className={styles.validate}
                onClick={() => onValidate(event)}
                title="Marquer comme fait"
                aria-label={`Marquer « ${event.name} » comme fait`}
              >
                <Icon name="check" />
              </button>
            )}
          </li>
        )
      })}
    </ul>
  )
}

export default MedicalEventList

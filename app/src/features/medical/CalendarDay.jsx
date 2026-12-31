import { formatDayParts } from '@/utils/dates'
import styles from './CalendarDay.module.css'

/**
 * Date en feuille de calendrier : le jour en grand, le mois dessous.
 *
 * @param {{ date: string, late?: boolean }} props `late` la passe en rouge.
 */
function CalendarDay({ date, late = false }) {
  const { day, month } = formatDayParts(date)

  return (
    <span className={`${styles.day} ${late ? styles.late : ''}`}>
      <span className={styles.number}>{day}</span>{' '}
      <span className={styles.month}>{month}</span>
    </span>
  )
}

export default CalendarDay

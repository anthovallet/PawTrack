import styles from './demos.module.css'

/** Démonstration : les deux e-mails de rappel, à J-7 puis la veille. */
function ReminderDemo() {
  return (
    <>
      <div className={`${styles.panel} ${styles.appear}`}>
        <p className={styles.mailHead}>
          <strong>PawTrack</strong>
          <small>5 janvier, 8 h</small>
        </p>
        <p>
          <strong>Vaccin rage</strong> pour Vangogh, le 12 janvier (dans 7 jours)
        </p>
      </div>
      <div className={`${styles.panel} ${styles.appear} ${styles.third}`}>
        <p className={styles.mailHead}>
          <strong>PawTrack</strong>
          <small>11 janvier, 8 h</small>
        </p>
        <p>
          <strong>Vaccin rage</strong> pour Vangogh, le 12 janvier (demain)
        </p>
      </div>
    </>
  )
}

export default ReminderDemo

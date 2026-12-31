import styles from './demos.module.css'

/** Démonstration : la prochaine date se calcule depuis le soin réellement fait. */
function RecurrenceDemo() {
  return (
    <div>
      <div className={`${styles.panel} ${styles.dateRow}`}>
        <p>
          <strong>Vermifuge</strong>
          <small>Fait le</small>
        </p>
        <span className={styles.bigDate}>24 décembre</span>
      </div>
      <div className={styles.link}>
        <span className={`${styles.appear} ${styles.second}`}>Tous les 3 mois</span>
      </div>
      <div className={`${styles.panel} ${styles.dateRow} ${styles.appear} ${styles.third}`}>
        <p>
          <strong>Vermifuge</strong>
          <small>À faire le</small>
        </p>
        <span className={styles.bigDate}>24 mars</span>
      </div>
    </div>
  )
}

export default RecurrenceDemo

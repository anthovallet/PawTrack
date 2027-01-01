import styles from './demos.module.css'

/** Démonstration : créer un soin récurrent. */
function PlanDemo() {
  return (
    <div className={styles.panel}>
      <p className={styles.panelTitle}>Nouvelle automatisation</p>
      <p className={`${styles.field} ${styles.appear}`}>
        Protection <span>Vermifuge</span>
      </p>
      <p className={`${styles.field} ${styles.appear} ${styles.second}`}>
        Fréquence <span>Tous les 3 mois</span>
      </p>
      <p className={`${styles.field} ${styles.appear} ${styles.third}`}>
        Première échéance le <span>12 janvier</span>
      </p>
    </div>
  )
}

export default PlanDemo

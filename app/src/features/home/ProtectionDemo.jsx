import Icon from '@/components/ui/Icon'
import styles from './demos.module.css'

/** Démonstration : la protection passe de « À renouveler » à « À jour ». */
function ProtectionDemo() {
  return (
    <div className={styles.panel}>
      <p className={styles.panelTitle}>Protections</p>
      <div className={styles.protection}>
        <strong>Vermifuge</strong>
        <span className={styles.swap}>
          <span className={styles.before}>À renouveler</span>
          <span className={`${styles.upToDate} ${styles.appear} ${styles.third}`}>
            jusqu’au 12 avril <Icon name="visit" />
          </span>
        </span>
      </div>
      <div className={styles.protection}>
        <strong>Vaccin rage</strong>
        <span className={styles.upToDate}>
          jusqu’au 5 juin <Icon name="visit" />
        </span>
      </div>
      <div className={styles.protection}>
        <strong>Vaccin CHP</strong>
        <span className={styles.upToDate}>
          jusqu’au 5 juin <Icon name="visit" />
        </span>
      </div>
    </div>
  )
}

export default ProtectionDemo

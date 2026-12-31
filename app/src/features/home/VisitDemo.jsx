import Icon from '@/components/ui/Icon'
import styles from './demos.module.css'

/** Démonstration : cocher un soin au retour d'une visite. */
function VisitDemo() {
  return (
    <div className={styles.panel}>
      <p className={styles.panelTitle}>Enregistrer une visite</p>
      <p className={styles.field}>
        Fait le <span>12 janvier</span>
      </p>
      <div className={styles.choice}>
        <span className={styles.box}>
          <span className={styles.tick}><Icon name="check" /></span>
        </span>
        <p>
          <strong>Vaccin rage</strong>
          <small>prévu le 12 janvier</small>
        </p>
      </div>
      <div className={styles.choice}>
        <span className={styles.box} />
        <p>
          <strong>Antipuces et tiques</strong>
          <small>prévu le 24 janvier</small>
        </p>
      </div>
      <span className={styles.submit}>Valider (1)</span>
    </div>
  )
}

export default VisitDemo

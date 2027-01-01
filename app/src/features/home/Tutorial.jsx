import { useScrollStep } from '@/hooks/useScrollStep'
import PlanDemo from './PlanDemo'
import ProtectionDemo from './ProtectionDemo'
import RecurrenceDemo from './RecurrenceDemo'
import ReminderDemo from './ReminderDemo'
import VisitDemo from './VisitDemo'
import styles from './Tutorial.module.css'

// Un même soin suivi de bout en bout : les démonstrations partagent ses dates.
const STEPS = [
  {
    title: 'Créez une automatisation',
    text: 'Par exemple « Vermifuge, tous les 3 mois ». Pour un soin unique, ajoutez simplement une échéance.',
    Demo: PlanDemo,
  },
  {
    title: 'Recevez un rappel par e-mail',
    text: 'Une semaine avant pour vous organiser, puis la veille pour ne pas oublier.',
    Demo: ReminderDemo,
  },
  {
    title: 'Validez quand c’est fait',
    text: 'Cochez le soin et indiquez le jour où il a été réalisé. Il est rangé dans son carnet.',
    Demo: VisitDemo,
  },
  {
    title: 'La prochaine échéance se crée',
    text: 'Avec une automatisation, PawTrack compte 3 mois à partir du jour où le soin a vraiment été fait.',
    Demo: RecurrenceDemo,
  },
  {
    title: 'Ses protections se mettent à jour',
    text: 'Si le soin est lié à une protection, sa fiche indique aussitôt jusqu’à quand elle est valable.',
    Demo: ProtectionDemo,
  },
]

/**
 * Le parcours d'un soin en cinq étapes, sur un bloc qui reste fixe pendant que
 * le défilement le fait avancer. Écran trop bas ou animations réduites : le CSS
 * affiche les étapes les unes sous les autres.
 *
 * @param {{ children: React.ReactNode }} props le titre, fixe avec les étapes
 */
function Tutorial({ children }) {
  const { trackRef, pinnedRef, step } = useScrollStep(STEPS.length)

  return (
    <div
      ref={trackRef}
      className={styles.track}
      style={{ '--count': STEPS.length }}
      data-started={step >= 0}
    >
      <div ref={pinnedRef} className={styles.pinned}>
        {children}

        <div className={styles.progress} aria-hidden="true">
          {STEPS.map(({ title }, index) => (
            <span key={title} data-done={index <= step} />
          ))}
        </div>

        <ol className={styles.steps}>
          {STEPS.map(({ title, text, Demo }, index) => (
            <li key={title} className={styles.step} data-active={index === step}>
              <div>
                <h3 className={styles.title}>{title}</h3>
                <div className={styles.fold}>
                  <p className={styles.text}>{text}</p>
                </div>
              </div>
              {/* Illustration : le titre et le texte disent déjà la même chose. */}
              <div className={styles.demo} aria-hidden="true">
                <Demo />
              </div>
            </li>
          ))}
        </ol>
      </div>
    </div>
  )
}

export default Tutorial

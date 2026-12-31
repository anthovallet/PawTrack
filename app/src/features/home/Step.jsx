import Reveal from '@/components/ui/Reveal'
import styles from './Step.module.css'

/**
 * Une étape de l'accueil : l'explication à gauche, sa démonstration à droite.
 * Chacune apparaît quand elle arrive à l'écran, sur mobile l'une après l'autre.
 *
 * @param {{ title: string, text: string, children: React.ReactNode }} props
 */
function Step({ title, text, children }) {
  return (
    <article className={styles.step}>
      <Reveal>
        <h3 className={styles.title}>{title}</h3>
        <p className={styles.text}>{text}</p>
      </Reveal>
      {/* Illustration : le titre et le texte disent déjà la même chose. */}
      <Reveal threshold={0.4} className={styles.demo} aria-hidden="true">
        {children}
      </Reveal>
    </article>
  )
}

export default Step

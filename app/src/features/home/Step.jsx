import { useInView } from '@/hooks/useInView'
import styles from './Step.module.css'

/**
 * Une étape de l'accueil : l'explication à gauche, sa démonstration à droite.
 * La démonstration s'anime quand elle arrive à l'écran.
 *
 * @param {{ title: string, text: string, children: React.ReactNode }} props
 */
function Step({ title, text, children }) {
  const [ref, inView] = useInView()

  return (
    <article className={styles.step}>
      <div>
        <h3 className={styles.title}>{title}</h3>
        <p className={styles.text}>{text}</p>
      </div>
      {/* Illustration : le titre et le texte disent déjà la même chose. */}
      <div ref={ref} className={styles.demo} data-in-view={inView} aria-hidden="true">
        {children}
      </div>
    </article>
  )
}

export default Step

import { useInView } from '@/hooks/useInView'
import styles from './Reveal.module.css'

/**
 * Fait apparaître son contenu quand il arrive à l'écran, une seule fois.
 *
 * `data-in-view` permet au CSS du parent d'enchaîner d'autres animations sur le
 * même déclencheur. Les autres props sont transmises au <div>.
 *
 * @param {{ threshold?: number, className?: string, children: React.ReactNode }} props
 *   `threshold` : part visible qui déclenche l'apparition. À garder bas pour un
 *   bloc haut : plus grand que l'écran, il n'atteindrait jamais une part élevée.
 */
function Reveal({ threshold = 0.15, className = '', children, ...props }) {
  const [ref, inView] = useInView(threshold)

  return (
    <div ref={ref} className={`${styles.reveal} ${className}`} data-in-view={inView} {...props}>
      {children}
    </div>
  )
}

export default Reveal

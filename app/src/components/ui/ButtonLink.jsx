import { Link } from 'react-router-dom'
import styles from './Button.module.css'

/**
 * Lien de navigation habillé comme un Button.
 *
 * Un lien qui change de page reste un <a> (clic molette, nouvel onglet, lecteurs
 * d'écran) : seul son style emprunte celui du bouton.
 *
 * @param {{
 *   to: string,
 *   variant?: 'primary'|'secondary'|'inverse',
 *   icon?: React.ReactNode,
 *   children: React.ReactNode
 * }} props
 */
function ButtonLink({ to, variant = 'primary', icon, children }) {
  const className = [styles.button, styles[variant]].filter(Boolean).join(' ')

  return (
    <Link to={to} className={className}>
      {icon && <span className={styles.icon}>{icon}</span>}
      {children}
    </Link>
  )
}

export default ButtonLink

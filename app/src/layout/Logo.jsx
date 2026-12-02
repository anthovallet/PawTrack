import { Link } from 'react-router-dom'
import styles from './Logo.module.css'

/**
 * Logo PawTrack : patte et nom. Le dessin reprend `currentColor`, il suit donc
 * la couleur d'accent du thème.
 */
function Logo() {
  return (
    <Link to="/" className={styles.logo} aria-label="PawTrack, accueil">
      <svg className={styles.mark} viewBox="0 0 32 32" aria-hidden="true">
        <ellipse cx="7" cy="14" rx="3" ry="3.8" transform="rotate(-20 7 14)" />
        <ellipse cx="12.5" cy="8" rx="3" ry="3.8" transform="rotate(-6 12.5 8)" />
        <ellipse cx="19.5" cy="8" rx="3" ry="3.8" transform="rotate(6 19.5 8)" />
        <ellipse cx="25" cy="14" rx="3" ry="3.8" transform="rotate(20 25 14)" />
        <path d="M16 15c-4.6 0-8.5 5.3-8.5 9.2 0 2.6 2 3.8 4.4 3.8 1.6 0 2.7-.8 4.1-.8s2.5.8 4.1.8c2.4 0 4.4-1.2 4.4-3.8 0-3.9-3.9-9.2-8.5-9.2z" />
      </svg>
      <span className={styles.name}>
        Paw<span className={styles.accent}>Track</span>
      </span>
    </Link>
  )
}

export default Logo

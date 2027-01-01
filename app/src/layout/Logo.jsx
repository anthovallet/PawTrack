import { Link } from 'react-router-dom'
import styles from './Logo.module.css'

/**
 * Logo PawTrack : une patte dont le coussinet est une croix médicale. Même tracé
 * que public/favicon.svg, à modifier ensemble.
 */
function Logo() {
  return (
    <Link to="/" className={styles.logo} aria-label="PawTrack, accueil">
      <svg className={styles.mark} viewBox="0 0 32 32" aria-hidden="true">
        <ellipse cx="4.6" cy="13.4" rx="3.3" ry="4.5" transform="rotate(-24 4.6 13.4)" />
        <ellipse cx="11.3" cy="6.5" rx="3.3" ry="4.5" transform="rotate(-7 11.3 6.5)" />
        <ellipse cx="20.7" cy="6.5" rx="3.3" ry="4.5" transform="rotate(7 20.7 6.5)" />
        <ellipse cx="27.4" cy="13.4" rx="3.3" ry="4.5" transform="rotate(24 27.4 13.4)" />
        <path d="M12.7 16.3a1.9 1.9 0 0 1 1.9-1.9h2.8a1.9 1.9 0 0 1 1.9 1.9v2.5a.5.5 0 0 0 .5.5h2.5a1.9 1.9 0 0 1 1.9 1.9V24a1.9 1.9 0 0 1-1.9 1.9h-2.5a.5.5 0 0 0-.5.5v2.5a1.9 1.9 0 0 1-1.9 1.9h-2.8a1.9 1.9 0 0 1-1.9-1.9v-2.5a.5.5 0 0 0-.5-.5H9.7A1.9 1.9 0 0 1 7.8 24v-2.8a1.9 1.9 0 0 1 1.9-1.9h2.5a.5.5 0 0 0 .5-.5z" />
      </svg>
      PawTrack
    </Link>
  )
}

export default Logo

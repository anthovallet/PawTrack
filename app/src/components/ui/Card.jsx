import styles from './Card.module.css'

/**
 * Panneau de contenu du kit UI.
 *
 * `icon` et `action` reçoivent des nœuds déjà construits plutôt que des données
 * brutes : Card les positionne sans rien connaître du registre d'icônes ni des
 * routes de l'application.
 *
 * @param {{
 *   title?: string,
 *   icon?: React.ReactNode,
 *   action?: React.ReactNode,
 *   children: React.ReactNode
 * }} props
 */
function Card({ title, icon, action, children }) {
  return (
    <section className={styles.card}>
      {(title || action) && (
        <header className={styles.header}>
          {title && (
            <h2 className={styles.title}>
              {icon && <span className={styles.icon}>{icon}</span>}
              {title}
            </h2>
          )}
          {action}
        </header>
      )}

      <div className={styles.body}>{children}</div>
    </section>
  )
}

export default Card

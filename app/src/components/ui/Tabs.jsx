import { useId } from 'react'
import styles from './Tabs.module.css'

/**
 * Barre d'onglets et panneau de l'onglet actif.
 *
 * Composant contrôlé : le parent détient l'onglet actif et fournit en `children`
 * le contenu correspondant.
 *
 * @param {{
 *   label: string,
 *   tabs: {id: string, label: string, icon?: React.ReactNode}[],
 *   active: string,
 *   onChange: (id: string) => void,
 *   panelClassName?: string,
 *   children: React.ReactNode
 * }} props `label` nomme la barre pour les lecteurs d'écran.
 */
function Tabs({ label, tabs, active, onChange, panelClassName = '', children }) {
  // Préfixe unique : deux <Tabs> sur une même page n'auront pas d'id en double.
  const baseId = useId()
  const tabId = (id) => `${baseId}-tab-${id}`
  const panelId = `${baseId}-panel`

  // Au clavier, une barre d'onglets se parcourt aux flèches ; Tab en sort.
  function handleKeyDown(event) {
    // Alt/Cmd + flèche : raccourcis du navigateur (page précédente, suivante).
    if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return

    const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key]
    if (!step) return

    event.preventDefault()
    const current = tabs.findIndex((tab) => tab.id === active)
    // `+ tabs.length` : en JS, -1 % 2 vaut -1 et non 1.
    const next = (current + step + tabs.length) % tabs.length

    onChange(tabs[next].id)
    event.currentTarget.children[next].focus()
  }

  return (
    <>
      <div role="tablist" aria-label={label} className={styles.list} onKeyDown={handleKeyDown}>
        {tabs.map((tab) => {
          const isActive = tab.id === active

          return (
            <button
              key={tab.id}
              id={tabId(tab.id)}
              type="button"
              role="tab"
              aria-selected={isActive}
              aria-controls={panelId}
              tabIndex={isActive ? 0 : -1}
              className={styles.tab}
              onClick={() => onChange(tab.id)}
            >
              {tab.icon}
              {tab.label}
            </button>
          )
        })}
      </div>

      {/* `key` : chaque onglet a son propre panneau, sinon la position de
          défilement de l'un serait conservée en passant à l'autre. */}
      <div
        key={active}
        id={panelId}
        role="tabpanel"
        aria-labelledby={tabId(active)}
        tabIndex={0}
        className={panelClassName}
      >
        {children}
      </div>
    </>
  )
}

export default Tabs

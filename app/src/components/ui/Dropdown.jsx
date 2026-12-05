import { useEffect, useId, useRef, useState } from 'react'
import Icon from './Icon'
import styles from './Dropdown.module.css'

/**
 * Menu déroulant : un bouton qui ouvre une liste d'actions (DropdownItem).
 *
 * Il se ferme au clic sur une action, au clic à l'extérieur et sur Échap.
 *
 * Motif « bouton qui déplie un panneau » (aria-expanded) plutôt que role="menu" :
 * ce dernier promet une navigation aux flèches que ce composant ne fournit pas.
 *
 * @param {{label: React.ReactNode, children: React.ReactNode}} props
 */
function Dropdown({ label, children }) {
  const [open, setOpen] = useState(false)
  // Une ref donne accès à l'élément DOM, sans provoquer de rendu : ici pour
  // savoir si un clic a eu lieu dedans ou dehors.
  const rootRef = useRef(null)
  const triggerRef = useRef(null)
  // Identifiant unique et stable, qui relie le bouton à son panneau.
  const panelId = useId()

  // Au clavier, fermer le panneau ne doit pas perdre la position : le focus
  // revient sur le bouton.
  function closeAndRefocus() {
    setOpen(false)
    triggerRef.current?.focus()
  }

  // Effet : on s'abonne à des événements du document, donc hors de React.
  // Seulement quand le menu est ouvert, et on se désabonne en le refermant.
  useEffect(() => {
    if (!open) return

    function closeOnOutsideClick(event) {
      if (!rootRef.current.contains(event.target)) setOpen(false)
    }
    function closeOnEscape(event) {
      if (event.key === 'Escape') closeAndRefocus()
    }

    document.addEventListener('pointerdown', closeOnOutsideClick)
    document.addEventListener('keydown', closeOnEscape)

    return () => {
      document.removeEventListener('pointerdown', closeOnOutsideClick)
      document.removeEventListener('keydown', closeOnEscape)
    }
  }, [open])

  return (
    <div className={styles.dropdown} ref={rootRef}>
      <button
        ref={triggerRef}
        type="button"
        className={styles.trigger}
        aria-expanded={open}
        aria-controls={panelId}
        onClick={() => setOpen((isOpen) => !isOpen)}
      >
        {label}
        <span className={open ? `${styles.chevron} ${styles.chevronOpen}` : styles.chevron}>
          <Icon name="chevronDown" />
        </span>
      </button>

      {/* Le clic sur une action remonte jusqu'ici (bubbling) : le menu se ferme
          après que l'action a reçu le sien. */}
      {open && (
        <div id={panelId} className={styles.menu} onClick={closeAndRefocus}>
          {children}
        </div>
      )}
    </div>
  )
}

export default Dropdown

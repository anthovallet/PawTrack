import styles from './Dropdown.module.css'

/**
 * Action d'un Dropdown. Les props restantes (onClick, disabled…) sont transmises
 * au <button>.
 *
 * @param {{icon?: React.ReactNode, children: React.ReactNode}} props
 */
function DropdownItem({ icon, children, ...props }) {
  return (
    <button type="button" role="menuitem" className={styles.item} {...props}>
      {icon && <span className={styles.itemIcon}>{icon}</span>}
      {children}
    </button>
  )
}

export default DropdownItem

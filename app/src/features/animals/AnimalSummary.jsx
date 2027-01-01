import Button from '@/components/ui/Button'
import Icon from '@/components/ui/Icon'
import { formatAge, formatDateLong } from '@/utils/dates'
import styles from './AnimalSummary.module.css'

const GENDERS = { M: 'Mâle', F: 'Femelle' }

/**
 * Carte d'un animal : son identité à gauche, ses protections à droite.
 *
 * Les protections arrivent par `children` : elles relèvent d'une autre feature,
 * que celle-ci n'a pas à importer. C'est la page qui assemble les deux.
 *
 * @param {{
 *   animal: object,
 *   heading?: 'h1'|'h3',
 *   onEdit?: () => void,
 *   children: React.ReactNode
 * }} props `heading` : niveau du titre, h1 sur la fiche, h3 dans une page qui a
 *   déjà les siens. Sans `onEdit`, pas de bouton « Modifier ».
 */
function AnimalSummary({ animal, heading: Heading = 'h1', onEdit, children }) {
  return (
    <div className={styles.summary}>
      <div className={styles.identity}>
        <div className={styles.head}>
          <span className={styles.avatar}><Icon name="paw" /></span>
          <Heading className={styles.name}>{animal.name}</Heading>
          {onEdit && (
            <Button variant="inverseOutline" onClick={onEdit}>
              Modifier
            </Button>
          )}
        </div>

        {/* Chaque paire enveloppée dans un <div> : HTML5 l'autorise et ça
            permet de les placer en grille sans casser l'association dt/dd. */}
        <dl className={styles.facts}>
          <div>
            <dt>Espèce</dt>
            <dd>{animal.animalType?.name ?? '—'}</dd>
          </div>
          <div>
            <dt>Race</dt>
            <dd>{animal.breed?.name ?? '—'}</dd>
          </div>
          <div>
            <dt>Sexe</dt>
            <dd>{GENDERS[animal.gender] ?? animal.gender ?? '—'}</dd>
          </div>
          <div>
            <dt>Naissance</dt>
            <dd>
              {formatDateLong(animal.birthdate)}{' '}
              <span className={styles.age}>{formatAge(animal.birthdate)}</span>
            </dd>
          </div>
        </dl>
      </div>

      <div className={styles.protections}>{children}</div>
    </div>
  )
}

export default AnimalSummary

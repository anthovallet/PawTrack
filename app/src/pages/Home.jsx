import { useRef } from 'react'
import dogPhoto from '@/assets/images/dog.jpg'
import Button from '@/components/ui/Button'
import ButtonLink from '@/components/ui/ButtonLink'
import Icon from '@/components/ui/Icon'
import Reveal from '@/components/ui/Reveal'
import AnimalSummary from '@/features/animals/AnimalSummary'
import ProtectionStatusList from '@/features/health/ProtectionStatusList'
import Tutorial from '@/features/home/Tutorial'
import WeightChart from '@/features/weight/WeightChart'
import { dateInDays } from '@/utils/dates'
import styles from './Home.module.css'

// Uniquement des fonctionnalités livrées : la page doit dire ce que l'app fait.
const POINTS = [
  'Vaccins, vermifuges, antiparasitaires et visites au même endroit',
  'Un e-mail 7 jours avant chaque soin, puis la veille',
  'Tous vos animaux dans un seul compte',
]

// Données d'exemple, au format de l'API pour passer par les vrais composants. Les
// dates partent d'aujourd'hui : écrites en dur, elles finiraient par être passées.
const UPCOMING = [
  { name: 'Vaccin rage', animal: 'Vangogh', when: 'dans 5 jours', soon: true },
  { name: 'Antipuces et tiques', animal: 'Vangogh', when: 'dans 24 jours' },
  { name: 'Vaccin typhus', animal: 'Monet', when: 'dans 40 jours' },
]

const EXAMPLE_ANIMAL = {
  name: 'Vangogh',
  gender: 'M',
  birthdate: '2024-06-28',
  animalType: { name: 'Chien' },
  breed: { name: 'Teckel' },
}

const EXAMPLE_STATUSES = [
  { id: 'rage', name: 'Vaccin rage', status: 'expiring_soon', days: 5 },
  { id: 'parasites', name: 'Antipuces et tiques', status: 'expiring_soon', days: 24 },
  { id: 'worms', name: 'Vermifuge', status: 'up_to_date', days: 83 },
  { id: 'chp', name: 'Vaccin CHP', status: 'up_to_date', days: 155 },
  { id: 'lepto', name: 'Vaccin L', status: 'up_to_date', days: 155 },
].map(({ name, days, ...status }) => ({
  ...status,
  expiresAt: dateInDays(days),
  protection: { name },
}))

const EXAMPLE_WEIGHTS = [
  { days: -300, weight: 8200 },
  { days: -240, weight: 8400 },
  { days: -170, weight: 8900 },
  { days: -110, weight: 9300 },
  { days: -50, weight: 8900 },
  { days: -3, weight: 8600 },
].map(({ days, weight }, id) => ({ id, weight, recordedAt: dateInDays(days) }))

/** Page d'accueil des visiteurs. */
function Home() {
  const exampleRef = useRef(null)

  return (
    <div className={styles.home}>
      <section className={`${styles.band} ${styles.white}`}>
        <div className={`${styles.inner} ${styles.hero}`}>
          <div>
            <h1 className={styles.heroTitle}>Ne ratez plus jamais un vaccin ou un vermifuge.</h1>
            <p className={styles.lead}>
              PawTrack est le carnet de santé en ligne de votre chien ou de votre chat. Il garde
              ses soins en mémoire et vous prévient quand il faut les refaire.
            </p>
            <ul className={styles.points}>
              {POINTS.map((point) => (
                <li key={point}>
                  <Icon name="check" className={styles.pointIcon} /> {point}
                </li>
              ))}
            </ul>
            <div className={styles.actions}>
              <ButtonLink to="/register">Créer un compte</ButtonLink>
              <Button variant="secondary" onClick={() => exampleRef.current.scrollIntoView()}>
                Voir un exemple
              </Button>
            </div>
          </div>

          <div>
            <img
              src={dogPhoto}
              width="960"
              height="640"
              className={styles.photo}
              alt="Un chien couché sur un tapis, ses jouets entre les pattes"
            />
            <div className={styles.upcoming}>
              <h2 className={styles.upcomingTitle}>Prochains soins</h2>
              <ul>
                {UPCOMING.map((item) => (
                  <li key={item.name}>
                    <span>
                      <strong>{item.name}</strong> {item.animal}
                    </span>
                    <span className={item.soon ? styles.soon : styles.later}>{item.when}</span>
                  </li>
                ))}
              </ul>
            </div>
          </div>
        </div>
      </section>

      <section ref={exampleRef} className={styles.band}>
        <div className={styles.inner}>
          <Reveal>
            <h2 className={styles.sectionTitle}>Toute sa santé sur une seule page</h2>
            <p className={styles.sectionText}>
              La fiche de Vangogh, par exemple : on voit tout de suite ce qui est à jour et ce
              qu’il faut prévoir.
            </p>
          </Reveal>
          <Reveal className={styles.example}>
            <AnimalSummary animal={EXAMPLE_ANIMAL} heading="h3">
              <h3>Protections</h3>
              <ProtectionStatusList statuses={EXAMPLE_STATUSES} />
            </AnimalSummary>
          </Reveal>
        </div>
      </section>

      <section className={`${styles.band} ${styles.white}`}>
        <div className={styles.inner}>
          <Tutorial>
            <h2 className={styles.sectionTitle}>
              Vous notez un soin, PawTrack s’occupe de la suite
            </h2>
          </Tutorial>
        </div>
      </section>

      <section className={styles.band}>
        <div className={`${styles.inner} ${styles.weight}`}>
          <Reveal>
            <h2 className={styles.sectionTitle}>Suivez aussi son poids</h2>
            <p className={styles.sectionText}>
              Notez chaque pesée : la courbe montre tout de suite s’il grossit ou s’il maigrit.
            </p>
          </Reveal>
          {/* `inert` : la vraie courbe, mais en illustration. Ses points ouvrent
              une pesée à modifier, ce qui n'a pas de sens ici. */}
          <Reveal threshold={0.4} className={styles.chart} inert aria-hidden="true">
            <WeightChart records={EXAMPLE_WEIGHTS} birthdate={EXAMPLE_ANIMAL.birthdate} />
          </Reveal>
        </div>
      </section>

      <section className={`${styles.band} ${styles.brand}`}>
        <Reveal className={`${styles.inner} ${styles.cta}`}>
          <h2 className={styles.sectionTitle}>
            Son carnet de santé, toujours à portée de main
          </h2>
          <ButtonLink to="/register" variant="inverse">
            Créer un compte
          </ButtonLink>
        </Reveal>
      </section>
    </div>
  )
}

export default Home

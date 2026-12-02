import ButtonLink from '@/components/ui/ButtonLink'
import Icon from '@/components/ui/Icon'
import styles from './Home.module.css'

// Uniquement des fonctionnalités livrées : la page doit dire ce que l'app fait.
const FEATURES = [
  {
    icon: 'record',
    title: 'Un carnet médical complet',
    text: 'Vaccins, vermifuges, visites : chaque soin est noté avec sa date et vos remarques, pour chacun de vos animaux.',
  },
  {
    icon: 'automation',
    title: 'Des soins récurrents qui se planifient seuls',
    text: 'Indiquez « tous les 3 mois » une fois : la prochaine échéance est créée dès que la précédente est faite.',
  },
  {
    icon: 'reminder',
    title: 'Un rappel avant chaque échéance',
    text: 'Un e-mail sept jours avant, puis la veille. Plusieurs soins le même matin ? Un seul message les regroupe.',
  },
  {
    icon: 'protection',
    title: 'Ses protections en un coup d’œil',
    text: 'Rage, CHPPiL… Voyez ce qui est à jour, ce qui expire bientôt et ce qui n’a jamais été fait.',
  },
]

const STEPS = [
  { title: 'Ajoutez votre animal', text: 'Son espèce, sa race, sa date de naissance.' },
  { title: 'Notez ses soins', text: 'Ceux qui sont faits, ceux à venir, ceux qui reviennent.' },
  { title: 'Laissez-vous rappeler', text: 'Un e-mail arrive avant chaque échéance.' },
]

// Aperçu décoratif du tableau de bord, avec des données d'exemple.
const PREVIEW = [
  { name: 'Vermifuge', animal: 'Vangogh', when: 'dans 3 jours', tone: 'soon' },
  { name: 'Rappel CHPPiL', animal: 'Monet', when: 'dans 12 jours', tone: 'soon' },
  { name: 'Antiparasitaire', animal: 'Vangogh', when: 'fait le 2 nov.', tone: 'done' },
]

/** Page d'accueil des visiteurs. */
function Home() {
  return (
    <div className={styles.home}>
      <section className={styles.hero}>
        <div className={styles.heroText}>
          <p className={styles.eyebrow}>Carnet de santé pour chiens et chats</p>
          <h1 className={styles.heroTitle}>Ne ratez plus jamais un vaccin ou un vermifuge.</h1>
          <p className={styles.lead}>
            PawTrack garde l’historique médical de vos animaux et vous prévient avant
            chaque échéance. Fini les carnets égarés et les rappels oubliés.
          </p>
          <div className={styles.actions}>
            <ButtonLink to="/register" icon={<Icon name="register" />}>
              Créer un compte
            </ButtonLink>
            <ButtonLink to="/login" variant="secondary">
              J’ai déjà un compte
            </ButtonLink>
          </div>
        </div>

        <div className={styles.preview} aria-hidden="true">
          <p className={styles.previewTitle}>
            <Icon name="reminder" /> Prochaines échéances
          </p>
          <ul className={styles.previewList}>
            {PREVIEW.map((item) => (
              <li key={item.name} className={styles.previewItem}>
                <span>
                  <strong>{item.name}</strong>
                  <span className={styles.previewAnimal}>{item.animal}</span>
                </span>
                <span className={item.tone === 'done' ? styles.badgeDone : styles.badgeSoon}>
                  {item.when}
                </span>
              </li>
            ))}
          </ul>
        </div>
      </section>

      <section className={styles.section} aria-labelledby="features-title">
        <h2 id="features-title" className={styles.sectionTitle}>
          Tout le suivi médical, au même endroit
        </h2>
        <div className={styles.features}>
          {FEATURES.map((feature) => (
            <article key={feature.title} className={styles.feature}>
              <span className={styles.featureIcon}>
                <Icon name={feature.icon} />
              </span>
              <h3 className={styles.featureTitle}>{feature.title}</h3>
              <p>{feature.text}</p>
            </article>
          ))}
        </div>
      </section>

      <section className={styles.section} aria-labelledby="steps-title">
        <h2 id="steps-title" className={styles.sectionTitle}>
          Comment ça marche
        </h2>
        <ol className={styles.steps}>
          {STEPS.map((step) => (
            <li key={step.title} className={styles.step}>
              <h3 className={styles.featureTitle}>{step.title}</h3>
              <p>{step.text}</p>
            </li>
          ))}
        </ol>
      </section>

      <section className={styles.cta}>
        <h2 className={styles.ctaTitle}>Son carnet de santé, prêt en deux minutes.</h2>
        <ButtonLink to="/register" icon={<Icon name="register" />}>
          Créer un compte
        </ButtonLink>
      </section>
    </div>
  )
}

export default Home

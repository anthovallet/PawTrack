import { useState } from 'react'
import { useParams, Link, useNavigate } from 'react-router-dom'
import { useApi } from '@/hooks/useApi'
import Card from '@/components/ui/Card'
import AsyncSection from '@/components/ui/AsyncSection'
import MedicalEventList from '@/features/medical/MedicalEventList'
import MedicalPlanList from '@/features/medical/MedicalPlanList'
import Button from '@/components/ui/Button'
import Modal from '@/components/ui/Modal'
import Tabs from '@/components/ui/Tabs'
import AnimalForm from '@/features/animals/AnimalForm'
import EventForm from '@/features/medical/EventForm'
import PlanForm from '@/features/medical/PlanForm'
import VisitForm from '@/features/medical/VisitForm'
import WeightChart from '@/features/weight/WeightChart'
import WeightForm from '@/features/weight/WeightForm'
import ProtectionStatusList from '@/features/health/ProtectionStatusList'
import Icon from '@/components/ui/Icon'
import styles from './AnimalDetail.module.css'
import { formatAge, formatDateLong } from '@/utils/dates'

const GENDERS = { M: 'Mâle', F: 'Femelle' }
const HISTORY_STEP = 10

const RECORD_TABS = [
  { id: 'todo', label: 'À faire', icon: <Icon name="todo" /> },
  { id: 'history', label: 'Historique', icon: <Icon name="history" /> },
]

/**
 * Fiche d'un animal : carnet médical, historique paginé et soins récurrents.
 */
function AnimalDetail() {
  const { id } = useParams()
  const navigate = useNavigate()

  // Modifier la taille de page change le chemin, ce qui déclenche le re-fetch.
  const [historyLimit, setHistoryLimit] = useState(HISTORY_STEP)

  // Les données des deux onglets restent chargées ici, et non dans leur contenu :
  // celui de l'onglet masqué est démonté et perdrait son état.
  const [recordTab, setRecordTab] = useState('todo')

  // Un seul objet décrit la modale ouverte, plutôt que plusieurs états à tenir
  // cohérents entre eux :
  //   null                                        → aucune modale
  //   { kind: 'medicalEvent' }                    → création d'un événement
  //   { kind: 'medicalEvent', medicalEvent: {…} } → édition de cet événement
  //   { kind: 'medicalPlan' }                     → création d'une automatisation
  //   { kind: 'medicalPlan', medicalPlan: {…} }   → édition de cette automatisation
  //   { kind: 'animal' }                          → édition de l'animal
  //   { kind: 'weight' }                          → ajout d'une pesée
  //   { kind: 'weight', weightRecord: {…} }       → édition de cette pesée
  const [modal, setModal] = useState(null)

  const { data: animal, loading, refetch: refetchAnimal } = useApi(`/api/animals/${id}`)

  // Dérivé côté serveur des événements faits et des plans : toute écriture sur
  // l'un ou l'autre doit le faire recharger.
  const {
    data: statuses,
    loading: statusesLoading,
    error: statusesError,
    refetch: refetchStatuses,
  } = useApi(`/api/animals/${id}/protection_statuses`)

  const { data: plans, loading: plansLoading, error: plansError, refetch: refetchPlans } =
    useApi(`/api/medical_plans?animal=${id}`)

  const { data: todo, loading: todoLoading, error: todoError, refetch: refetchTodo } =
    useApi(`/api/medical_events?animal=${id}&isDone=false&order[date]=asc`)

  const { data: history, loading: historyLoading, error: historyError, refetch: refetchHistory } =
    useApi(
      // Historique classé par date de réalisation. `order[date]` départage les
      // événements cochés dans la même seconde : sans ordre stable, « Voir plus »
      // pourrait afficher deux fois la même ligne ou en sauter une.
      `/api/medical_events?animal=${id}&isDone=true&order[doneAt]=desc&order[date]=desc&itemsPerPage=${historyLimit}`,
    )

  // Les plus récentes d'abord : au-delà de 50 pesées (le maximum par page), ce
  // sont les plus anciennes qui sortent de la courbe, pas les nouvelles.
  const { data: weights, loading: weightsLoading, error: weightsError, refetch: refetchWeights } =
    useApi(`/api/weight_records?animal=${id}&order[recordedAt]=desc&itemsPerPage=50`)

  // Cocher « c'est fait » fait sortir la ligne d'une liste pour la faire entrer
  // dans l'autre : les deux doivent être rechargées, quelle que soit l'origine
  // du clic. C'est la raison d'être de cet état ici plutôt que dans la liste.
  function handleEventSaved() {
    setModal(null)
    refetchTodo()
    refetchHistory()
    refetchStatuses()
    // Cocher une échéance issue d'un plan fait avancer son `lastExecutedAt`
    // côté serveur : sans ce rechargement, le formulaire du plan laisserait
    // « Première échéance le » modifiable alors que l'API la refuse.
    refetchPlans()
  }

  // Créer, modifier ou supprimer un plan touche aussi ce que le serveur en
  // dérive : son échéance ouverte (créée, renommée, décalée ou supprimée avec
  // lui) et le statut des protections, où la fréquence du plan prime sur la
  // durée par défaut.
  function handlePlanChanged() {
    setModal(null)
    refetchPlans()
    refetchTodo()
    refetchStatuses()
  }

  function handleWeightChanged() {
    setModal(null)
    refetchWeights()
  }

  // Seulement au premier chargement : pendant un rechargement, la fiche reste
  // affichée avec les données précédentes au lieu de clignoter.
  if (!animal) {
    return <p className={styles.pageState}>{loading ? 'Chargement…' : 'Animal introuvable.'}</p>
  }

  // La réponse ne portant pas le total, une page pleine est interprétée comme
  // l'indice qu'il reste des éléments à charger.
  const hasMoreHistory = history?.length === historyLimit

  return (
    <section className={styles.detail}>
      <Link to="/dashboard" className={styles.back}>← Retour au tableau de bord</Link>

      <header className={styles.header}>
        <div className={styles.identity}>
          <div className={styles.identityHead}>
            <span className={styles.avatar}><Icon name="paw" /></span>
            <h1>{animal.name}</h1>
            <Button icon={<Icon name="edit" />} variant="secondary" onClick={() => setModal({ kind: 'animal' })}>
              Modifier
            </Button>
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
                {formatDateLong(animal.birthdate)}
                <span className={styles.age}>{formatAge(animal.birthdate)}</span>
              </dd>
            </div>
          </dl>
        </div>

        <div className={styles.protections}>
          <h2 className={styles.protectionsTitle}>Protections</h2>
          <AsyncSection
            loading={statusesLoading}
            error={statusesError}
            isEmpty={statuses?.length === 0}
            emptyLabel="Aucune protection référencée pour cette espèce."
            errorLabel="Impossible de charger l'état des protections."
          >
            <ProtectionStatusList statuses={statuses} />
          </AsyncSection>
        </div>
      </header>

      <div className={styles.grid}>
        <div>
          <Card title="Carnet" icon={<Icon name="record" />}>
            <Tabs
              label="Carnet médical"
              tabs={RECORD_TABS}
              active={recordTab}
              onChange={setRecordTab}
              panelClassName={styles.scrollBody}
            >
              {recordTab === 'todo' ? (
                <AsyncSection
                  loading={todoLoading}
                  error={todoError}
                  isEmpty={todo?.length === 0}
                  emptyLabel="Rien à faire pour le moment."
                  errorLabel="Impossible de charger les événements à faire."
                >
                  <MedicalEventList
                    events={todo}
                    showAnimal={false}
                    onSelect={(medicalEvent) => setModal({ kind: 'medicalEvent', medicalEvent })}
                    onValidate={(medicalEvent) => setModal({ kind: 'visit', medicalEvent })}
                  />
                </AsyncSection>
              ) : (
                <AsyncSection
                  loading={historyLoading}
                  error={historyError}
                  isEmpty={history?.length === 0}
                  emptyLabel="Aucun événement passé."
                  errorLabel="Impossible de charger l'historique."
                >
                  <>
                    <MedicalEventList
                      events={history}
                      showAnimal={false}
                      onSelect={(medicalEvent) => setModal({ kind: 'medicalEvent', medicalEvent })}
                    />
                    {hasMoreHistory && (
                      <button
                        type="button"
                        className={styles.more}
                        onClick={() => setHistoryLimit(historyLimit + HISTORY_STEP)}
                      >
                        Voir plus
                      </button>
                    )}
                  </>
                </AsyncSection>
              )}
            </Tabs>
          </Card>

          <Card title="Poids" icon={<Icon name="weight" />}>
            <AsyncSection
              loading={weightsLoading}
              error={weightsError}
              isEmpty={weights?.length === 0}
              emptyLabel="Aucune pesée enregistrée."
              errorLabel="Impossible de charger les pesées."
            >
              <WeightChart
                records={weights}
                birthdate={animal.birthdate}
                onSelect={(weightRecord) => setModal({ kind: 'weight', weightRecord })}
              />
            </AsyncSection>
          </Card>
        </div>

        <div>
          <Card title="Automatisations" icon={<Icon name="automation" />}>
            <AsyncSection
              loading={plansLoading}
              error={plansError}
              isEmpty={plans?.length === 0}
              emptyLabel="Aucune automatisation configurée."
              errorLabel="Impossible de charger les automatisations."
            >
              <MedicalPlanList
                plans={plans}
                onSelect={(medicalPlan) => setModal({ kind: 'medicalPlan', medicalPlan })}
              />
            </AsyncSection>
          </Card>

          <div className={styles.actions}>
            <Button icon={<Icon name="plus" />} onClick={() => setModal({ kind: 'medicalEvent' })}>
              Ajouter un élément
            </Button>
            {/* Sans échéance ouverte, la modale serait vide. */}
            {todo?.length > 0 && (
              <Button
                icon={<Icon name="visit" />}
                variant="secondary"
                onClick={() => setModal({ kind: 'visit' })}
              >
                Enregistrer une visite
              </Button>
            )}
            <Button icon={<Icon name="automation" />} variant="secondary" onClick={() => setModal({ kind: 'medicalPlan' })}>
              Ajouter une automatisation
            </Button>
            <Button icon={<Icon name="weight" />} variant="secondary" onClick={() => setModal({ kind: 'weight' })}>
              Ajouter une pesée
            </Button>
          </div>
        </div>
      </div>

      {modal?.kind === 'medicalEvent' && (
        <Modal
          title={modal.medicalEvent ? "Modifier l'élément" : 'Ajouter un élément'}
          onClose={() => setModal(null)}
        >
          <EventForm
            animalId={id}
            animalTypeIri={animal.animalType['@id']}
            medicalEvent={modal.medicalEvent}
            onSuccess={handleEventSaved}
          />
        </Modal>
      )}
      {modal?.kind === 'visit' && (
        <Modal title="Enregistrer une visite" onClose={() => setModal(null)}>
          <VisitForm
            events={todo}
            preselectedId={modal.medicalEvent?.id}
            onSuccess={handleEventSaved}
          />
        </Modal>
      )}
      {modal?.kind === 'weight' && (
        <Modal
          title={modal.weightRecord ? 'Modifier la pesée' : 'Ajouter une pesée'}
          onClose={() => setModal(null)}
        >
          <WeightForm
            animalId={id}
            birthdate={animal.birthdate}
            weightRecord={modal.weightRecord}
            onSuccess={handleWeightChanged}
            onDeleted={handleWeightChanged}
          />
        </Modal>
      )}
      {modal?.kind === 'animal' && (
        <Modal title={`Modifier ${animal.name}`} onClose={() => setModal(null)}>
          <AnimalForm
            animal={animal}
            onSuccess={() => {
              setModal(null)
              refetchAnimal()
              // Changer d'espèce change la liste des protections concernées.
              refetchStatuses()
            }}
            onDeleted={() => navigate('/dashboard', { replace: true })}
          />
        </Modal>
      )}
      {modal?.kind === 'medicalPlan' && (
        <Modal
          title={modal.medicalPlan ? "Modifier l'automatisation" : 'Ajouter une automatisation'}
          onClose={() => setModal(null)}
        >
          <PlanForm
            animalId={id}
            animalTypeIri={animal.animalType['@id']}
            medicalPlan={modal.medicalPlan}
            onSuccess={handlePlanChanged}
            onDeleted={handlePlanChanged}
          />
        </Modal>
      )}
    </section>
  )
}

export default AnimalDetail

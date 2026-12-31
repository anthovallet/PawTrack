// Affichage

/**
 * Jour du calendrier d'une date de l'API, à minuit dans le fuseau du navigateur.
 *
 * L'API répond « 2026-12-29T00:00:00+01:00 ». `new Date(iso)` convertirait cet
 * instant : à Londres, il est encore 23 h le 28. Un soin prévu le 29 reste prévu
 * le 29 partout, on ne garde donc que le jour.
 */
function toLocalDay(iso) {
  return new Date(`${iso.slice(0, 10)}T00:00`)
}

/** « 01 sept. 2026 ». */
export function formatDate(iso) {
  return toLocalDay(iso).toLocaleDateString('fr-FR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  })
}

/** « 1 septembre 2026 ». */
export function formatDateLong(iso) {
  return toLocalDay(iso).toLocaleDateString('fr-FR', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  })
}

/** « 01 sept. », sans l'année. */
export function formatDayMonth(iso) {
  return toLocalDay(iso).toLocaleDateString('fr-FR', { day: '2-digit', month: 'short' })
}

/**
 * Jour et mois séparés, pour un affichage en feuille de calendrier.
 *
 * @returns {{day: number, month: string}} ex. { day: 24, month: 'déc. 2026' }
 */
export function formatDayParts(iso) {
  const date = toLocalDay(iso)
  return {
    day: date.getDate(),
    month: date.toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' }),
  }
}

const DAY_IN_MS = 24 * 60 * 60 * 1000

/** Nombre de jours d'ici à une date : 0 aujourd'hui, négatif si elle est passée. */
export function daysUntil(iso) {
  // Arrondi : un changement d'heure donne des journées de 23 ou 25 heures.
  return Math.round((toLocalDay(iso) - toLocalDay(todayInput())) / DAY_IN_MS)
}

/** « demain », « dans 12 jours », « dans 5 mois », « en retard de 3 jours ». */
export function formatDaysUntil(iso) {
  const days = daysUntil(iso)

  if (days < 0) return `en retard de ${-days} jour${days < -1 ? 's' : ''}`
  if (days === 0) return 'aujourd’hui'
  if (days === 1) return 'demain'
  // Au-delà de deux mois, le compte exact en jours ne parle plus à personne.
  return days < 60 ? `dans ${days} jours` : `dans ${Math.round(days / 30.44)} mois`
}

/**
 * Âge en clair : « 2 ans », ou en mois avant le premier anniversaire.
 *
 * @param {string} birthIso
 * @param {{at?: string, withMonths?: boolean}} [options]
 *   `at` : date à laquelle calculer l'âge, aujourd'hui par défaut.
 *   `withMonths` : « 6 ans 3 mois » au lieu de « 6 ans ».
 * @returns {string} '' si `at` précède la naissance
 */
export function formatAge(birthIso, { at = todayInput(), withMonths = false } = {}) {
  const birth = toLocalDay(birthIso)
  const end = toLocalDay(at)

  let months = (end.getFullYear() - birth.getFullYear()) * 12 + (end.getMonth() - birth.getMonth())

  // Le mois en cours ne compte que s'il est révolu au jour près.
  if (end.getDate() < birth.getDate()) months -= 1

  if (months < 0) return ''
  if (months < 12) return `${months} mois`

  const years = Math.floor(months / 12)
  const label = `${years} an${years > 1 ? 's' : ''}`
  const rest = months % 12

  return withMonths && rest > 0 ? `${label} ${rest} mois` : label
}

// Champs <input type="date">, qui n'acceptent que 'YYYY-MM-DD'

/**
 * Date du jour en heure locale. Ne pas remplacer par `toISOString()`, qui passe
 * en UTC et renvoie le lendemain en soirée. 'sv-SE' est la seule locale qui
 * formate en YYYY-MM-DD.
 */
export function todayInput() {
  return new Date().toLocaleDateString('sv-SE')
}

/** Date du jour décalée de `days` jours, au même format. */
export function dateInDays(days) {
  const date = new Date()
  date.setDate(date.getDate() + days)
  return date.toLocaleDateString('sv-SE')
}

/** Date ISO renvoyée par l'API → valeur de champ, '' si absente. */
export function toDateInput(iso) {
  return iso ? iso.slice(0, 10) : ''
}

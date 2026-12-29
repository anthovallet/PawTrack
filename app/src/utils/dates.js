// Affichage

/** « 01 sept. 2026 ». */
export function formatDate(iso) {
  return new Date(iso).toLocaleDateString('fr-FR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  })
}

/** « 1 septembre 2026 ». */
export function formatDateLong(iso) {
  return new Date(iso).toLocaleDateString('fr-FR', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  })
}

/** « 01 sept. », sans l'année. */
export function formatDayMonth(iso) {
  return new Date(iso).toLocaleDateString('fr-FR', { day: '2-digit', month: 'short' })
}

/**
 * Âge en clair : « 2 ans », ou en mois avant le premier anniversaire.
 *
 * @param {string} birthIso
 * @param {{at?: string|Date, withMonths?: boolean}} [options]
 *   `at` : date à laquelle calculer l'âge, aujourd'hui par défaut.
 *   `withMonths` : « 6 ans 3 mois » au lieu de « 6 ans ».
 * @returns {string} '' si `at` précède la naissance
 */
export function formatAge(birthIso, { at = new Date(), withMonths = false } = {}) {
  const birth = new Date(birthIso)
  const end = new Date(at)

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

/** Date ISO renvoyée par l'API → valeur de champ, '' si absente. */
export function toDateInput(iso) {
  return iso ? iso.slice(0, 10) : ''
}

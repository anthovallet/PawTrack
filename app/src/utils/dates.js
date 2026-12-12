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

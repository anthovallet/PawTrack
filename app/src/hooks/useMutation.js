import { useState } from 'react'

const FIELDS_MESSAGE = 'Corrigez les champs signalés.'
const GENERIC_MESSAGE = 'Une erreur est survenue. Réessayez.'

/**
 * Place les violations d'une réponse 422 sous leurs champs.
 *
 * @param {{propertyPath: string, message: string}[]} violations
 * @param {(name: string, error: {message: string}) => void} setFieldError
 * @param {Record<string, string>} fieldByPath Chemin API → nom du champ
 * @returns {number} Nombre de violations placées
 */
function placeViolations(violations, setFieldError, fieldByPath) {
  const placed = violations.filter((v) => fieldByPath[v.propertyPath])
  placed.forEach((v) => setFieldError(fieldByPath[v.propertyPath], { message: v.message }))

  return placed.length
}

/**
 * Pendant de useApi pour les requêtes d'écriture : expose l'état d'envoi et
 * centralise la gestion d'erreur des formulaires.
 *
 * Avec `setError` (celui de React Hook Form) et `fields`, les erreurs de
 * validation de l'API s'affichent sous leur champ, comme celles du front.
 * `fields` liste les champs du formulaire, nommés comme dans l'API, ou les
 * associe à leur chemin API quand les noms diffèrent ({plainPassword: 'password'}).
 *
 * @param {(...args: any[]) => Promise<any>} mutationFn Appel réseau à exécuter
 * @param {{
 *   onSuccess?: (result: any) => void,
 *   setError?: (name: string, error: {message: string}) => void,
 *   fields?: string[] | Record<string, string>,
 * }} [options]
 * @returns {{mutate: (...args: any[]) => Promise<void>, submitting: boolean, error: string|null}}
 */
export function useMutation(mutationFn, { onSuccess, setError: setFieldError, fields = [] } = {}) {
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState(null)

  async function mutate(...args) {
    setSubmitting(true)
    setError(null)
    try {
      const result = await mutationFn(...args)
      onSuccess?.(result)
    } catch (err) {
      setError(messageFor(err))
    } finally {
      setSubmitting(false)
    }
  }

  function messageFor(err) {
    const violations = err.violations ?? []
    // Hors validation (401, 403, réseau…) : le message du back reste le plus précis.
    if (violations.length === 0) return err.message

    const fieldByPath = Array.isArray(fields)
      ? Object.fromEntries(fields.map((name) => [name, name]))
      : fields
    const placed = setFieldError ? placeViolations(violations, setFieldError, fieldByPath) : 0

    // Une violation sans champ à l'écran (`animal`, qui vient de l'URL) trahit
    // un bug, pas une erreur de saisie : le `detail` brut de l'API, technique
    // et en anglais, n'aiderait pas l'utilisateur.
    return placed > 0 ? FIELDS_MESSAGE : GENERIC_MESSAGE
  }

  return { mutate, submitting, error }
}

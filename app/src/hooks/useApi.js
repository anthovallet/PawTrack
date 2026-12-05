import { useState, useEffect } from 'react'
import { apiGet } from '@/api'

const EMPTY_RESULT = { key: null, data: null, error: false }

/**
 * Encapsule le cycle de vie d'une requête GET : chargement, erreur, données.
 *
 * @param {string|null} path Chemin API, ou null pour désactiver la requête
 *                           (utile pour un appel conditionnel, la règle des
 *                           hooks interdisant un appel sous condition).
 * @returns {{data: object|null, loading: boolean, error: boolean, refetch: () => void}}
 */
export function useApi(path) {
  const [reloadIndex, setReloadIndex] = useState(0)
  // Chaque résultat garde la clé de la requête qui l'a produit.
  const [result, setResult] = useState(EMPTY_RESULT)

  // Quand le chemin change, le résultat précédent ne vaut plus rien : on l'oublie
  // pendant le rendu (motif React « ajuster le state quand une prop change »).
  // Sans ça, revenir à un chemin déjà chargé afficherait l'ancien résultat sans
  // indicateur de chargement, puisque la clé serait identique.
  const [previousPath, setPreviousPath] = useState(path)
  if (path !== previousPath) {
    setPreviousPath(path)
    setResult(EMPTY_RESULT)
  }

  // Une requête = un chemin + un numéro de rechargement.
  const requestKey = path ? `${path}#${reloadIndex}` : null

  useEffect(() => {
    if (!requestKey) return

    let ignore = false

    apiGet(path)
      .then((data) => { if (!ignore) setResult({ key: requestKey, data, error: false }) })
      // Un rechargement en échec garde les données déjà affichées.
      .catch(() => { if (!ignore) setResult((prev) => ({ key: requestKey, data: prev.data, error: true })) })

    // Ignore la réponse d'une requête obsolète (changement de path, démontage).
    return () => { ignore = true }
  }, [path, requestKey])

  const refetch = () => setReloadIndex((i) => i + 1)

  // État dérivé plutôt qu'un setState dans l'effet, qui déclencherait un rendu
  // en cascade à chaque activation/désactivation du hook.
  if (!path) {
    return { data: null, loading: false, error: false, refetch }
  }

  // État dérivé : on charge tant que le résultat ne correspond pas à la requête
  // en cours. Aucun setLoading(true) au début de l'effet, donc pas de rendu en
  // cascade. Les données précédentes restent disponibles pendant un rechargement.
  const loading = result.key !== requestKey

  return { data: result.data, loading, error: !loading && result.error, refetch }
}

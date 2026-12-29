const TARGET_INTERVALS = 3
// Une variation de quelques grammes ne doit pas dessiner une montagne : l'axe
// couvre toujours au moins 10 % du poids.
const MIN_SPAN_RATIO = 0.1

/** Plus petit pas « rond » (1, 2 ou 5 × 10ⁿ) supérieur ou égal à `rough`. */
function niceStep(rough) {
  const power = 10 ** Math.floor(Math.log10(rough))
  const factor = [1, 2, 5, 10].find((candidate) => candidate * power >= rough)

  return Math.max(1, factor * power)
}

/**
 * Graduations de l'axe vertical, de la plus basse à la plus haute.
 *
 * @param {number[]} weights Poids en grammes, au moins un
 * @returns {number[]}
 */
export function weightTicks(weights) {
  const min = Math.min(...weights)
  const max = Math.max(...weights)
  const span = Math.max(max - min, max * MIN_SPAN_RATIO)
  const middle = (min + max) / 2

  const step = niceStep(span / TARGET_INTERVALS)
  const first = Math.floor((middle - span / 2) / step)
  const last = Math.ceil((middle + span / 2) / step)

  return Array.from({ length: last - first + 1 }, (_, i) => (first + i) * step)
}

/**
 * Position de `value` entre `start` et `end`, en pourcentage. 50 quand les bornes
 * sont confondues (une seule pesée), ce qui éviterait sinon une division par zéro.
 */
export function toPercent(value, start, end) {
  return start === end ? 50 : ((value - start) / (end - start)) * 100
}

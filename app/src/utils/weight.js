/**
 * Kilogrammes saisis → grammes attendus par l'API, qui n'accepte qu'un entier.
 *
 * L'arrondi est indispensable : les décimaux sont stockés en binaire, et
 * `1.001 * 1000` donne 1000.9999999999999.
 */
export function kgToGrams(kg) {
  return Math.round(kg * 1000)
}

import { useEffect, useRef, useState } from 'react'

// Part de la hauteur de l'écran : au-dessus de cette ligne, le bloc est « entré ».
const ENTRY_LINE = 0.6

/**
 * Découpe un défilement en étapes. Le bloc fixe (`position: sticky`) glisse dans
 * une piste plus haute que lui : la part déjà parcourue donne l'étape en cours.
 *
 * @param {number} count nombre d'étapes
 * @returns {{ trackRef: React.RefObject, pinnedRef: React.RefObject, step: number }}
 *   les refs à poser sur la piste et sur le bloc fixe, et l'étape, à partir de 0.
 *   -1 tant que le bloc n'est pas assez entré dans l'écran pour être regardé.
 */
export function useScrollStep(count) {
  const trackRef = useRef(null)
  const pinnedRef = useRef(null)
  const [step, setStep] = useState(-1)

  useEffect(() => {
    function update() {
      const track = trackRef.current.getBoundingClientRect()
      const pinned = pinnedRef.current.getBoundingClientRect()
      const distance = track.height - pinned.height
      if (pinned.top > window.innerHeight * ENTRY_LINE) {
        setStep(-1)
        return
      }

      // Distance nulle : le CSS n'a pas fixé le bloc, il n'y a rien à parcourir.
      const progress = distance > 0 ? (pinned.top - track.top) / distance : 0

      // Appelé à chaque défilement, mais React ne refait un rendu que si
      // l'étape change vraiment.
      setStep(Math.min(count - 1, Math.max(0, Math.floor(progress * count))))
    }

    update()
    window.addEventListener('scroll', update, { passive: true })
    window.addEventListener('resize', update)

    return () => {
      window.removeEventListener('scroll', update)
      window.removeEventListener('resize', update)
    }
  }, [count])

  return { trackRef, pinnedRef, step }
}

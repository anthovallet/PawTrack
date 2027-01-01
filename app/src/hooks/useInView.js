import { useEffect, useRef, useState } from 'react'

/**
 * Signale qu'un élément est arrivé à l'écran, une seule fois : l'observation
 * s'arrête ensuite, une animation ne se rejoue donc pas à chaque passage.
 *
 * @param {number} [threshold] part de l'élément qui doit être visible, de 0 à 1
 * @returns {[React.RefObject, boolean]} la ref à poser sur l'élément, et son état
 */
export function useInView(threshold = 0.4) {
  const ref = useRef(null)
  const [inView, setInView] = useState(false)

  useEffect(() => {
    const observer = new IntersectionObserver(
      ([entry]) => {
        if (!entry.isIntersecting) return
        setInView(true)
        observer.disconnect()
      },
      { threshold },
    )
    observer.observe(ref.current)

    return () => observer.disconnect()
  }, [threshold])

  return [ref, inView]
}

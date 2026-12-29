import { useState } from 'react'
import { formatAge, formatDate } from '@/utils/dates'
import { formatKg } from '@/utils/weight'
import { toPercent, weightTicks } from './chartScale'
import styles from './WeightChart.module.css'

/**
 * Courbe de poids. Tout est placé en pourcentage du cadre, donc la largeur
 * s'adapte sans mesurer l'écran.
 *
 * Seuls les traits sont en SVG : étiré, il déformerait les textes et les points,
 * qui sont donc en HTML par-dessus.
 *
 * @param {{
 *   records: {id: number, weight: number, recordedAt: string}[],
 *   birthdate: string,
 *   onSelect: (record: object) => void
 * }} props `records` : au moins une pesée, dans n'importe quel ordre.
 */
function WeightChart({ records, birthdate, onSelect }) {
  const [activeId, setActiveId] = useState(null)

  // `id` départage deux pesées du même jour. toSorted copie le tableau : sort()
  // modifierait les données de useApi.
  const sorted = records.toSorted(
    (a, b) => new Date(a.recordedAt) - new Date(b.recordedAt) || a.id - b.id,
  )
  const first = sorted[0]
  const latest = sorted.at(-1)

  const ticks = weightTicks(sorted.map((record) => record.weight))
  // L'axe vertical du web descend : 0 % en haut, d'où les bornes inversées.
  const toY = (weight) => toPercent(weight, ticks.at(-1), ticks[0])
  const toX = (iso) =>
    toPercent(new Date(iso).getTime(), new Date(first.recordedAt).getTime(), new Date(latest.recordedAt).getTime())

  const points = sorted.map((record) => ({
    ...record,
    x: toX(record.recordedAt),
    y: toY(record.weight),
  }))
  const active = points.find((point) => point.id === activeId)
  const ageAt = (iso) => formatAge(birthdate, { at: iso, withMonths: true })
  // Une seule borne si toutes les pesées sont du même jour.
  const bounds = formatDate(first.recordedAt) === formatDate(latest.recordedAt) ? [latest] : [first, latest]

  return (
    <div>
      <p className={styles.latest}>
        <strong>{formatKg(latest.weight)}</strong> le {formatDate(latest.recordedAt)}
      </p>

      <div className={styles.plot}>
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" className={styles.svg} aria-hidden="true">
          {ticks.map((tick) => (
            <line key={tick} x1="0" x2="100" y1={toY(tick)} y2={toY(tick)} className={styles.gridLine} />
          ))}
          <polyline points={points.map(({ x, y }) => `${x},${y}`).join(' ')} className={styles.line} />
        </svg>

        {ticks.map((tick) => (
          <span key={tick} className={styles.tick} style={{ top: `${toY(tick)}%` }}>
            {formatKg(tick)}
          </span>
        ))}

        {/* Des boutons, pour atteindre chaque pesée au clavier. Au toucher, pas
            d'infobulle : un appui ouvre directement la pesée. */}
        {points.map((point) => (
          <button
            key={point.id}
            type="button"
            className={styles.point}
            style={{ left: `${point.x}%`, top: `${point.y}%` }}
            aria-label={`Modifier la pesée : ${formatKg(point.weight)} le ${formatDate(point.recordedAt)}, ${ageAt(point.recordedAt)}`}
            onPointerEnter={() => setActiveId(point.id)}
            onPointerLeave={() => setActiveId(null)}
            onFocus={() => setActiveId(point.id)}
            onBlur={() => setActiveId(null)}
            onClick={() => {
              setActiveId(null)
              onSelect(point)
            }}
          />
        ))}

        {active && (
          <div
            className={styles.tooltip}
            aria-hidden="true"
            style={{
              left: `${active.x}%`,
              top: `${active.y}%`,
              // Décalée d'autant que le point est à droite : elle ne sort jamais
              // du cadre. Sous le point s'il est trop haut pour elle.
              transform: `translate(-${active.x}%, ${active.y < 35 ? '14px' : 'calc(-100% - 14px)'})`,
            }}
          >
            <strong>{formatKg(active.weight)}</strong>
            <span>{ageAt(active.recordedAt)}</span>
            <span>{formatDate(active.recordedAt)}</span>
            <span className={styles.tooltipHint}>Cliquer pour modifier</span>
          </div>
        )}
      </div>

      <div className={styles.dates}>
        {bounds.map((record) => (
          <div key={record.id}>
            <strong>{ageAt(record.recordedAt)}</strong>
            {formatDate(record.recordedAt)}
          </div>
        ))}
      </div>
    </div>
  )
}

export default WeightChart

import { useEffect, useMemo, useRef, useState } from 'react';

const HEIGHT = 220;
const PAD = { top: 16, right: 12, bottom: 28, left: 52 };

function niceMax(value) {
  if (value <= 0) return 1;
  const exp = Math.pow(10, Math.floor(Math.log10(value)));
  const f = value / exp;
  const nice = f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10;
  return nice * exp;
}

function compact(value) {
  if (value >= 1_000_000) return `${+(value / 1_000_000).toFixed(1)}M`;
  if (value >= 10_000) return `${+(value / 1000).toFixed(1)}K`;
  return value.toLocaleString();
}

function useWidth(active = true) {
  const ref = useRef(null);
  const [width, setWidth] = useState(600);
  useEffect(() => {
    if (!active || !ref.current || !('ResizeObserver' in window)) return undefined;
    const observer = new ResizeObserver(([entry]) => setWidth(Math.max(280, entry.contentRect.width)));
    observer.observe(ref.current);
    return () => observer.disconnect();
  }, [active]);
  return [ref, width];
}

/**
 * Single-series time chart. `type="column"` for counts, `type="line"` for amounts.
 * One series only, so the title names it and no legend box is drawn.
 */
export function TrendChart({ data, valueKey, type = 'column', color, formatValue = v => v.toLocaleString(), title, loading }) {
  const [showTable, setShowTable] = useState(false);
  const [wrapRef, width] = useWidth(!showTable);
  const [hover, setHover] = useState(null);

  useEffect(() => { setHover(null); }, [data]);

  const values = data.map(d => Number(d[valueKey]) || 0);
  const max = niceMax(Math.max(0, ...values));
  const ticks = [0, max / 2, max];
  const innerW = width - PAD.left - PAD.right;
  const innerH = HEIGHT - PAD.top - PAD.bottom;
  const step = data.length ? innerW / data.length : innerW;
  const barW = Math.max(2, Math.min(24, step - 2));
  const y = v => PAD.top + innerH - (v / max) * innerH;
  const xCenter = i => PAD.left + step * i + step / 2;
  const labelEvery = Math.max(1, Math.ceil(data.length / Math.max(2, Math.floor(innerW / 64))));

  const linePath = useMemo(
    () => values.map((v, i) => `${i ? 'L' : 'M'}${xCenter(i).toFixed(1)},${y(v).toFixed(1)}`).join(' '),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [values.join(','), width, max]
  );
  const areaPath = values.length
    ? `${linePath} L${xCenter(values.length - 1).toFixed(1)},${PAD.top + innerH} L${xCenter(0).toFixed(1)},${PAD.top + innerH} Z`
    : '';

  const total = values.reduce((a, b) => a + b, 0);

  return (
    <div className={`chart ${loading ? 'is-refreshing' : ''}`}>
      <div className="chart-head">
        <h3>{title}</h3>
        <button type="button" className="chart-toggle" onClick={() => setShowTable(s => !s)} aria-pressed={showTable}>
          {showTable ? 'Show chart' : 'Show table'}
        </button>
      </div>

      {showTable ? (
        <div className="chart-table-wrap">
          <table className="ui-table chart-table">
            <thead><tr><th>Period</th><th style={{ textAlign: 'right' }}>{title}</th></tr></thead>
            <tbody>
              {data.map(d => (
                <tr key={d.key}><td>{d.label}</td><td style={{ textAlign: 'right' }}>{formatValue(Number(d[valueKey]) || 0)}</td></tr>
              ))}
            </tbody>
            <tfoot><tr><td>Total</td><td style={{ textAlign: 'right' }}>{formatValue(total)}</td></tr></tfoot>
          </table>
        </div>
      ) : (
        <div className="chart-plot" ref={wrapRef} onMouseLeave={() => setHover(null)}>
          <svg width={width} height={HEIGHT} role="img" aria-label={`${title}: total ${formatValue(total)}`}>
            {ticks.map(t => (
              <g key={t}>
                <line x1={PAD.left} x2={width - PAD.right} y1={y(t)} y2={y(t)} className="chart-grid" />
                <text x={PAD.left - 8} y={y(t)} className="chart-axis" textAnchor="end" dominantBaseline="middle">{compact(t)}</text>
              </g>
            ))}

            {type === 'line' && values.length > 0 && (
              <>
                <path d={areaPath} fill={color} opacity="0.1" />
                <path d={linePath} fill="none" stroke={color} strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" className="chart-line" />
                {hover !== null && hover < values.length && (
                  <>
                    <line x1={xCenter(hover)} x2={xCenter(hover)} y1={PAD.top} y2={PAD.top + innerH} className="chart-crosshair" />
                    <circle cx={xCenter(hover)} cy={y(values[hover])} r="5" fill={color} stroke="var(--card-white)" strokeWidth="2" />
                  </>
                )}
              </>
            )}

            {type === 'column' && values.map((v, i) => {
              const h = Math.max(0, PAD.top + innerH - y(v));
              const x = xCenter(i) - barW / 2;
              const r = Math.min(4, barW / 2, h);
              const top = PAD.top + innerH - h;
              const d = h > 0
                ? `M${x},${PAD.top + innerH} V${top + r} Q${x},${top} ${x + r},${top} H${x + barW - r} Q${x + barW},${top} ${x + barW},${top + r} V${PAD.top + innerH} Z`
                : '';
              return d ? <path key={data[i].key} d={d} fill={color} className={`chart-bar ${hover === i ? 'is-hover' : ''}`} style={{ animationDelay: `${Math.min(i, 30) * 12}ms` }} /> : null;
            })}

            {data.map((d, i) => (i % labelEvery === 0 ? (
              <text key={d.key} x={xCenter(i)} y={HEIGHT - 8} className="chart-axis" textAnchor="middle">{d.label}</text>
            ) : null))}

            {data.map((d, i) => (
              <rect
                key={`hit-${d.key}`}
                x={PAD.left + step * i}
                y={PAD.top}
                width={step}
                height={innerH}
                fill="transparent"
                tabIndex={0}
                aria-label={`${d.label}: ${formatValue(values[i])}`}
                onMouseEnter={() => setHover(i)}
                onFocus={() => setHover(i)}
                onBlur={() => setHover(null)}
              />
            ))}
          </svg>

          {hover !== null && data[hover] && (
            <div
              className="chart-tooltip"
              style={{ left: Math.min(Math.max(xCenter(hover), 70), width - 70), top: Math.max(0, y(values[hover]) - 54) }}
            >
              <strong>{formatValue(values[hover])}</strong>
              <span>{data[hover].label}</span>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

/** Horizontal ranked bars (one hue) with the value at the tip. */
export function BarList({ rows, valueKey, labelKey = 'name', color, formatValue = v => v.toLocaleString(), empty = 'No data for this period.', sub }) {
  const max = Math.max(1, ...rows.map(r => Number(r[valueKey]) || 0));
  if (!rows.length) return <p className="chart-empty">{empty}</p>;

  return (
    <ul className="barlist">
      {rows.map((row, i) => {
        const value = Number(row[valueKey]) || 0;
        return (
          <li key={row[labelKey] + i} className="barlist-row" tabIndex={0} title={`${row[labelKey]}: ${formatValue(value)}`}>
            <div className="barlist-label">
              <span>{row[labelKey]}</span>
              {sub && <small>{sub(row)}</small>}
            </div>
            <div className="barlist-track">
              <span className="barlist-fill" style={{ width: `${(value / max) * 100}%`, background: color }} />
            </div>
            <strong className="barlist-value">{formatValue(value)}</strong>
          </li>
        );
      })}
    </ul>
  );
}

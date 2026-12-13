import { useCallback, useEffect, useRef, useState } from 'react';
import { api, guestLabel, manilaToday, peso, prettyStatus } from '../api';
import { BarList, TrendChart } from './charts';
import { Alert, CountUp, Skeleton } from './ui';

const PERIODS = [
  { id: 'daily', label: 'Daily' },
  { id: 'weekly', label: 'Weekly' },
  { id: 'monthly', label: 'Monthly' },
  { id: 'yearly', label: 'Yearly' },
  { id: 'custom', label: 'Custom' },
];

const BOOKING_COLOR = 'var(--chart-booking)';
const REVENUE_COLOR = 'var(--chart-revenue)';

function Delta({ value, upIsGood = true }) {
  if (value === null || value === undefined) return <span className="an-delta an-delta-flat">New this period</span>;
  if (value === 0) return <span className="an-delta an-delta-flat">No change</span>;
  const up = value > 0;
  const good = up === upIsGood;
  return (
    <span className={`an-delta ${good ? 'an-delta-good' : 'an-delta-bad'}`}>
      <span aria-hidden="true">{up ? '▲' : '▼'}</span> {Math.abs(value)}% <span className="an-delta-vs">vs previous</span>
    </span>
  );
}

function Tile({ label, value, format, delta, upIsGood, note }) {
  return (
    <article className="an-tile">
      <p className="an-tile-label">{label}</p>
      <div className="an-tile-value">{typeof value === 'number' ? <CountUp value={value} format={format} /> : value}</div>
      {delta !== undefined ? <Delta value={delta} upIsGood={upIsGood} /> : note && <span className="an-delta an-delta-flat">{note}</span>}
    </article>
  );
}

export default function AnalyticsDashboard({ endpoint, refreshKey = 0 }) {
  const [period, setPeriod] = useState('monthly');
  const [anchor, setAnchor] = useState(manilaToday());
  const [range, setRange] = useState({ from: '', to: '' });
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const reqId = useRef(0);

  const load = useCallback(async () => {
    if (period === 'custom' && (!range.from || !range.to)) {
      reqId.current += 1;
      setData(null);
      setLoading(false);
      return;
    }
    const id = ++reqId.current;
    const params = new URLSearchParams({ period });
    if (period === 'custom') {
      params.set('from', range.from);
      params.set('to', range.to);
    } else if (anchor) {
      params.set('date', anchor);
    }
    setLoading(true);
    setError('');
    try {
      const res = await api(`${endpoint}?${params}`);
      if (id !== reqId.current) return;
      setData(res);
    } catch (err) {
      if (id !== reqId.current) return;
      setError(err.message);
    } finally {
      if (id === reqId.current) setLoading(false);
    }
  }, [endpoint, period, anchor, range.from, range.to, refreshKey]);

  useEffect(() => { load(); }, [load]);

  const s = data?.summary || {};
  const c = data?.changes || {};
  const fin = data?.includes_financials;

  return (
    <section className="an">
      <div className="an-filters" role="group" aria-label="Analytics period">
        <div className="an-segment">
          {PERIODS.map(p => (
            <button key={p.id} type="button" className={period === p.id ? 'is-active' : ''} aria-pressed={period === p.id} onClick={() => setPeriod(p.id)}>
              {p.label}
            </button>
          ))}
        </div>
        {period === 'custom' ? (
          <div className="an-range">
            <label>From <input type="date" value={range.from} max={range.to || undefined} onChange={e => setRange(r => ({ ...r, from: e.target.value }))} /></label>
            <label>To <input type="date" value={range.to} min={range.from || undefined} onChange={e => setRange(r => ({ ...r, to: e.target.value }))} /></label>
          </div>
        ) : (
          <label className="an-anchor">
            {period === 'daily' ? 'Day' : 'Includes'} <input type="date" value={anchor} onChange={e => setAnchor(e.target.value)} />
          </label>
        )}
        {data && (
          <span className="an-period-label">
            {data.period.from === data.period.to ? data.period.from : `${data.period.from} → ${data.period.to}`} · Philippine time
          </span>
        )}
      </div>

      {period === 'custom' && (!range.from || !range.to) && <p className="an-hint">Choose a start and end date to see the custom range.</p>}
      <Alert>{error}</Alert>
      {loading && !data && <Skeleton variant="stats" count={6} label="Loading analytics…" />}

      {data && (
        <div className={`an-body ${loading ? 'is-refreshing' : ''}`}>
          <div className="an-tiles">
            <Tile label="Total bookings" value={Number(s.total_bookings)} delta={c.total_bookings} />
            {fin && <Tile label="Collected revenue" value={Number(s.revenue)} format={peso} delta={c.revenue} />}
            <Tile label="Pending" value={Number(s.pending)} note="Awaiting review" />
            <Tile label="Confirmed" value={Number(s.confirmed)} note={`Plus ${s.in_preparation.toLocaleString()} in preparation`} />
            <Tile label="Completed" value={Number(s.completed)} delta={c.completed} />
            <Tile label="Cancelled" value={Number(s.cancelled)} delta={c.cancelled} upIsGood={false} />
            <Tile label="Events in next 7 days" value={Number(s.upcoming_events_7_days)} note="Pending, confirmed, or in prep" />
            {fin && <Tile label="Average payment" value={Number(s.average_payment)} format={peso} note={`${s.paid_transactions} paid transactions`} />}
          </div>

          <div className={`an-grid ${fin ? '' : 'an-grid-single'}`}>
            <article className="an-card">
              <TrendChart title="Bookings created" data={data.trend} valueKey="bookings" type="column" color={BOOKING_COLOR} loading={loading} />
            </article>
            {fin && (
              <article className="an-card">
                <TrendChart title="Collected revenue" data={data.trend} valueKey="revenue" type="line" color={REVENUE_COLOR} formatValue={peso} loading={loading} />
                {s.refunded_amount > 0 && <p className="an-footnote">{peso(s.refunded_amount)} of payments made in this period were later refunded and are excluded.</p>}
              </article>
            )}
          </div>

          <div className="an-grid an-grid-3">
            <article className="an-card">
              <h3 className="an-card-title">Booking status</h3>
              <p className="an-card-sub">Bookings created in this period, by current status.</p>
              <BarList rows={data.status_distribution.map(r => ({ ...r, name: prettyStatus(r.status) }))} valueKey="total" color={BOOKING_COLOR} empty="No bookings in this period." />
            </article>
            <article className="an-card">
              <h3 className="an-card-title">Most booked packages</h3>
              <p className="an-card-sub">Excludes cancelled bookings.</p>
              <BarList rows={data.top_packages_by_bookings} valueKey="bookings" color={BOOKING_COLOR} sub={r => guestLabel(r.guests)} />
            </article>
            {fin ? (
              <article className="an-card">
                <h3 className="an-card-title">Top-selling packages</h3>
                <p className="an-card-sub">By collected revenue (paid only).</p>
                <BarList rows={data.top_packages_by_revenue} valueKey="revenue" color={REVENUE_COLOR} formatValue={peso} />
              </article>
            ) : (
              <article className="an-card">
                <h3 className="an-card-title">Compared with previous period</h3>
                <p className="an-card-sub">{data.period.previous_from} → {data.period.previous_to}</p>
                <BarList
                  rows={[
                    { name: 'Bookings now', value: s.total_bookings },
                    { name: 'Bookings before', value: data.previous_summary.total_bookings },
                    { name: 'Completed now', value: s.completed },
                    { name: 'Completed before', value: data.previous_summary.completed },
                  ]}
                  valueKey="value"
                  color={BOOKING_COLOR}
                />
              </article>
            )}
          </div>

          {fin && data.customers && (
            <div className="an-tiles an-tiles-3">
              <Tile label="New customers" value={Number(data.customers.new_customers)} note="Registered in this period" />
              <Tile label="Active customers" value={Number(data.customers.active_customers)} note="Made at least one booking" />
              <Tile label="Repeat customers" value={Number(data.customers.repeat_customers)} note="Two or more bookings" />
            </div>
          )}
        </div>
      )}
    </section>
  );
}

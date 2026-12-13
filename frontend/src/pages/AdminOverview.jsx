import { useEffect, useState } from 'react';
import { api, guestLabel, peso, prettyStatus } from '../api';
import AnalyticsDashboard from '../components/AnalyticsDashboard';
import './AdminOverview.css';
import { CountUp, Skeleton } from '../components/ui';

const MONTHS = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
const STATUS_ORDER = ['pending', 'confirmed', 'in_preparation', 'completed', 'cancelled'];

function splitDate(value) {
  const parts = String(value || '').split('-');
  if (parts.length !== 3) return { day: '—', month: '' };
  return {
    day: String(Number(parts[2])),
    month: MONTHS[Number(parts[1]) - 1] || ''
  };
}

function orderStatuses(rows) {
  return [...rows].sort((a, b) => STATUS_ORDER.indexOf(a.status) - STATUS_ORDER.indexOf(b.status));
}

const STATS = [
  { key: 'total_collected_revenue', label: 'Collected Revenue', icon: '💵', accent: 'accent-green', format: 'money', note: 'Actual paid transactions' },
  { key: 'confirmed_booking_value', label: 'Potential Revenue', icon: '₱', accent: 'accent-gold', format: 'money', note: 'Confirmed + in prep + completed' },
  { key: 'total_bookings', label: 'Total bookings', icon: '✦', accent: 'accent-sage', format: 'int', note: 'All booking requests' },
  { key: 'pending_bookings', label: 'Pending bookings', icon: '◷', accent: 'accent-clay', format: 'int', note: 'Awaiting review' },
  { key: 'upcoming_events', label: 'Upcoming events', icon: '✧', accent: 'accent-cream', format: 'int', note: 'Scheduled from today' },
  { key: 'active_packages', label: 'Active packages', icon: '◈', accent: 'accent-lilac', format: 'int', note: 'Visible to customers' },
];

export default function AdminOverview() {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [refreshKey, setRefreshKey] = useState(0);

  const loadData = () => {
    setLoading(true);
    setError('');
    setRefreshKey(k => k + 1);
    api('/admin/overview')
      .then(setData)
      .catch(err => setError(err.message))
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    loadData();
  }, []);

  if (loading && !data) {
    return <section className="ov-page"><Skeleton variant="stats" count={6} label="Loading dashboard…" /></section>;
  }

  if (error) {
    return <section className="ov-page"><div className="ov-alert" role="alert">{error}</div></section>;
  }

  if (!data) return null;

  const summary = data.summary || {};
  const statuses = orderStatuses(data.statusBreakdown || []);
  const upcoming = data.upcomingEvents || [];
  const recent = data.recentBookings || [];
  const maxStatus = Math.max(1, ...statuses.map(row => Number(row.total) || 0));

  return (
    <section className="ov-page">
      
      <div className="print-only-header">
        <h1>CaterEase Sales & Operations Report</h1>
        <p>Generated on: {new Date().toLocaleString()}</p>
      </div>

      <div className="ov-head no-print">
        <div>
          <span className="eyebrow green">ADMINISTRATOR</span>
          <h1>Business analytics</h1>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: '10px', flexWrap: 'wrap' }}>
          <p>A live snapshot of CaterEase bookings, packages, and customer activity.</p>
          <button onClick={loadData} className="button small outline" disabled={loading}>
            {loading ? 'Refreshing...' : 'Refresh Data'}
          </button>
          <button onClick={() => window.print()} className="button small">
            Export PDF
          </button>
        </div>
      </div>

      <AnalyticsDashboard endpoint="/admin/analytics" refreshKey={refreshKey} />

      <div className="ov-section-head">
        <h2>All-time snapshot</h2>
        <p>Totals across every booking, regardless of the period above.</p>
      </div>

      <div className="ov-stats">
        {STATS.map(stat => {
          const raw = summary[stat.key];
          return (
            <article className={`ov-stat ${stat.accent}`} key={stat.key}>
              <div className="ov-stat-top">
                <span className="ov-stat-icon" aria-hidden="true">{stat.icon}</span>
              </div>
              <p className="ov-stat-label">{stat.label}</p>
              <div className="ov-stat-value"><CountUp value={Number(raw) || 0} format={stat.format === 'money' ? peso : undefined} /></div>
              <p className="ov-stat-note">{stat.note}</p>
            </article>
          );
        })}
      </div>

      <div className="ov-grid">
        <article className="ov-panel">
          <div className="ov-panel-head">
            <div>
              <h2>Status breakdown</h2>
              <p>Where your bookings stand right now.</p>
            </div>
          </div>
          {statuses.length ? (
            <div className="ov-status-list">
              {statuses.map(row => {
                const total = Number(row.total) || 0;
                const width = Math.round((total / maxStatus) * 100);
                return (
                  <div className="ov-status-row" key={row.status}>
                    <span className="ov-status-name">{prettyStatus(row.status)}</span>
                    <div className="ov-status-track">
                      <div className={`ov-status-fill ${row.status}`} style={{ width: `${width}%`, backgroundColor: 'var(--chart-booking)' }} />
                    </div>
                    <span className="ov-status-count">{total}</span>
                  </div>
                );
              })}
            </div>
          ) : (
            <div className="ov-empty">No bookings have been created yet.</div>
          )}
        </article>

        <article className="ov-panel">
          <div className="ov-panel-head">
            <div>
              <h2>Upcoming events</h2>
              <p>Pending and confirmed events from today onward.</p>
            </div>
          </div>
          {upcoming.length ? (
            <div className="ov-event-list">
              {upcoming.map(event => {
                const date = splitDate(event.event_date);
                return (
                  <div className="ov-event" key={event.booking_id}>
                    <div className="ov-event-date">
                      <strong>{date.day}</strong>
                      <small>{date.month}</small>
                    </div>
                    <div className="ov-event-body">
                      <h3>{event.package_name}</h3>
                      <p>{event.event_time} · {guestLabel(event.guest_count)} · {event.full_address || event.venue}</p>
                    </div>
                  </div>
                );
              })}
            </div>
          ) : (
            <div className="ov-empty">No upcoming events scheduled.</div>
          )}
        </article>
      </div>

      <article className="ov-panel ov-recent-panel">
        <div className="ov-panel-head">
          <div>
            <h2>Recent bookings</h2>
            <p>The five most recently created bookings.</p>
          </div>
        </div>
        {recent.length ? (
          <table className="ov-recent-table">
            <thead>
              <tr>
                <th>Customer</th>
                <th>Package</th>
                <th>Event</th>
                <th>Status</th>
                <th>Total</th>
              </tr>
            </thead>
            <tbody>
              {recent.map(booking => (
                <tr key={booking.booking_id}>
                  <td>
                    <div className="ov-cell-stack">
                      <strong>{booking.full_name}</strong>
                      <small>{booking.email}</small>
                    </div>
                  </td>
                  <td>{booking.package_name}</td>
                  <td>
                    <div className="ov-cell-stack">
                      <strong>{booking.event_date}</strong>
                      <small>{booking.event_time}</small>
                    </div>
                  </td>
                  <td><span className={`ov-pill ${booking.status}`}>{prettyStatus(booking.status)}</span></td>
                  <td><span className="ov-money">{peso(booking.quoted_total)}</span></td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : (
          <div className="ov-empty">No bookings to show yet.</div>
        )}
      </article>
    </section>
  );
}
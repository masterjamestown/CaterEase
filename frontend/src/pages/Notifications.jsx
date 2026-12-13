import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, formatDateTime, prettyStatus } from '../api';
import { announceNotificationsChanged } from '../components/NotificationBell';
import { Alert, EmptyState, Skeleton, StatCards } from '../components/ui';

const LEVEL_LABELS = {
  1: 'Level 1 · Warning',
  2: 'Level 2 · Temporary booking restriction',
  3: 'Level 3 · Restricted pending review',
  4: 'Level 4 · Account suspension',
};

function ViolationDetails({ data }) {
  if (!data.violation_id) return null;
  return (
    <dl className="nc-details">
      {data.category_label && (<><dt>Category</dt><dd>{data.category_label}</dd></>)}
      {data.description && (<><dt>What happened</dt><dd>{data.description}</dd></>)}
      {data.level && (<><dt>Warning level</dt><dd>{LEVEL_LABELS[data.level]}{data.status === 'suspected' ? ' (suspected, not confirmed)' : ''}</dd></>)}
      {data.reason && (<><dt>Reason</dt><dd>{data.reason}</dd></>)}
      {data.restriction && (
        <>
          <dt>Restriction</dt>
          <dd>
            {prettyStatus(data.restriction.action)}
            {data.restriction.expires_at ? ` until ${formatDateTime(data.restriction.expires_at)}` : ' until an administrator reviews it'}
          </dd>
        </>
      )}
      {data.occurred_at && (<><dt>Recorded</dt><dd>{formatDateTime(data.occurred_at)}</dd></>)}
      {data.guidance && (<><dt>How to avoid this</dt><dd>{data.guidance}</dd></>)}
      {data.appeal && (<><dt>Appeals</dt><dd>{data.appeal}</dd></>)}
    </dl>
  );
}

export default function Notifications() {
  const [items, setItems] = useState([]);
  const [unread, setUnread] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [filter, setFilter] = useState('all');
  const [expanded, setExpanded] = useState(null);

  const load = useCallback(async () => {
    try {
      const data = await api('/notifications?limit=100');
      setItems(data.notifications);
      setUnread(data.unread_count);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  async function markRead(item) {
    if (item.read_at) return;
    await api(`/notifications/${item.id}/read`, { method: 'PATCH' });
    setItems(list => list.map(n => (n.id === item.id ? { ...n, read_at: new Date().toISOString() } : n)));
    setUnread(u => Math.max(0, u - 1));
    announceNotificationsChanged();
  }

  async function markAll() {
    setError('');
    try {
      await api('/notifications/read-all', { method: 'PATCH' });
      await load();
      announceNotificationsChanged();
    } catch (err) {
      setError(err.message);
    }
  }

  function toggle(item) {
    setExpanded(id => (id === item.id ? null : item.id));
    markRead(item).catch(err => setError(err.message));
  }

  const weekAgo = Date.now() - 7 * 86400000;
  const warnings = items.filter(n => n.kind.startsWith('violation')).length;
  const thisWeek = items.filter(n => new Date(n.created_at).getTime() >= weekAgo).length;
  const total = items.length;

  const isThisWeek = n => new Date(n.created_at).getTime() >= weekAgo;
  const shown = items.filter(n => {
    if (filter === 'unread') return !n.read_at;
    if (filter === 'warnings') return n.kind.startsWith('violation');
    if (filter === 'week') return isThisWeek(n);
    return true;
  });

  return (
    <section className="shell section page-enter">
      <div className="page-heading-row">
        <div>
          <span className="ce-eyebrow">STAY UP TO DATE</span>
          <h1 className="my-bookings-title">Notification <span className="ce-gold-italic">Center</span></h1>
        </div>
        <button type="button" className="ce-btn ce-btn-outline" onClick={markAll} disabled={!unread}>Mark all as read</button>
      </div>

      {!loading && (
        <StatCards items={[
          { key: 'all', label: 'Total notifications', value: total, icon: 'bell', tone: 'green', note: 'Most recent 100 records' },
          { key: 'unread', label: 'Unread', value: unread, total, icon: 'mail', tone: 'gold', note: unread ? 'Awaiting your attention' : 'No unread notifications' },
          { key: 'warnings', label: 'Account warnings', value: warnings, total, icon: 'alert', tone: 'clay', note: 'Violations and restrictions' },
          { key: 'week', label: 'Last 7 days', value: thisWeek, total, icon: 'calendar', tone: 'sage', note: 'Received in the past week' },
        ]} title="Notification summary" />
      )}

      <div className="ui-tabs" role="tablist">
        {[['all', `All (${items.length})`], ['unread', `Unread (${unread})`], ['warnings', `Account warnings (${warnings})`], ['week', `Last 7 days (${thisWeek})`]].map(([id, label]) => (
          <button key={id} role="tab" aria-selected={filter === id} className={filter === id ? 'is-active' : ''} onClick={() => setFilter(id)}>{label}</button>
        ))}
      </div>

      <Alert onClose={() => setError('')}>{error}</Alert>
      {loading && <Skeleton variant="rows" count={4} label="Loading notifications…" />}
      {!loading && !shown.length && (
        <EmptyState icon="🔔" title="Nothing here yet">Updates about your bookings, reports, and account will appear here.</EmptyState>
      )}

      <ul className="nc-list ui-stagger">
        {shown.map(item => (
          <li key={item.id} className={`nc-item ${item.read_at ? '' : 'is-unread'} ${item.kind.startsWith('violation') ? 'is-warning' : ''}`}>
            <button type="button" className="nc-summary" onClick={() => toggle(item)} aria-expanded={expanded === item.id}>
              <span className="nc-marker" aria-hidden="true" />
              <span className="nc-text">
                <strong>{item.title}</strong>
                <span>{item.message}</span>
              </span>
              <small className="nc-time">{formatDateTime(item.created_at)}</small>
            </button>
            {expanded === item.id && (
              <div className="nc-expanded">
                <ViolationDetails data={item.data} />
                {item.data.link && <Link to={item.data.link} className="ce-btn ce-btn-outline ce-btn-sm">Open related page →</Link>}
              </div>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}

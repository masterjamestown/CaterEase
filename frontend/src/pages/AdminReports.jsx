import { useCallback, useEffect, useRef, useState } from 'react';
import { api, formatDateTime, prettyStatus } from '../api';
import { Alert, EmptyState, Modal, Skeleton, StatusPill } from '../components/ui';

const CATEGORIES = ['feedback', 'complaint', 'booking_issue', 'suggestion'];
const STATUSES = ['pending', 'under_review', 'in_progress', 'resolved', 'rejected'];

export function ReportHistory({ history }) {
  return (
    <ol className="rp-history">
      {history.map((h, i) => (
        <li key={i} className={h.is_internal ? 'is-internal' : ''}>
          <div>
            <strong>
              {h.action === 'status_changed' && `${prettyStatus(h.from_status)} → ${prettyStatus(h.to_status)}`}
              {h.action === 'submitted' && 'Submitted'}
              {h.action === 'responded' && 'Responded to customer'}
              {h.action === 'internal_note' && 'Internal update'}
              {(h.action === 'assigned' || h.action === 'unassigned') && 'Assignment'}
            </strong>
            {h.is_internal && <span className="rp-internal-tag">Internal</span>}
          </div>
          {h.note && <p>{h.note}</p>}
          <small>{h.actor?.full_name || 'System'} · {formatDateTime(h.created_at)}</small>
        </li>
      ))}
    </ol>
  );
}

export default function AdminReports() {
  const [reports, setReports] = useState([]);
  const [staff, setStaff] = useState([]);
  const [counts, setCounts] = useState({});
  const [ratingSummary, setRatingSummary] = useState({ average: null, count: 0 });
  const [filters, setFilters] = useState({ category: '', status: '', from: '', to: '' });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [selected, setSelected] = useState(null);
  const [edit, setEdit] = useState({ status: '', assigned_to: '', response: '', note: '' });
  const [saving, setSaving] = useState(false);
  const reqId = useRef(0);

  const load = useCallback(async () => {
    const id = ++reqId.current;
    const params = new URLSearchParams(Object.entries(filters).filter(([, v]) => v));
    setLoading(true);
    try {
      const data = await api(`/admin/reports?${params}`);
      if (id !== reqId.current) return;
      setReports(data.reports);
      setStaff(data.staff);
      setCounts(data.counts || {});
      setRatingSummary(data.rating_summary || { average: null, count: 0 });
    } catch (err) {
      if (id !== reqId.current) return;
      setError(err.message);
    } finally {
      if (id === reqId.current) setLoading(false);
    }
  }, [filters]);

  useEffect(() => { load(); }, [load]);

  function open(report) {
    setSelected(report);
    setEdit({ status: report.status, assigned_to: report.assigned_to?.user_id || '', response: '', note: '' });
  }

  async function save() {
    const payload = {};
    if (edit.status !== selected.status) payload.status = edit.status;
    if (String(edit.assigned_to) !== String(selected.assigned_to?.user_id || '')) payload.assigned_to = edit.assigned_to || null;
    if (edit.response.trim()) payload.response = edit.response.trim();
    if (edit.note.trim()) payload.note = edit.note.trim();
    if (!Object.keys(payload).length) {
      setError('Change the status, assignment, or add a response or note first.');
      return;
    }

    setSaving(true);
    setError('');
    try {
      const res = await api(`/admin/reports/${selected.report_id}`, { method: 'PATCH', body: JSON.stringify(payload) });
      setMessage(`Report #${selected.report_id} updated.`);
      setSelected(res.report);
      setEdit(e => ({ ...e, response: '', note: '' }));
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setSaving(false);
    }
  }

  return (
    <section className="admin-page-wrapper">
      <div className="admin-header">
        <div>
          <span className="ce-eyebrow">CUSTOMER VOICE</span>
          <h1 className="admin-title">Feedback &amp; <span className="ce-gold-italic">Reports</span></h1>
        </div>
        <p className="admin-subtitle">Review customer feedback, complaints, booking problems, and suggestions.</p>
      </div>

      <div className="ui-stat-row">
        <button
          type="button"
          className={`ui-stat-chip ${filters.category === 'feedback' ? 'is-active' : ''}`}
          onClick={() => setFilters(f => ({ ...f, category: f.category === 'feedback' ? '' : 'feedback' }))}
        >
          <strong>{ratingSummary.average !== null ? `${Number(ratingSummary.average).toFixed(2)} ★` : '—'}</strong>
          <span>{ratingSummary.count ? `Avg rating (${ratingSummary.count})` : 'No ratings yet'}</span>
        </button>
        {STATUSES.map(s => (
          <button key={s} type="button" className={`ui-stat-chip ${filters.status === s ? 'is-active' : ''}`} onClick={() => setFilters(f => ({ ...f, status: f.status === s ? '' : s }))}>
            <strong>{counts[s] || 0}</strong><span>{prettyStatus(s)}</span>
          </button>
        ))}
      </div>

      <div className="ui-filter-row">
        <label>Category
          <select value={filters.category} onChange={e => setFilters(f => ({ ...f, category: e.target.value }))}>
            <option value="">All categories</option>
            {CATEGORIES.map(c => <option key={c} value={c}>{prettyStatus(c)}</option>)}
          </select>
        </label>
        <label>Status
          <select value={filters.status} onChange={e => setFilters(f => ({ ...f, status: e.target.value }))}>
            <option value="">All statuses</option>
            {STATUSES.map(s => <option key={s} value={s}>{prettyStatus(s)}</option>)}
          </select>
        </label>
        <label>From <input type="date" value={filters.from} onChange={e => setFilters(f => ({ ...f, from: e.target.value }))} /></label>
        <label>To <input type="date" value={filters.to} onChange={e => setFilters(f => ({ ...f, to: e.target.value }))} /></label>
        {Object.values(filters).some(Boolean) && (
          <button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={() => setFilters({ category: '', status: '', from: '', to: '' })}>Clear</button>
        )}
      </div>

      <Alert onClose={() => setError('')}>{!selected && error}</Alert>
      <Alert type="success" onClose={() => setMessage('')}>{message}</Alert>

      {loading && !reports.length && <Skeleton variant="rows" count={5} label="Loading reports…" />}
      {!loading && !reports.length && <EmptyState icon="✉" title="No reports match these filters" />}

      {reports.length > 0 && (
        <div className="admin-table-card">
          <table className="premium-table">
            <thead>
              <tr><th>Report</th><th>Customer</th><th>Category</th><th>Assigned</th><th>Status</th><th /></tr>
            </thead>
            <tbody>
              {reports.map(r => (
                <tr key={r.report_id}>
                  <td>
                    <div className="user-info-stack">
                      <strong>#{r.report_id} · {r.subject}</strong>
                      <small>{formatDateTime(r.created_at)}{r.rating ? ` · ${'★'.repeat(r.rating)}` : ''}</small>
                    </div>
                  </td>
                  <td><div className="user-info-stack"><strong>{r.customer?.full_name}</strong><small>{r.customer?.email}</small></div></td>
                  <td>{prettyStatus(r.category)}</td>
                  <td>{r.assigned_to?.full_name || <span className="ui-muted">Unassigned</span>}</td>
                  <td><StatusPill status={r.status} /></td>
                  <td style={{ textAlign: 'right' }}><button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={() => open(r)}>Review</button></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <Modal
        open={Boolean(selected)}
        wide
        title={selected ? `Report #${selected.report_id}` : ''}
        onClose={() => { setSelected(null); setError(''); }}
        footer={
          <>
            <button type="button" className="ce-btn ce-btn-outline" onClick={() => { setSelected(null); setError(''); }}>Close</button>
            <button type="button" className="ce-btn ce-btn-gold" onClick={save} disabled={saving}>{saving ? 'Saving…' : 'Save changes'}</button>
          </>
        }
      >
        {selected && (
          <div className="rp-detail">
            <div className="rp-detail-main">
              <Alert onClose={() => setError('')}>{error}</Alert>
              <h3>{selected.subject}</h3>
              <p className="rp-meta">
                {prettyStatus(selected.category)} from {selected.customer?.full_name} ({selected.customer?.email}) · {formatDateTime(selected.created_at)}
                {selected.booking && ` · Booking #${selected.booking.booking_id} (${selected.booking.package_name}, ${selected.booking.event_date})`}
              </p>
              {selected.rating && <p className="rp-rating" aria-label={`${selected.rating} of 5 stars`}>{'★'.repeat(selected.rating)}{'☆'.repeat(5 - selected.rating)}</p>}
              <p className="rp-message">{selected.message}</p>
              {selected.admin_response && (
                <div className="fb-response"><strong>Current response</strong><p>{selected.admin_response}</p></div>
              )}

              <div className="rp-form">
                <label>Status
                  <select value={edit.status} onChange={e => setEdit({ ...edit, status: e.target.value })}>
                    {STATUSES.map(s => <option key={s} value={s}>{prettyStatus(s)}</option>)}
                  </select>
                </label>
                <label>Assign to staff
                  <select value={edit.assigned_to} onChange={e => setEdit({ ...edit, assigned_to: e.target.value })}>
                    <option value="">Unassigned</option>
                    {staff.map(s => <option key={s.user_id} value={s.user_id}>{s.full_name}</option>)}
                  </select>
                </label>
                <label className="rp-span">Response to customer <span className="optional">(visible to the customer)</span>
                  <textarea rows={3} maxLength={3000} value={edit.response} onChange={e => setEdit({ ...edit, response: e.target.value })} />
                </label>
                <label className="rp-span">Internal note <span className="optional">(staff and admins only)</span>
                  <textarea rows={2} maxLength={2000} value={edit.note} onChange={e => setEdit({ ...edit, note: e.target.value })} />
                </label>
              </div>
            </div>
            <aside className="rp-detail-side">
              <h4>History</h4>
              <ReportHistory history={selected.history} />
            </aside>
          </div>
        )}
      </Modal>
    </section>
  );
}

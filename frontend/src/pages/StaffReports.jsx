import { useCallback, useEffect, useState } from 'react';
import { api, formatDateTime, prettyStatus } from '../api';
import { Alert, EmptyState, Skeleton, StatusPill } from '../components/ui';
import { ReportHistory } from './AdminReports';

const STAFF_STATUSES = ['under_review', 'in_progress', 'resolved'];

export default function StaffReports() {
  const [reports, setReports] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [drafts, setDrafts] = useState({});
  const [busy, setBusy] = useState(null);

  const load = useCallback(async () => {
    try {
      setReports(await api('/staff/reports'));
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  async function update(report) {
    const draft = drafts[report.report_id] || {};
    const payload = {};
    if (draft.status && draft.status !== report.status) payload.status = draft.status;
    if (draft.note?.trim()) payload.note = draft.note.trim();
    if (!Object.keys(payload).length) {
      setError('Choose a new status or write an internal update first.');
      return;
    }
    setBusy(report.report_id);
    setError('');
    try {
      await api(`/staff/reports/${report.report_id}`, { method: 'PATCH', body: JSON.stringify(payload) });
      setMessage(`Report #${report.report_id} updated.`);
      setDrafts(d => ({ ...d, [report.report_id]: {} }));
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  return (
    <section className="admin-page-wrapper">
      <div className="admin-header">
        <div>
          <span className="ce-eyebrow">ASSIGNED TO YOU</span>
          <h1 className="admin-title">Assigned Customer <span className="ce-gold-italic">Reports</span></h1>
        </div>
        <p className="admin-subtitle">Customer reports an administrator assigned to you. Update their progress and leave internal notes.</p>
      </div>

      <Alert onClose={() => setError('')}>{error}</Alert>
      <Alert type="success" onClose={() => setMessage('')}>{message}</Alert>
      {loading && <Skeleton variant="cards" count={2} label="Loading assigned reports…" />}
      {!loading && !reports.length && <EmptyState icon="✓" title="No reports assigned to you">When an administrator assigns a report to you, it will appear here.</EmptyState>}

      <div className="sr-grid ui-stagger">
        {reports.map(r => {
          const closed = r.status === 'resolved' || r.status === 'rejected';
          const draft = drafts[r.report_id] || {};
          return (
            <article key={r.report_id} className="sr-card ui-lift">
              <div className="sr-head">
                <div>
                  <small>#{r.report_id} · {prettyStatus(r.category)} · {formatDateTime(r.created_at)}</small>
                  <h3>{r.subject}</h3>
                </div>
                <StatusPill status={r.status} />
              </div>
              <p className="sr-customer">{r.customer?.full_name} · {r.customer?.email}{r.booking ? ` · Booking #${r.booking.booking_id}` : ''}</p>
              <p className="rp-message">{r.message}</p>
              <details className="fb-timeline">
                <summary>History ({r.history.length})</summary>
                <ReportHistory history={r.history} />
              </details>
              {closed ? (
                <p className="ui-muted">This report is closed. Ask an administrator to reopen it if more work is needed.</p>
              ) : (
                <div className="sr-actions">
                  <label>Progress
                    <select value={draft.status || r.status} onChange={e => setDrafts(d => ({ ...d, [r.report_id]: { ...draft, status: e.target.value } }))}>
                      {!STAFF_STATUSES.includes(r.status) && <option value={r.status}>{prettyStatus(r.status)}</option>}
                      {STAFF_STATUSES.map(s => <option key={s} value={s}>{prettyStatus(s)}</option>)}
                    </select>
                  </label>
                  <label>Internal update
                    <textarea rows={2} maxLength={2000} value={draft.note || ''} onChange={e => setDrafts(d => ({ ...d, [r.report_id]: { ...draft, note: e.target.value } }))} />
                  </label>
                  <button type="button" className="ce-btn ce-btn-gold ce-btn-sm" onClick={() => update(r)} disabled={busy === r.report_id}>
                    {busy === r.report_id ? 'Saving…' : 'Save update'}
                  </button>
                </div>
              )}
            </article>
          );
        })}
      </div>
    </section>
  );
}

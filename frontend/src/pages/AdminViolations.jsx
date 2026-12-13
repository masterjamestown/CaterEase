import { useCallback, useEffect, useRef, useState } from 'react';
import { api, formatDateTime, prettyStatus } from '../api';
import { Alert, EmptyState, Modal, Skeleton, StatCards, StatusPill } from '../components/ui';
import { useConfirm } from '../components/ConfirmDialog';

const CATEGORIES = {
  duplicate_submission: 'Repeated duplicate booking submissions',
  excessive_attempts: 'Excessive booking attempts',
  booking_abuse: 'Abuse of booking functionality',
  policy_violation: 'Booking policy violation',
  other: 'Other',
};

const LEVELS = [
  { level: 1, label: 'Level 1 — Warning', help: 'Notifies the customer. No restriction.' },
  { level: 2, label: 'Level 2 — Temporary booking restriction', help: 'Blocks new bookings for a set number of days.' },
  { level: 3, label: 'Level 3 — Extended restriction (requires review)', help: 'Blocks new bookings until an admin lifts it.' },
  { level: 4, label: 'Level 4 — Account suspension', help: 'Blocks login and signs the customer out. Use only when justified.' },
];

const TABS = [
  { id: '', label: 'All', count: 'total' },
  { id: 'suspected', label: 'Suspected', count: 'suspected' },
  { id: 'active', label: 'Active restrictions', count: 'active' },
  { id: 'appeals', label: 'Pending appeals', count: 'appeals' },
  { id: 'confirmed', label: 'Confirmed', count: 'confirmed' },
  { id: 'dismissed', label: 'Dismissed', count: 'dismissed' },
];

const blankIssue = { user_id: '', category: 'policy_violation', severity: 'low', description: '', level: 1, reason: '', restriction_days: 3 };

function LevelFields({ value, onChange }) {
  return (
    <>
      <fieldset className="vl-levels">
        <legend>Warning level</legend>
        {LEVELS.map(l => (
          <label key={l.level} className={`vl-level ${Number(value.level) === l.level ? 'is-active' : ''} ${l.level === 4 ? 'is-severe' : ''}`}>
            <input type="radio" name="level" checked={Number(value.level) === l.level} onChange={() => onChange({ ...value, level: l.level })} />
            <span><strong>{l.label}</strong><small>{l.help}</small></span>
          </label>
        ))}
      </fieldset>
      {Number(value.level) === 2 && (
        <label>Restriction length (days)
          <input type="number" min="1" max="90" value={value.restriction_days} onChange={e => onChange({ ...value, restriction_days: e.target.value })} />
        </label>
      )}
      <label>Reason for this action <span className="optional">(shown to the customer)</span>
        <textarea required rows={3} minLength={5} maxLength={1000} value={value.reason} onChange={e => onChange({ ...value, reason: e.target.value })} />
      </label>
    </>
  );
}

export default function AdminViolations() {
  const confirm = useConfirm();
  const [tab, setTab] = useState('');
  const [violations, setViolations] = useState([]);
  const [counts, setCounts] = useState({});
  const [customers, setCustomers] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [modal, setModal] = useState(null);
  const [form, setForm] = useState({});
  const [saving, setSaving] = useState(false);
  const reqId = useRef(0);

  const load = useCallback(async () => {
    const id = ++reqId.current;
    setLoading(true);
    try {
      const data = await api(`/admin/violations${tab ? `?status=${tab}` : ''}`);
      if (id !== reqId.current) return;
      setViolations(data.violations);
      setCounts(data.counts);
    } catch (err) {
      if (id !== reqId.current) return;
      setError(err.message);
    } finally {
      if (id === reqId.current) setLoading(false);
    }
  }, [tab]);

  useEffect(() => { load(); }, [load]);

  useEffect(() => {
    api('/admin/users').then(users => setCustomers(users.filter(u => u.role === 'customer'))).catch(() => {});
  }, []);

  function openModal(type, violation = null) {
    setError('');
    setModal({ type, violation });
    if (type === 'issue') setForm(blankIssue);
    if (type === 'review') setForm({ decision: 'confirm', level: 1, reason: '', restriction_days: 3 });
    if (type === 'lift') setForm({ reason: '' });
    if (type === 'appeal') setForm({ decision: 'accept', response: '' });
  }

  async function submit(e) {
    e.preventDefault();
    const { type, violation } = modal;
    const routes = {
      issue: ['/admin/violations', 'POST'],
      review: [`/admin/violations/${violation?.violation_id}/review`, 'PATCH'],
      lift: [`/admin/violations/${violation?.violation_id}/lift`, 'PATCH'],
      appeal: [`/admin/violations/${violation?.violation_id}/appeal`, 'PATCH'],
    };
    const payload = { ...form };
    if (Number(payload.level) !== 2) delete payload.restriction_days;
    if (type === 'review' && payload.decision === 'dismiss') {
      delete payload.level;
      delete payload.restriction_days;
    }
    if (Number(payload.level) === 4 && !(await confirm({ title: 'Suspend this account?', message: 'The customer will be signed out immediately and unable to log in until you lift the suspension.', confirmLabel: 'Suspend account', tone: 'danger' }))) return;

    setSaving(true);
    setError('');
    try {
      const [url, method] = routes[type];
      const res = await api(url, { method, body: JSON.stringify(payload) });
      setMessage(res.message);
      setModal(null);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setSaving(false);
    }
  }

  const titles = { issue: 'Issue a warning', review: 'Review suspected violation', lift: 'Lift restriction', appeal: 'Review appeal' };

  return (
    <section className="admin-page-wrapper">
      <div className="admin-header">
        <div>
          <span className="ce-eyebrow">ACCOUNT SAFETY</span>
          <h1 className="admin-title">Violations &amp; <span className="ce-gold-italic">Warnings</span></h1>
        </div>
        <div className="ui-row">
          <p className="admin-subtitle">Automated detection only flags <em>suspected</em> activity. Restrictions and suspensions always need your review.</p>
          <button type="button" className="ce-btn ce-btn-gold" onClick={() => openModal('issue')}>Issue warning</button>
        </div>
      </div>

      <StatCards items={[
        { key: 'total', label: 'Total records', value: counts.total, icon: 'folder', tone: 'green', note: 'All warnings and flags' },
        { key: 'suspected', label: 'Awaiting review', value: counts.suspected, total: counts.total, icon: 'search', tone: 'gold', note: 'Flagged automatically' },
        { key: 'appeals', label: 'Pending appeals', value: counts.appeals, total: counts.total, icon: 'mail', tone: 'lilac', note: 'Requests for reconsideration' },
        { key: 'active', label: 'Active restrictions', value: counts.active, total: counts.total, icon: 'ban', tone: 'clay', note: 'Accounts unable to book' },
        { key: 'confirmed', label: 'Confirmed', value: counts.confirmed, total: counts.total, icon: 'check', tone: 'sage', note: `${counts.dismissed || 0} dismissed` },
      ]} title="Violation summary" />

      <div className="ui-tabs" role="tablist">
        {TABS.map(t => (
          <button key={t.id} role="tab" aria-selected={tab === t.id} className={tab === t.id ? 'is-active' : ''} onClick={() => setTab(t.id)}>
            {t.label}{counts[t.count] !== undefined ? ` (${counts[t.count]})` : ''}
          </button>
        ))}
      </div>

      <Alert onClose={() => setError('')}>{!modal && error}</Alert>
      <Alert type="success" onClose={() => setMessage('')}>{message}</Alert>
      {loading && !violations.length && <Skeleton variant="rows" count={4} label="Loading violations…" />}
      {!loading && !violations.length && <EmptyState icon="✓" title="Nothing to show">No violations match this view.</EmptyState>}

      {violations.length > 0 && (
        <div className="admin-table-card">
          <table className="premium-table">
            <thead>
              <tr><th>Customer</th><th>Violation</th><th>Level / action</th><th>Status</th><th>Warning read</th><th /></tr>
            </thead>
            <tbody>
              {violations.map(v => (
                <tr key={v.violation_id}>
                  <td><div className="user-info-stack"><strong>{v.customer?.full_name}</strong><small>{v.customer?.email}</small></div></td>
                  <td>
                    <div className="user-info-stack">
                      <strong>{v.category_label}</strong>
                      <small>{v.description}</small>
                      <small>
                        {formatDateTime(v.created_at)} · {v.source === 'automated'
                          ? `Automated${v.reviewer ? ` · reviewed by ${v.reviewer}` : ''}`
                          : `Admin${v.reviewer ? ` (${v.reviewer})` : ''}`}
                      </small>
                    </div>
                  </td>
                  <td>
                    <div className="user-info-stack">
                      <strong>Level {v.level}</strong>
                      <small>{prettyStatus(v.action)}{v.restriction_expires_at ? ` until ${formatDateTime(v.restriction_expires_at)}` : ''}</small>
                      {v.restriction_lifted_at && <small>Lifted {formatDateTime(v.restriction_lifted_at)}{v.lifted_by ? ` by ${v.lifted_by}` : ''}</small>}
                    </div>
                  </td>
                  <td>
                    <div className="acct-badges">
                      <StatusPill status={v.status} />
                      {v.is_active_restriction && <StatusPill status="restricted" label="Active" />}
                      {v.appeal_status && <StatusPill status={`appeal-${v.appeal_status}`} label={`Appeal ${v.appeal_status}`} />}
                    </div>
                    {v.appeal_reviewed_by && <small className="ui-muted">Appeal reviewed by {v.appeal_reviewed_by}</small>}
                  </td>
                  <td>{v.notification_read === null ? <span className="ui-muted">—</span> : v.notification_read ? 'Read' : <span className="ui-muted">Unread</span>}</td>
                  <td>
                    <div className="table-actions">
                      {v.status === 'suspected' && <button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={() => openModal('review', v)}>Review</button>}
                      {v.is_active_restriction && <button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={() => openModal('lift', v)}>Lift</button>}
                      {v.appeal_status === 'pending' && <button type="button" className="ce-btn ce-btn-gold ce-btn-sm" onClick={() => openModal('appeal', v)}>Appeal</button>}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <Modal
        open={Boolean(modal)}
        title={modal ? titles[modal.type] : ''}
        onClose={() => { setModal(null); setError(''); }}
        footer={
          <>
            <button type="button" className="ce-btn ce-btn-outline" onClick={() => { setModal(null); setError(''); }}>Cancel</button>
            <button type="submit" form="violation-form" className="ce-btn ce-btn-gold" disabled={saving}>{saving ? 'Saving…' : 'Confirm'}</button>
          </>
        }
      >
        {modal && (
          <form id="violation-form" className="vl-form" onSubmit={submit}>
            <Alert>{error}</Alert>
            {modal.violation && (
              <div className="vl-summary">
                <strong>{modal.violation.customer?.full_name}</strong> · {modal.violation.category_label}
                <p>{modal.violation.description}</p>
                {modal.type === 'appeal' && <p className="vl-appeal"><strong>Appeal:</strong> {modal.violation.appeal_message}</p>}
              </div>
            )}

            {modal.type === 'issue' && (
              <>
                <label>Customer
                  <select required value={form.user_id} onChange={e => setForm({ ...form, user_id: e.target.value })}>
                    <option value="">Select a customer</option>
                    {customers.map(c => <option key={c.user_id} value={c.user_id}>{c.full_name} · {c.email}</option>)}
                  </select>
                </label>
                <div className="admin-field-pair">
                  <label>Category
                    <select value={form.category} onChange={e => setForm({ ...form, category: e.target.value })}>
                      {Object.entries(CATEGORIES).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
                    </select>
                  </label>
                  <label>Severity
                    <select value={form.severity} onChange={e => setForm({ ...form, severity: e.target.value })}>
                      <option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option>
                    </select>
                  </label>
                </div>
                <label>What happened <span className="optional">(shown to the customer)</span>
                  <textarea required rows={3} minLength={5} maxLength={2000} value={form.description} onChange={e => setForm({ ...form, description: e.target.value })} />
                </label>
                <LevelFields value={form} onChange={setForm} />
              </>
            )}

            {modal.type === 'review' && (
              <>
                <div className="ui-tabs ui-tabs-compact">
                  {['confirm', 'dismiss'].map(d => (
                    <button type="button" key={d} className={form.decision === d ? 'is-active' : ''} onClick={() => setForm({ ...form, decision: d })}>
                      {d === 'confirm' ? 'Confirm violation' : 'Dismiss (false positive)'}
                    </button>
                  ))}
                </div>
                {form.decision === 'confirm' ? (
                  <LevelFields value={form} onChange={setForm} />
                ) : (
                  <label>Reason for dismissing
                    <textarea required rows={3} minLength={5} maxLength={1000} value={form.reason} onChange={e => setForm({ ...form, reason: e.target.value })} />
                  </label>
                )}
              </>
            )}

            {modal.type === 'lift' && (
              <label>Reason for lifting the restriction
                <textarea required rows={3} minLength={5} maxLength={1000} value={form.reason} onChange={e => setForm({ ...form, reason: e.target.value })} />
              </label>
            )}

            {modal.type === 'appeal' && (
              <>
                <div className="ui-tabs ui-tabs-compact">
                  {['accept', 'reject'].map(d => (
                    <button type="button" key={d} className={form.decision === d ? 'is-active' : ''} onClick={() => setForm({ ...form, decision: d })}>
                      {d === 'accept' ? 'Accept (dismiss & lift)' : 'Reject (keep decision)'}
                    </button>
                  ))}
                </div>
                <label>Response to the customer
                  <textarea required rows={3} minLength={5} maxLength={2000} value={form.response} onChange={e => setForm({ ...form, response: e.target.value })} />
                </label>
              </>
            )}
          </form>
        )}
      </Modal>
    </section>
  );
}

import { useCallback, useEffect, useState } from 'react';
import { api, formatDateTime, prettyStatus } from '../api';
import { useAuth } from '../AuthContext';
import { Alert, EmptyState, Skeleton, StatusPill } from '../components/ui';
import ProfileSettings from '../components/ProfileSettings';

const STATE_COPY = {
  good: { title: 'Good standing', text: 'Your account has no warnings or restrictions.' },
  warned: { title: 'Warnings on record', text: 'Your account has warnings, but you can still book.' },
  restricted: { title: 'Booking restricted', text: 'You cannot create new bookings right now. Existing bookings are unaffected.' },
  suspended: { title: 'Account suspended', text: 'Your account is suspended.' },
};

export default function Account() {
  const { user } = useAuth();
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [appealFor, setAppealFor] = useState(null);
  const [appealText, setAppealText] = useState('');
  const [sending, setSending] = useState(false);

  const load = useCallback(async () => {
    try {
      setData(await api('/account/status'));
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  async function submitAppeal(e) {
    e.preventDefault();
    setSending(true);
    setError('');
    try {
      const res = await api(`/account/violations/${appealFor}/appeal`, { method: 'POST', body: JSON.stringify({ message: appealText }) });
      setMessage(res.message);
      setAppealFor(null);
      setAppealText('');
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setSending(false);
    }
  }

  if (loading) return <section className="shell section"><Skeleton variant="stats" count={3} label="Loading your account…" /></section>;

  const standing = data?.standing;
  const copy = STATE_COPY[standing?.state || 'good'];

  return (
    <section className="shell section page-enter">
      <span className="ce-eyebrow">YOUR ACCOUNT</span>
      <h1 className="my-bookings-title">Account <span className="ce-gold-italic">&amp; warnings</span></h1>

      <Alert onClose={() => setError('')}>{error}</Alert>
      <Alert type="success" onClose={() => setMessage('')}>{message}</Alert>

      {data && (
        <>
          <div className="acct-grid">
            <article className={`acct-card acct-state-${standing.state}`}>
              <span className="acct-label">Account standing</span>
              <h2>{copy.title}</h2>
              <p>{copy.text}</p>
              {standing.restriction && (
                <p className="acct-restriction">
                  {standing.restriction.expires_at
                    ? `Restriction ends ${formatDateTime(standing.restriction.expires_at)}.`
                    : 'This restriction lasts until an administrator reviews it.'}
                  {standing.restriction.reason && <><br />Reason: {standing.restriction.reason}</>}
                </p>
              )}
            </article>
            <article className="acct-card">
              <span className="acct-label">Today's booking allowance</span>
              <h2>{data.allowance.remaining} of {data.allowance.limit} left</h2>
              <p>Resets at midnight Philippine time ({formatDateTime(data.allowance.resets_at)}). Cancelled bookings still count toward the day they were made.</p>
            </article>
            <article className="acct-card">
              <span className="acct-label">Signed in as</span>
              <h2 className="acct-name">{user?.full_name}</h2>
              <p>{user?.email}</p>
            </article>
          </div>

          <h2 className="acct-section-title">Profile &amp; password</h2>
          <ProfileSettings />

          <div className="acct-policy">
            <h2>Booking policy</h2>
            <p>{data.guidance}</p>
            <p>Questions or an appeal outside the app? Contact <a className="ui-link" href={`mailto:${data.support_email}`}>{data.support_email}</a>.</p>
          </div>

          <h2 className="acct-section-title">Warning &amp; restriction history</h2>
          {!data.violations.length && <EmptyState icon="✓" title="No warnings">You have never received an account warning.</EmptyState>}

          <ul className="acct-violations">
            {data.violations.map(v => (
              <li key={v.violation_id} className="acct-violation">
                <div className="acct-violation-head">
                  <div>
                    <strong>{v.category_label}</strong>
                    <small>Recorded {formatDateTime(v.created_at)} · Level {v.level} · {v.source === 'automated' ? 'Automated detection' : 'Issued by an administrator'}</small>
                  </div>
                  <div className="acct-badges">
                    <StatusPill status={v.status} label={v.status === 'suspected' ? 'Suspected' : prettyStatus(v.status)} />
                    {v.is_active_restriction && <StatusPill status="restricted" label="Active restriction" />}
                  </div>
                </div>
                <p>{v.description}</p>
                {v.action_reason && <p className="acct-meta"><strong>Administrator note:</strong> {v.action_reason}</p>}
                {v.action !== 'none' && (
                  <p className="acct-meta">
                    <strong>Action:</strong> {prettyStatus(v.action)}
                    {v.restriction_expires_at && ` until ${formatDateTime(v.restriction_expires_at)}`}
                    {v.restriction_lifted_at && ` · lifted ${formatDateTime(v.restriction_lifted_at)}`}
                  </p>
                )}
                {v.appeal_status && (
                  <div className="acct-appeal-box">
                    <strong>Your appeal ({v.appeal_status})</strong>
                    <p>{v.appeal_message}</p>
                    {v.appeal_response && <p><strong>Response:</strong> {v.appeal_response}</p>}
                  </div>
                )}
                {v.can_appeal && appealFor !== v.violation_id && (
                  <button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={() => { setAppealFor(v.violation_id); setAppealText(''); }}>
                    Appeal this {v.status === 'suspected' ? 'notice' : 'warning'}
                  </button>
                )}
                {appealFor === v.violation_id && (
                  <form className="acct-appeal-form" onSubmit={submitAppeal}>
                    <label>
                      Explain why this should be reviewed
                      <textarea required minLength={10} maxLength={2000} rows={4} value={appealText} onChange={e => setAppealText(e.target.value)} />
                    </label>
                    <div className="ui-row">
                      <button type="submit" className="ce-btn ce-btn-gold ce-btn-sm" disabled={sending}>{sending ? 'Sending…' : 'Submit appeal'}</button>
                      <button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={() => setAppealFor(null)}>Cancel</button>
                    </div>
                  </form>
                )}
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  );
}

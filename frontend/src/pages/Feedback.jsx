import { useCallback, useEffect, useState } from 'react';
import { api, formatDateTime, prettyStatus } from '../api';
import { Alert, EmptyState, Skeleton, StatusPill } from '../components/ui';

const CATEGORIES = [
  { id: 'feedback', label: 'Feedback & rating', hint: 'Tell us how we did and rate your experience.' },
  { id: 'complaint', label: 'Complaint', hint: 'Something went wrong and you would like us to address it.' },
  { id: 'booking_issue', label: 'Booking problem', hint: 'An issue with a specific booking.' },
  { id: 'suggestion', label: 'Suggestion', hint: 'An idea to improve CaterEase.' },
];

const empty = { category: 'feedback', subject: '', message: '', rating: 0, booking_id: '' };

function Stars({ value, onChange, readOnly }) {
  return (
    <div className="stars" role={readOnly ? 'img' : 'radiogroup'} aria-label={`Rating: ${value || 'none'} of 5`}>
      {[1, 2, 3, 4, 5].map(n => (
        readOnly ? (
          <span key={n} className={n <= value ? 'is-on' : ''} aria-hidden="true">★</span>
        ) : (
          <button key={n} type="button" role="radio" aria-checked={value === n} aria-label={`${n} star${n > 1 ? 's' : ''}`} className={n <= value ? 'is-on' : ''} onClick={() => onChange(n)}>★</button>
        )
      ))}
    </div>
  );
}

export default function Feedback() {
  const [form, setForm] = useState(empty);
  const [reports, setReports] = useState([]);
  const [bookings, setBookings] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const load = useCallback(async () => {
    try {
      const [mine, myBookings] = await Promise.all([api('/reports/mine'), api('/bookings/mine')]);
      setReports(mine);
      setBookings(myBookings);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  async function submit(e) {
    e.preventDefault();
    setSaving(true);
    setError('');
    setMessage('');
    try {
      const payload = {
        ...form,
        rating: form.category === 'feedback' ? (form.rating || null) : null,
        booking_id: (form.category === 'booking_issue' || form.category === 'complaint') ? (form.booking_id || null) : null,
      };
      const res = await api('/reports', { method: 'POST', body: JSON.stringify(payload) });
      setMessage(res.message);
      setForm(empty);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setSaving(false);
    }
  }

  const category = CATEGORIES.find(c => c.id === form.category);

  return (
    <section className="shell section page-enter">
      <span className="ce-eyebrow">WE'RE LISTENING</span>
      <h1 className="my-bookings-title">Feedback <span className="ce-gold-italic">&amp; reports</span></h1>

      <div className="fb-layout">
        <form className="form-card fb-form" onSubmit={submit}>
          <h2>Send us a message</h2>
          <Alert onClose={() => setError('')}>{error}</Alert>
          <Alert type="success" onClose={() => setMessage('')}>{message}</Alert>

          <fieldset className="fb-categories">
            <legend>What is this about?</legend>
            {CATEGORIES.map(c => (
              <label key={c.id} className={`fb-chip ${form.category === c.id ? 'is-active' : ''}`}>
                <input
                  type="radio"
                  name="category"
                  value={c.id}
                  checked={form.category === c.id}
                  onChange={() => setForm(f => ({
                    ...f,
                    category: c.id,
                    rating: c.id === 'feedback' ? f.rating : 0,
                    booking_id: (c.id === 'booking_issue' || c.id === 'complaint') ? f.booking_id : '',
                  }))}
                />
                {c.label}
              </label>
            ))}
          </fieldset>
          <p className="fb-hint">{category.hint}</p>

          {form.category === 'feedback' && (
            <div className="fb-field">
              <span className="fb-label">Your rating</span>
              <Stars value={form.rating} onChange={rating => setForm({ ...form, rating })} />
              <p className="fb-hint">4- and 5-star feedback may be shown on our homepage after review, with your first name and last initial only.</p>
            </div>
          )}

          {(form.category === 'booking_issue' || form.category === 'complaint') && (
            <label className="fb-field">
              Related booking {form.category === 'complaint' && <span className="optional">(optional)</span>}
              <select required={form.category === 'booking_issue'} value={form.booking_id} onChange={e => setForm({ ...form, booking_id: e.target.value })}>
                <option value="">{bookings.length ? 'Select a booking' : 'You have no bookings yet'}</option>
                {bookings.map(b => (
                  <option key={b.booking_id} value={b.booking_id}>#{b.booking_id} · {b.package_name} · {b.event_date}</option>
                ))}
              </select>
            </label>
          )}

          <label className="fb-field">
            Subject
            <input required minLength={3} maxLength={150} value={form.subject} onChange={e => setForm({ ...form, subject: e.target.value })} />
          </label>
          <label className="fb-field">
            Message
            <textarea required minLength={10} maxLength={3000} rows={5} value={form.message} onChange={e => setForm({ ...form, message: e.target.value })} />
          </label>

          <button type="submit" className="ce-btn ce-btn-gold ce-btn-full" disabled={saving || (form.category === 'feedback' && !form.rating)}>
            {saving ? 'Sending…' : 'Submit'}
          </button>
        </form>

        <div className="fb-history">
          <h2>Your submissions</h2>
          {loading && <Skeleton variant="rows" count={3} label="Loading your submissions…" />}
          {!loading && !reports.length && <EmptyState icon="✉" title="No submissions yet">Your feedback and reports will appear here with their status.</EmptyState>}
          <ul className="fb-list ui-stagger">
            {reports.map(r => (
              <li key={r.report_id} className="fb-item">
                <div className="fb-item-head">
                  <div>
                    <small>#{r.report_id} · {prettyStatus(r.category)} · {formatDateTime(r.created_at)}</small>
                    <strong>{r.subject}</strong>
                  </div>
                  <StatusPill status={r.status} />
                </div>
                {r.rating && <Stars value={r.rating} readOnly />}
                {r.booking && <p className="fb-meta">Booking #{r.booking.booking_id} · {r.booking.package_name} · {r.booking.event_date}</p>}
                <p>{r.message}</p>
                {r.admin_response && (
                  <div className="fb-response">
                    <strong>Response from CaterEase</strong>
                    <p>{r.admin_response}</p>
                    <small>{formatDateTime(r.responded_at)}</small>
                  </div>
                )}
                {r.history.length > 1 && (
                  <details className="fb-timeline">
                    <summary>Status history</summary>
                    <ol>
                      {r.history.map((h, i) => (
                        <li key={i}>
                          <span>{h.action === 'status_changed' ? `Status: ${prettyStatus(h.from_status)} → ${prettyStatus(h.to_status)}` : h.action === 'responded' ? 'Response added' : 'Submitted'}</span>
                          <small>{formatDateTime(h.created_at)}</small>
                        </li>
                      ))}
                    </ol>
                  </details>
                )}
              </li>
            ))}
          </ul>
        </div>
      </div>
    </section>
  );
}

import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { api, formatDate, manilaToday, peso, prettyStatus } from '../api';
import { useConfirm } from '../components/ConfirmDialog';
import { Alert, Modal, Skeleton } from '../components/ui';
import { useScrollIntoView } from '../components/useScrollIntoView';

function daysUntil(dateString) {
  const today = new Date(`${manilaToday()}T00:00:00`);
  const event = new Date(`${dateString}T00:00:00`);
  return Math.round((event - today) / 86400000);
}

export default function MyBookings() {
  const [bookings, setBookings] = useState([]);
  const [rules, setRules] = useState(null);
  const [error, setError] = useState('');
  const errorRef = useScrollIntoView(error);
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [params] = useSearchParams();
  const [busy, setBusy] = useState(null);
  const [editing, setEditing] = useState(null);
  const [editForm, setEditForm] = useState({});
  const [editError, setEditError] = useState('');
  const [saving, setSaving] = useState(false);
  const confirm = useConfirm();

  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 4;

  const loadBookings = () => {
    setLoading(true);
    return api('/bookings/mine')
      .then(setBookings)
      .catch(err => setError(err.message))
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    loadBookings();
    api('/bookings/rules').then(setRules).catch(() => {});
  }, []);

  const cutoff = rules?.cancellation_cutoff_days ?? 3;

  function canCancel(item) {
    if (item.status === 'pending') return daysUntil(item.event_date) >= 0;
    if (item.status === 'confirmed') return daysUntil(item.event_date) >= cutoff;
    return false;
  }

  // Mirrors the server: pending, unpaid bookings can be edited until the day
  // before the event. Keeping the current date is always allowed; a new date
  // needs the usual notice, so the earliest-date minimum only applies once the
  // date is changed (otherwise it would block saving an unchanged near date).
  const leadDays = rules?.lead_days ?? 3;
  const canEdit = item =>
    item.status === 'pending' && item.payment_status !== 'paid' && daysUntil(item.event_date) >= 1;
  const insideNotice = Boolean(editing) && daysUntil(editing.event_date) < leadDays;
  const dateChanged = Boolean(editing) && editForm.event_date !== editing.event_date;

  async function cancelBooking(item) {
    const paid = item.payment_status === 'paid';
    const ok = await confirm({
      title: `Cancel booking #${item.booking_id}?`,
      message: `${item.package_name} on ${item.event_date}. ${paid
        ? 'This booking is paid; our team will process your refund and notify you.'
        : 'This cannot be undone.'} Cancelled bookings still count toward today's booking limit.`,
      confirmLabel: 'Cancel booking',
      cancelLabel: 'Keep booking',
      tone: 'danger',
    });
    if (!ok) return;

    setBusy(item.booking_id);
    setError('');
    setMessage('');
    try {
      const res = await api(`/bookings/${item.booking_id}/cancel`, { method: 'PATCH' });
      setMessage(res.message);
      await loadBookings();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  async function payOnline(item) {
    const ok = await confirm({
      title: 'Pay online',
      message: `Pay ${peso(item.quoted_total)} for booking #${item.booking_id} via GCash/Card (simulated). Payment does not confirm the booking; our team still reviews it.`,
      confirmLabel: `Pay ${peso(item.quoted_total)}`,
    });
    if (!ok) return;

    setBusy(item.booking_id);
    setError('');
    setMessage('');
    try {
      const res = await api(`/bookings/${item.booking_id}/pay-online`, { method: 'POST' });
      setMessage(res.message);
      await loadBookings();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  function openEdit(item) {
    setEditing(item);
    setEditError('');
    setEditForm({
      event_date: item.event_date,
      event_time: item.event_time,
      guest_count: item.guest_count,
      venue: item.venue,
      contact_number: item.contact_number || '',
      special_requests: item.special_requests || '',
    });
  }

  async function saveEdit(e) {
    e.preventDefault();
    setSaving(true);
    setEditError('');
    try {
      await api(`/bookings/${editing.booking_id}`, { method: 'PATCH', body: JSON.stringify(editForm) });
      setMessage(`Booking #${editing.booking_id} updated.`);
      setEditing(null);
      await loadBookings();
    } catch (err) {
      setEditError(err.message);
    } finally {
      setSaving(false);
    }
  }

  const indexOfLastItem = currentPage * itemsPerPage;
  const indexOfFirstItem = indexOfLastItem - itemsPerPage;
  const currentItems = bookings.slice(indexOfFirstItem, indexOfLastItem);
  const totalPages = Math.ceil(bookings.length / itemsPerPage);

  return (
    <section className="shell section page-enter">
      <div className="my-bookings-header">
        <div>
          <span className="ce-eyebrow">YOUR EVENTS IN ONE PLACE</span>
          <h1 className="my-bookings-title">My <span className="ce-gold-italic">Bookings</span></h1>
        </div>
        <Link className="ce-btn ce-btn-outline" to="/#packages">Plan another event ↗</Link>
      </div>

      {params.has('created') && !message && <Alert type="success">Booking request submitted! Our team can now review it.</Alert>}
      <Alert type="success" onClose={() => setMessage('')}>{message}</Alert>
      <div ref={errorRef}>
        <Alert onClose={() => setError('')}>{error}</Alert>
      </div>

      {loading && !bookings.length && <Skeleton variant="cards" count={4} label="Loading bookings…" />}
      {!loading && !error && !bookings.length && <div className="empty">No bookings yet. <Link to="/">Explore catering packages</Link> to get started.</div>}

      <div className="booking-grid ui-stagger">
        {currentItems.map(item => {
          const editable = canEdit(item);
          const cancellable = canCancel(item);
          const lockedConfirmed = item.status === 'confirmed' && !cancellable;
          const lockedPending = item.status === 'pending' && daysUntil(item.event_date) < 1;
          return (
            <article className="booking-card" key={item.booking_id}>
              <div className="booking-top">
                <div>
                  <span className="ce-eyebrow">BOOKING #{item.booking_id}</span>
                  <h3>{item.package_name}</h3>
                </div>
                <span className={`status status-${item.status}`}>{prettyStatus(item.status)}</span>
              </div>

              <div className="booking-details">
                <div><small>Event date</small><strong>{item.event_date} · {item.event_time}</strong></div>
                <div><small>Guests</small><strong>{item.guest_count}</strong></div>
                <div><small>Venue</small><strong>{item.venue}</strong></div>
                <div><small>Contact number</small><strong>{item.contact_number || '—'}</strong></div>
                <div>
                  <small>Quoted total</small>
                  <strong>{peso(item.quoted_total)}</strong>
                  {item.payment_status === 'paid' && (
                    <span className="status status-completed booking-pay-tag">
                      PAID {item.payment_method ? `(${item.payment_method})` : ''}
                    </span>
                  )}
                  {item.payment_status === 'refunded' && <span className="status status-cancelled booking-pay-tag">REFUNDED</span>}
                </div>
              </div>

              {item.special_requests && <p className="booking-requests"><strong>Requests:</strong> {item.special_requests}</p>}

              {item.status === 'cancelled' && item.payment_status === 'paid' && (
                <p className="booking-note">Refund in progress. You will be notified once it is processed.</p>
              )}

              {(item.status === 'pending' || item.status === 'confirmed') && (
                <div className="booking-actions">
                  {lockedConfirmed && (
                    <p className="booking-note">
                      Within {cutoff} days of the event, changes go through our team.{' '}
                      <Link to="/feedback" className="ui-link">Report a booking problem →</Link>
                    </p>
                  )}
                  {lockedPending && (
                    <p className="booking-note">
                      Online edits close the day before the event.{' '}
                      <Link to="/feedback" className="ui-link">Report a booking problem →</Link>
                    </p>
                  )}
                  <div className="booking-buttons">
                    {editable && (
                      <button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={() => openEdit(item)} disabled={busy === item.booking_id}>
                        Edit details
                      </button>
                    )}
                    {item.payment_status !== 'paid' && (
                      <button type="button" className="ce-btn ce-btn-gold ce-btn-sm" onClick={() => payOnline(item)} disabled={busy === item.booking_id}>
                        {busy === item.booking_id ? 'Processing…' : 'Pay Online'}
                      </button>
                    )}
                    {cancellable && (
                      <button type="button" className="ce-btn ce-btn-outline ce-btn-sm booking-cancel-btn" onClick={() => cancelBooking(item)} disabled={busy === item.booking_id}>
                        {busy === item.booking_id ? 'Working…' : 'Cancel booking'}
                      </button>
                    )}
                  </div>
                </div>
              )}
            </article>
          );
        })}
      </div>

      {totalPages > 1 && (
        <div className="pagination">
          <button onClick={() => setCurrentPage(p => Math.max(p - 1, 1))} disabled={currentPage === 1}>Previous</button>
          {[...Array(totalPages)].map((_, i) => (
            <button key={i + 1} onClick={() => setCurrentPage(i + 1)} className={currentPage === i + 1 ? 'active' : ''}>
              {i + 1}
            </button>
          ))}
          <button onClick={() => setCurrentPage(p => Math.min(p + 1, totalPages))} disabled={currentPage === totalPages}>Next</button>
        </div>
      )}

      <Modal
        open={Boolean(editing)}
        title={editing ? `Edit booking #${editing.booking_id}` : ''}
        onClose={() => setEditing(null)}
        footer={
          <>
            <button type="button" className="ce-btn ce-btn-outline" onClick={() => setEditing(null)}>Cancel</button>
            <button type="submit" form="edit-booking-form" className="ce-btn ce-btn-gold" disabled={saving}>{saving ? 'Saving…' : 'Save changes'}</button>
          </>
        }
      >
        {editing && (
          <form id="edit-booking-form" onSubmit={saveEdit}>
            <Alert onClose={() => setEditError('')}>{editError}</Alert>
            <p className="ui-muted edit-note">{editing.package_name}. The quote is recalculated when you save.</p>
            <div className="admin-field-pair">
              <label>Event date
                <input
                  type="date"
                  required
                  min={dateChanged ? rules?.earliest_date : undefined}
                  max={rules?.latest_date}
                  aria-describedby={insideNotice ? 'edit-date-note' : undefined}
                  value={editForm.event_date}
                  onChange={e => setEditForm({ ...editForm, event_date: e.target.value })}
                />
                {insideNotice && (
                  <small id="edit-date-note" className="ui-muted">
                    Keeping this date is fine. A new date must be on or after {rules?.earliest_date ? formatDate(rules.earliest_date) : `${leadDays} days from today`}.
                  </small>
                )}
              </label>
              <label>Event time
                <input type="time" required min={rules?.earliest_time} max={rules?.latest_time} value={editForm.event_time} onChange={e => setEditForm({ ...editForm, event_time: e.target.value })} />
              </label>
            </div>
            <label>Number of guests
              <input type="number" required min={1} max={rules?.max_guests || 2000} value={editForm.guest_count} onChange={e => setEditForm({ ...editForm, guest_count: e.target.value })} />
            </label>
            <label>Venue
              <input required minLength={3} maxLength={255} value={editForm.venue} onChange={e => setEditForm({ ...editForm, venue: e.target.value })} />
            </label>
            <label>Contact number
              <input type="tel" required value={editForm.contact_number} placeholder="e.g. 09171234567" onChange={e => setEditForm({ ...editForm, contact_number: e.target.value })} />
            </label>
            <label>Special requests <span className="optional">(optional)</span>
              <textarea rows={3} maxLength={1000} value={editForm.special_requests} onChange={e => setEditForm({ ...editForm, special_requests: e.target.value })} />
            </label>
          </form>
        )}
      </Modal>
    </section>
  );
}

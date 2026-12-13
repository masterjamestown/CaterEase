import './AdminOverview.css';
import { useCallback, useEffect, useState } from 'react';
import { api, manilaToday, peso, prettyStatus } from '../api';
import { useConfirm } from '../components/ConfirmDialog';
import { useScrollIntoView } from '../components/useScrollIntoView';
import { Skeleton } from '../components/ui';
import { AddressText } from '../components/AddressFields';
import { BookingDishes } from '../components/PackageMenu';
import { HalalBadge } from '../components/PackageCard';

const statuses = ['pending', 'confirmed', 'in_preparation', 'completed', 'cancelled'];
const tabs = ['all', ...statuses];

// Must match StaffController::TRANSITIONS on the backend.
const transitions = {
  pending: ['confirmed', 'cancelled'],
  confirmed: ['pending', 'in_preparation', 'cancelled'],
  in_preparation: ['confirmed', 'completed', 'cancelled'],
  completed: [],
  cancelled: []
};

export default function Staff() {
  const confirm = useConfirm();
  const [bookings, setBookings] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const errorRef = useScrollIntoView(error);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(null);
  const [searchQuery, setSearchQuery] = useState('');
  const [activeTab, setActiveTab] = useState('all');

  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 6;

  const load = useCallback(async () => {
    try {
      setBookings(await api('/staff/bookings'));
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    setCurrentPage(1);
  }, [searchQuery, activeTab]);

  async function update(id, status) {
    if (!(await confirm({ title: `Mark booking #${id} as ${prettyStatus(status)}?`, message: 'The customer will be notified of this change.', confirmLabel: 'Update status', tone: status === 'cancelled' ? 'danger' : 'default' }))) return;
    setBusy(id);
    setError('');
    setMessage('');
    try {
      await api(`/staff/bookings/${id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) });
      setMessage(`Booking #${id} updated.`);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  async function payBooking(id) {
    if (!(await confirm({ title: 'Record cash payment?', message: `Mark booking #${id} as paid in cash. The customer will be notified.`, confirmLabel: 'Record payment' }))) return;
    setBusy(id);
    setError('');
    setMessage('');
    try {
      await api(`/staff/bookings/${id}/pay`, { method: 'POST' });
      setMessage(`Cash payment recorded for booking #${id}.`);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  async function refundBooking(id) {
    if (!(await confirm({ title: 'Refund this payment?', message: `Mark the payment for booking #${id} as refunded. The customer will be notified.`, confirmLabel: 'Refund payment', tone: 'danger' }))) return;
    setBusy(id);
    setError('');
    setMessage('');
    try {
      await api(`/staff/bookings/${id}/refund`, { method: 'POST' });
      setMessage(`Payment refunded for booking #${id}.`);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  const filteredBookings = bookings.filter(item => {
    const matchesTab = activeTab === 'all' || item.status === activeTab;
    const query = searchQuery.toLowerCase();
    const matchesSearch = 
      item.full_name.toLowerCase().includes(query) ||
      item.email.toLowerCase().includes(query) ||
      item.package_name.toLowerCase().includes(query) ||
      String(item.booking_id).includes(query) ||
      (item.contact_number || '').includes(query) ||
      (item.full_address || item.venue || '').toLowerCase().includes(query);
      
    return matchesTab && matchesSearch;
  });

  const totalPages = Math.max(1, Math.ceil(filteredBookings.length / itemsPerPage));
  const safePage = Math.min(currentPage, totalPages);
  const indexOfLastItem = safePage * itemsPerPage;
  const indexOfFirstItem = indexOfLastItem - itemsPerPage;
  const currentItems = filteredBookings.slice(indexOfFirstItem, indexOfLastItem);

  return (
    <section className="staff-page-wrapper">
      <div className="staff-header">
        <div>
          <span className="ce-eyebrow">OPERATIONS CENTER</span>
          <h1 className="staff-title">Manage <span className="ce-gold-italic">Bookings</span></h1>
        </div>
        <p className="staff-subtitle">Review customer event requests and update their status.</p>
      </div>

      {message && <div className="ce-alert-success" style={{ marginBottom: '20px' }}>{message}</div>}
      {error && <div ref={errorRef} className="auth-status-banner" style={{ borderLeftColor: 'var(--danger)', backgroundColor: 'var(--danger-tint)', color: 'var(--danger)', marginBottom: '20px' }} role="alert">{error}</div>}

      <div className="ui-toolbar-card">
        <div className="ui-toolbar-search">
          <span aria-hidden="true">🔍</span>
          <input
            type="search"
            aria-label="Search bookings"
            placeholder="Search by customer, email, phone, package, barangay, or ID..."
            value={searchQuery}
            onChange={e => setSearchQuery(e.target.value)}
          />
        </div>
        <div className="ui-toolbar-row">
          <div className="ui-toolbar-pills" role="group" aria-label="Filter by status">
            {tabs.map(tab => {
              const count = tab === 'all' ? bookings.length : bookings.filter(b => b.status === tab).length;
              return (
                <button
                  key={tab}
                  type="button"
                  className={activeTab === tab ? 'is-active' : ''}
                  aria-pressed={activeTab === tab}
                  onClick={() => setActiveTab(tab)}
                >
                  {tab === 'all' ? 'All bookings' : prettyStatus(tab)}
                  <span className="ui-toolbar-count">{count}</span>
                </button>
              );
            })}
          </div>
          <span className="ui-toolbar-result">
            Showing {filteredBookings.length} of {bookings.length}
          </span>
        </div>
      </div>

      {loading && <Skeleton variant="cards" count={4} label="Loading booking requests…" />}
      {!loading && !error && !bookings.length && <div className="empty">No customer requests have arrived yet.</div>}
      {!loading && !error && bookings.length > 0 && filteredBookings.length === 0 && (
        <div className="empty">No bookings match your current filter.</div>
      )}

      <div className="staff-grid ui-stagger">
        {currentItems.map(item => (
          <article className="staff-booking-card ui-lift" key={item.booking_id}>
            <div className="staff-card-header">
              <div>
                <span className="ce-eyebrow">BOOKING #{item.booking_id}</span>
                <h3 className="staff-package-name">{item.package_name}{item.package_is_halal && <> <HalalBadge inline /></>}</h3>
              </div>
              <span className={`status status-${item.status}`}>{prettyStatus(item.status)}</span>
            </div>

            <div className="staff-card-details">
              <div className="staff-detail-group">
                <span className="staff-detail-label">Customer</span>
                <strong className="staff-detail-value">{item.full_name}</strong>
                <span className="staff-detail-sub">{item.email}</span>
                {item.contact_number ? (
                  <a className="staff-detail-sub staff-contact" href={`tel:${item.contact_number.replace(/[^\d+]/g, '')}`}>
                    {item.contact_number}
                  </a>
                ) : (
                  <span className="staff-detail-sub ui-muted">No contact number on file</span>
                )}
              </div>
              <div className="staff-detail-group">
                <span className="staff-detail-label">Event Date</span>
                <strong className="staff-detail-value">{item.event_date} · {item.event_time}</strong>
              </div>
              <div className="staff-detail-group">
                <span className="staff-detail-label">Guests</span>
                <strong className="staff-detail-value">{item.guest_count}</strong>
              </div>
              <div className="staff-detail-group" style={{ gridColumn: '1 / -1' }}>
                <span className="staff-detail-label">Event address</span>
                <strong className="staff-detail-value"><AddressText booking={item} /></strong>
              </div>
              {item.dishes?.length > 0 && (
                <div className="staff-detail-group" style={{ gridColumn: '1 / -1' }}>
                  <span className="staff-detail-label">Menu</span>
                  <div className="staff-detail-value"><BookingDishes dishes={item.dishes} /></div>
                </div>
              )}
              <div className="staff-detail-group" style={{ gridColumn: '1 / -1' }}>
                <span className="staff-detail-label">Total Estimate</span>
                <strong className="staff-detail-value staff-price">{peso(item.quoted_total)}</strong>
              </div>
            </div>

            {item.special_requests && (
              <div className="staff-requests">
                <strong>Requests:</strong> {item.special_requests}
              </div>
            )}

            <div className="staff-card-actions">
              <div className="staff-status-control">
                <label>Change status</label>
                <select
                  value={item.status}
                  disabled={busy === item.booking_id || !transitions[item.status]?.length}
                  onChange={event => update(item.booking_id, event.target.value)}
                  className="staff-select"
                >
                  {statuses.map(status => (
                    <option
                      value={status}
                      key={status}
                      disabled={
                        status !== item.status && (
                          !transitions[item.status]?.includes(status)
                          // Matches the server: completed only on or after the event day.
                          || (status === 'completed' && String(item.event_date).slice(0, 10) > manilaToday())
                        )
                      }
                    >
                      {prettyStatus(status)}
                    </option>
                  ))}
                </select>
                {item.status === 'in_preparation' && String(item.event_date).slice(0, 10) > manilaToday() && (
                  <small className="ui-muted">Can be marked completed from the event day.</small>
                )}
              </div>

              <div className="staff-payment-control">
                <label>Payment</label>
                {item.payment_status === 'paid' ? (
                  <div style={{ display: 'flex', gap: '8px', alignItems: 'center' }}>
                    <span className="status status-completed">
                      PAID {item.payment_method ? `(${item.payment_method})` : ''}
                    </span>
                    {item.status === 'cancelled' && (
                      <button className="ce-btn ce-btn-outline" style={{ padding: '6px 12px', fontSize: '0.75rem' }} onClick={() => refundBooking(item.booking_id)} disabled={busy === item.booking_id}>
                        Refund
                      </button>
                    )}
                  </div>
                ) : item.payment_status === 'refunded' ? (
                  <span className="status status-cancelled">REFUNDED</span>
                ) : item.status === 'cancelled' ? (
                  <span className="status status-pending" style={{ background: 'var(--surface-subtle)', color: 'var(--text-muted)' }}>UNPAID</span>
                ) : (
                  <button
                    className="ce-btn ce-btn-gold"
                    style={{ padding: '8px 16px', fontSize: '0.8rem' }}
                    onClick={() => payBooking(item.booking_id)}
                    disabled={busy === item.booking_id}
                  >
                    {busy === item.booking_id ? 'Saving...' : 'Mark as Paid'}
                  </button>
                )}
              </div>
            </div>
          </article>
        ))}
      </div>

      {totalPages > 1 && (
        <div className="pagination">
          <button onClick={() => setCurrentPage(Math.max(safePage - 1, 1))} disabled={safePage === 1}>Previous</button>
          {[...Array(totalPages)].map((_, i) => (
            <button key={i + 1} onClick={() => setCurrentPage(i + 1)} className={safePage === i + 1 ? 'active' : ''}>
              {i + 1}
            </button>
          ))}
          <button onClick={() => setCurrentPage(Math.min(safePage + 1, totalPages))} disabled={safePage === totalPages}>Next</button>
        </div>
      )}
    </section>
  );
}
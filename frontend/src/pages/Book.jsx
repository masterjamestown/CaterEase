import { useEffect, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { api, formatDateTime, guestLabel, guestRange, peso } from '../api';
import { Alert, Skeleton } from '../components/ui';
import { useConfirm } from '../components/ConfirmDialog';
import { useScrollIntoView } from '../components/useScrollIntoView';
import { DishPicker, hasChoices, missingPicks } from '../components/PackageMenu';
import PackageMenu from '../components/PackageMenu';
import AddressFields from '../components/AddressFields';

export default function Book() {
  const [params] = useSearchParams();
  const [packages, setPackages] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const errorRef = useScrollIntoView(error);
  const [saving, setSaving] = useState(false);
  const [form, setForm] = useState({
    package_id: params.get('package') || '',
    event_date: '',
    event_time: '12:00',
    guest_count: '',
    venue: '',
    barangay_id: '',
    street_address: '',
    landmark: '',
    dish_choices: [],
    contact_number: '',
    special_requests: ''
  });
  const navigate = useNavigate();

  const [allowance, setAllowance] = useState(null);
  const [rules, setRules] = useState(null);
  const confirm = useConfirm();
  const [standing, setStanding] = useState(null);

  const loadAllowance = () =>
    api('/bookings/allowance')
      .then(d => { setAllowance(d.allowance); setStanding(d.standing); })
      .catch(() => {});

  useEffect(() => {
    api('/packages')
      .then(setPackages)
      .catch(err => setError(err.message))
      .finally(() => setLoading(false));
    loadAllowance();
    api('/bookings/rules').then(setRules).catch(() => {});
  }, []);

  const restriction = standing?.restriction;
  const limitReached = allowance && allowance.remaining <= 0;
  const blocked = Boolean(restriction) || limitReached;

  const selected = packages.find(
    p => String(p.package_id) === String(form.package_id)
  );

  let isWeekend = false;
  if (form.event_date) {
    // Parse as a local date; "YYYY-MM-DD" alone is parsed as UTC midnight,
    // which can land on the previous day in timezones west of UTC.
    const day = new Date(`${form.event_date}T00:00:00`).getDay();
    isWeekend = day === 0 || day === 6;
  }

  const baseEstimate =
    selected && Number(form.guest_count) >= selected.minimum_guests
      ? Number(selected.price_per_guest) * Number(form.guest_count)
      : null;

  const surchargeAmount = baseEstimate !== null && isWeekend ? baseEstimate * 0.15 : 0;
  const estimated = baseEstimate !== null ? baseEstimate + surchargeAmount : null;

  async function submit(event) {
    event.preventDefault();
    if (saving || blocked) return;
    const missing = missingPicks(selected?.menu_items, selected?.course_choices, form.dish_choices);
    if (missing) {
      setError(missing);
      return;
    }
    const ok = await confirm({
      title: 'Submit this booking request?',
      message: `${selected?.name || 'Package'} for ${guestLabel(form.guest_count)} on ${form.event_date} at ${form.event_time}. Our team will review it before confirming.`,
      confirmLabel: 'Submit request',
    });
    if (!ok) return;

    setError('');
    setSaving(true);
    try {
      await api('/bookings', { method: 'POST', body: JSON.stringify(form) });
      navigate('/my-bookings?created=1');
    } catch (err) {
      setError(err.message);
      loadAllowance();
      setSaving(false);
    }
  }

  return (
    <section className="shell section narrow-section">
      <Link to="/packages" className="back-link">← Back to packages</Link>

      <div className="page-heading">
        <span className="ce-eyebrow">LET'S MAKE IT HAPPEN</span>
        <h1 className="admin-title">
          Book your <span className="ce-gold-italic">celebration.</span>
        </h1>
        <p className="muted" style={{ marginTop: '10px' }}>
          Tell us about your event. We'll review your request before confirming.
        </p>
      </div>

      {allowance && (
        <div className={`allowance-card ${limitReached ? 'is-empty' : ''}`} role="status">
          <div className="allowance-meter" aria-hidden="true">
            {Array.from({ length: allowance.limit }).map((_, i) => (
              <span key={i} className={i < allowance.used ? 'is-used' : ''} />
            ))}
          </div>
          <div>
            <strong>
              {limitReached
                ? 'Daily booking limit reached'
                : `${allowance.remaining} of ${allowance.limit} bookings left today`}
            </strong>
            <small>
              Resets at midnight Philippine time ({formatDateTime(allowance.resets_at)}). Cancelled bookings still count toward today's limit.
              {allowance.per_date > 1 && ` Your account may book up to ${allowance.per_date} caterings on the same date.`}
            </small>
          </div>
        </div>
      )}

      {restriction && (
        <Alert type="warning">
          {restriction.action === 'suspension'
            ? 'Your account is suspended.'
            : restriction.expires_at
              ? `Your account is restricted from new bookings until ${formatDateTime(restriction.expires_at)}.`
              : 'Your account is restricted from new bookings until an administrator reviews it.'}{' '}
          <Link to="/account" className="ui-link">See details or appeal →</Link>
        </Alert>
      )}

      <div className="form-card book-card" style={{ marginTop: '30px' }}>
        {loading ? (
          <Skeleton variant="lines" count={5} label="Loading packages…" />
        ) : (
          <form className="form-stack" onSubmit={submit}>
            {error && (
              <div
                ref={errorRef}
                className="auth-status-banner"
                style={{
                  borderLeftColor: 'var(--danger)',
                  backgroundColor: 'var(--danger-tint)',
                  color: 'var(--danger)',
                  marginBottom: '10px'
                }}
                role="alert"
              >
                {error}
              </div>
            )}

            <label>
              Catering package
              <select
                required
                value={form.package_id}
                onChange={e =>
                  setForm({ ...form, package_id: e.target.value, guest_count: '', dish_choices: [] })
                }
              >
                <option value="">Select a package</option>
                {packages.map(p => (
                  <option value={p.package_id} key={p.package_id}>
                    {p.name} — {peso(p.price_per_guest)}/guest
                  </option>
                ))}
              </select>
            </label>

            {selected && (
              <div className="book-menu-panel" aria-live="polite">
                {hasChoices(selected.menu_items, selected.course_choices) ? (
                  <>
                    <span>Choose your dishes</span>
                    <DishPicker
                      items={selected.menu_items}
                      choices={selected.course_choices}
                      value={form.dish_choices}
                      onChange={dish_choices => setForm(f => ({ ...f, dish_choices }))}
                    />
                  </>
                ) : (
                  <>
                    <span>Included in {selected.name}</span>
                    <PackageMenu items={selected.menu_items} compact />
                  </>
                )}
              </div>
            )}

            <div className="field-pair">
              <label>
                Event date
                <input
                  required
                  type="date"
                  min={rules?.earliest_date || new Date().toLocaleDateString('en-CA')}
                  max={rules?.latest_date}
                  value={form.event_date}
                  onChange={e => setForm({ ...form, event_date: e.target.value })}
                />
              </label>
              <label>
                Event time
                <input
                  required
                  type="time"
                  min={rules?.earliest_time}
                  max={rules?.latest_time}
                  value={form.event_time}
                  onChange={e => setForm({ ...form, event_time: e.target.value })}
                />
              </label>
            </div>

            <label>
              Number of guests
              <input
                required
                type="number"
                min={selected?.minimum_guests || 1}
                max={selected?.maximum_guests || rules?.max_guests || 2000}
                value={form.guest_count}
                onChange={e => setForm({ ...form, guest_count: e.target.value })}
                placeholder={
                  selected
                    ? guestRange(selected.minimum_guests, selected.maximum_guests || rules?.max_guests || 2000)
                    : 'Select a package first'
                }
              />
            </label>

            <AddressFields
              value={form}
              onChange={patch => setForm(f => ({ ...f, ...patch }))}
            />

            <label>
              Contact number
              <input
                required
                minLength={7}
                maxLength={20}
                type="tel"
                value={form.contact_number}
                onChange={e => setForm({ ...form, contact_number: e.target.value })}
                placeholder="e.g. 09171234567"
                pattern="^(\+?63|0)[ \-]?9[0-9 \-]{9,13}$"
                title="Philippine mobile number, for example 09171234567"
              />
            </label>

            <label>
              Special requests <span className="optional">(optional)</span>
              <textarea
                rows={4}
                maxLength={1000}
                value={form.special_requests}
                onChange={e => setForm({ ...form, special_requests: e.target.value })}
                placeholder="Allergies, setup preferences, or other details"
              />
            </label>

            <div className="estimate">
              <div style={{ display: 'flex', flexDirection: 'column', gap: '4px' }}>
                <span>Estimated package cost</span>
                {baseEstimate !== null ? (
                  <>
                    <small style={{ color: 'var(--text-body)', fontSize: '0.8rem' }}>
                      Base cost: {peso(baseEstimate)}
                    </small>
                    {isWeekend && (
                      <small style={{ color: 'var(--warm-gold-deep)', fontWeight: 'bold', fontSize: '0.8rem' }}>
                        ⚠️ Weekend surcharge (15%): +{peso(surchargeAmount)}
                      </small>
                    )}
                  </>
                ) : (
                  <small>Based on package rate × guest count</small>
                )}
              </div>
              <strong>{estimated === null ? '—' : peso(estimated)}</strong>
            </div>

            <button
              className="ce-btn ce-btn-gold ce-btn-full"
              type="submit"
              disabled={saving || !packages.length || blocked}
            >
              {saving ? 'Submitting...' : blocked ? 'Booking unavailable right now' : 'Submit booking request ↗'}
            </button>

            <p className="fine-print">
              Submitting a request does not confirm the date or process any payment.
              {rules && (
                <>
                  {' '}Bookings need at least {rules.lead_days} days' notice and events start between {rules.earliest_time} and {rules.latest_time}.
                  {' '}Pending, unpaid requests can be edited until the day before the event (date changes need {rules.lead_days} days' notice) and cancelled any time up to the event day. Confirmed bookings can be cancelled online up to {rules.cancellation_cutoff_days} days before the event.
                </>
              )}
            </p>
          </form>
        )}
      </div>
    </section>
  );
}
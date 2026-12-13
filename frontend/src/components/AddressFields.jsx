import { useEffect, useState } from 'react';
import { api } from '../api';

// The barangay list never changes while the app is open, so it is fetched once.
let cached = null;
function loadServiceArea() {
  if (!cached) {
    cached = api('/barangays').catch(err => {
      cached = null;
      throw err;
    });
  }
  return cached;
}

/**
 * Event address inside the service area (Zamboanga City): venue name,
 * barangay (dropdown), house/building and street, and an optional landmark.
 * `value` holds venue, barangay_id, street_address and landmark; `onChange`
 * receives the changed fields only.
 */
export default function AddressFields({ value, onChange, legacyVenue = false }) {
  const [area, setArea] = useState(null);
  const [loadError, setLoadError] = useState('');

  useEffect(() => {
    let active = true;
    loadServiceArea()
      .then(data => active && setArea(data))
      .catch(() => active && setLoadError('Could not load the barangay list. Please refresh the page.'));
    return () => { active = false; };
  }, []);

  const city = area?.service_area?.city || 'Zamboanga City';

  return (
    <fieldset className="address-fields">
      <legend>Event address</legend>
      <p className="address-area">
        We cater events within <strong>{city}</strong>.
      </p>

      <label>
        Venue name
        <input
          required
          minLength={3}
          maxLength={255}
          value={value.venue}
          onChange={e => onChange({ venue: e.target.value })}
          placeholder="e.g. Garden Pavilion"
          autoComplete="off"
        />
        {legacyVenue && (
          <small className="address-hint">
            This booking was made before addresses had separate fields. Please move the street and barangay into the fields below.
          </small>
        )}
      </label>

      <div className="field-pair">
        <label>
          Barangay
          <select
            required
            value={value.barangay_id ?? ''}
            onChange={e => onChange({ barangay_id: e.target.value })}
            disabled={!area}
          >
            <option value="">{area ? 'Select barangay' : loadError ? 'Unavailable' : 'Loading…'}</option>
            {area?.barangays.map(b => (
              <option key={b.barangay_id} value={b.barangay_id}>{b.name}</option>
            ))}
          </select>
        </label>
        <label>
          City
          <input value={city} readOnly tabIndex={-1} className="address-city" aria-readonly="true" />
        </label>
      </div>
      {loadError && <small className="address-hint address-hint--error">{loadError}</small>}

      <label>
        House / building no. and street
        <input
          required
          minLength={3}
          maxLength={255}
          value={value.street_address ?? ''}
          onChange={e => onChange({ street_address: e.target.value })}
          placeholder="e.g. 45 Mayor Jaldon Street"
          autoComplete="street-address"
        />
      </label>

      <label>
        Landmark <span className="optional">(optional)</span>
        <input
          maxLength={255}
          value={value.landmark ?? ''}
          onChange={e => onChange({ landmark: e.target.value })}
          placeholder="e.g. Across Tetuan Church"
        />
      </label>
    </fieldset>
  );
}

/** One-line address for display: the composed full address, plus the landmark. */
export function AddressText({ booking }) {
  const address = booking.full_address || booking.venue;
  return (
    <>
      {address}
      {booking.landmark && <span className="address-landmark">Landmark: {booking.landmark}</span>}
    </>
  );
}

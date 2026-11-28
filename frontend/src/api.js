const BASE_URL = '/api';

export const SESSION_EXPIRED = 'ce:session-expired';

export async function api(path, options = {}) {
  const token = sessionStorage.getItem('caterease_token');
  let response;

  try {
    response = await fetch(`${BASE_URL}${path}`, {
      ...options,
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...options.headers
      }
    });
  } catch {
    throw new Error(
      'Cannot connect to the backend. Check that Laravel is running on http://127.0.0.1:8000.'
    );
  }

  const data = await response.json().catch(() => ({}));

  // A rejected token (expired after 24h, revoked by a password reset or
  // suspension) ends the session; the login request itself is excluded.
  if (response.status === 401 && token && !path.startsWith('/auth/login')) {
    sessionStorage.removeItem('caterease_token');
    window.dispatchEvent(new Event(SESSION_EXPIRED));
  }

  if (!response.ok) {
    // Our endpoints send { error }. Laravel's own replies (rate limit, server
    // error) only send { message }, so give the rate limit a friendlier text.
    const fallback = response.status === 429
      ? 'Too many requests. Please wait a minute and try again.'
      : data.message || `Request failed (${response.status}).`;
    const error = new Error(data.error || fallback);
    error.status = response.status;
    error.data = data;
    throw error;
  }
  return data;
}

const MANILA = 'Asia/Manila';

export const formatDateTime = value =>
  value
    ? new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: MANILA }).format(new Date(value))
    : '—';

export const formatDate = value =>
  value ? new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone: MANILA }).format(new Date(value)) : '—';

export const manilaToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: MANILA }).format(new Date());

export const peso = value =>
  new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP'
  }).format(Number(value) || 0);

/** "1 guest", "2 guests", "1,200 guests". */
export const guestLabel = count => {
  const n = Number(count) || 0;
  return `${n.toLocaleString('en-PH')} ${n === 1 ? 'guest' : 'guests'}`;
};

/** "30–120 guests", or a single count when both ends match. */
export const guestRange = (min, max) =>
  max && Number(max) !== Number(min)
    ? `${Number(min).toLocaleString('en-PH')}–${Number(max).toLocaleString('en-PH')} guests`
    : guestLabel(min);

export const prettyStatus = status =>
  String(status || '')
    .replace(/_/g, ' ')
    .replace(/\b\w/g, letter => letter.toUpperCase());
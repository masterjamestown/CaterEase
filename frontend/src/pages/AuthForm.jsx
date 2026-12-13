import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../AuthContext';
import { Modal } from '../components/ui';

// Follow ?next= only when it resolves to this site. A plain prefix check is not
// enough: browsers read "//host" and "/\host" as a different site.
function sameSitePath(next) {
  if (!next || !next.startsWith('/')) return null;
  try {
    const url = new URL(next, window.location.origin);
    return url.origin === window.location.origin ? url.pathname + url.search + url.hash : null;
  } catch {
    return null;
  }
}

const SHOWCASE_SLIDES = [
  {
    url: 'https://images.unsplash.com/photo-1555244162-803834f70033?auto=format&fit=crop&w=1200&q=80',
    alt: 'Artisanal catering spread with gourmet dishes',
  },
  {
    url: 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=1200&q=80',
    alt: 'Freshly plated seasonal salad and citrus',
  },
  {
    url: 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?auto=format&fit=crop&w=1200&q=80',
    alt: 'Curated banquet table for special celebrations',
  },
];

const SLIDE_INTERVAL_MS = 5000;

// Shown on the photo hero (phones and tablets) and the perks strip under the form.
const PERKS = [
  { icon: 'menu', title: 'Curated packages', text: 'Menus for intimate dinners up to grand banquets.' },
  { icon: 'calendar', title: 'Book in minutes', text: 'Pick a package, a date and your guest count online.' },
  { icon: 'bell', title: 'Stay in the loop', text: 'Follow every booking update from your account.' },
];

const ICON_PATHS = {
  mail: <><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></>,
  lock: <><rect x="4" y="11" width="16" height="10" rx="2" /><path d="M8 11V7a4 4 0 0 1 8 0v4" /></>,
  user: <><circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" /></>,
  tag: <><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z" /><circle cx="7.5" cy="7.5" r="1.5" /></>,
  menu: <><path d="M4 18h16" /><path d="M6 18a6 6 0 0 1 12 0" /><path d="M12 8v4" /><path d="M10 8h4" /></>,
  calendar: <><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M16 3v4M8 3v4M3 10h18" /><path d="m9 15 2 2 4-4" /></>,
  bell: <><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" /><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" /></>,
  person: <><circle cx="12" cy="7.6" r="4.1" fill="currentColor" stroke="none" /><path d="M3.6 21c0-4.5 3.8-7.6 8.4-7.6s8.4 3.1 8.4 7.6z" fill="currentColor" stroke="none" /></>,
  personAdd: <><circle cx="10" cy="7.6" r="4.1" fill="currentColor" stroke="none" /><path d="M1.8 21c0-4.5 3.7-7.6 8.2-7.6s8.2 3.1 8.2 7.6z" fill="currentColor" stroke="none" /><path d="M19.5 4.5v6M16.5 7.5h6" strokeWidth="2.2" /></>,
  sparkle: <path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z" />,
};

function Icon({ name, size = 18 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      {ICON_PATHS[name]}
    </svg>
  );
}

function SlideStack({ activeSlide, className }) {
  return SHOWCASE_SLIDES.map((slide, index) => (
    <img
      key={slide.url}
      src={slide.url}
      alt={index === activeSlide ? slide.alt : ''}
      aria-hidden={index !== activeSlide}
      className={`${className} ${index === activeSlide ? 'is-active' : ''}`}
      loading={index === 0 ? 'eager' : 'lazy'}
    />
  ));
}

export default function AuthForm({ mode }) {
  const register = mode === 'register';
  const location = useLocation();
  const registeredState = !register && location.state?.registered ? location.state : null;
  const expired = !register && Boolean(location.state?.expired);
  const [showForgot, setShowForgot] = useState(false);

  const [form, setForm] = useState({
    first_name: '',
    last_name: '',
    middle_initial: '',
    suffix: '',
    email: registeredState?.email || '',
    password: '',
    confirm_password: ''
  });
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);
  const [activeSlide, setActiveSlide] = useState(0);
  const [error, setError] = useState('');
  const [errorKey, setErrorKey] = useState(0);
  const [success, setSuccess] = useState(registeredState ? 'Your account was created. Log in with your new email and password.' : '');
  const [saving, setSaving] = useState(false);
  const redirectTimer = useRef(null);

  const { login } = useAuth();
  const navigate = useNavigate();
  const [params] = useSearchParams();

  useEffect(() => () => clearTimeout(redirectTimer.current), []);

  // Rotate the food photos, unless the visitor asked for reduced motion.
  useEffect(() => {
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return undefined;
    const timer = setInterval(() => setActiveSlide(s => (s + 1) % SHOWCASE_SLIDES.length), SLIDE_INTERVAL_MS);
    return () => clearInterval(timer);
  }, [activeSlide]);

  useEffect(() => {
    setError('');
    if (!registeredState) setSuccess('');
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [mode]);

  function fail(message) {
    setError(message);
    setErrorKey(k => k + 1);
  }

  async function handleSubmit(e) {
    e.preventDefault();
    setError('');
    if (register) setSuccess('');

    if (register && form.password !== form.confirm_password) {
      return fail('Passwords do not match.');
    }

    setSaving(true);
    try {
      const endpoint = register ? '/auth/register' : '/auth/login';
      
      let payload = { email: form.email, password: form.password };
      
      if (register) {
        const combinedName = [form.first_name, form.middle_initial, form.last_name, form.suffix]
          .map(s => s.trim())
          .filter(Boolean)
          .join(' ');
          
        payload = { 
          full_name: combinedName, 
          email: form.email, 
          password: form.password 
        };
      }

      const data = await api(endpoint, {
        method: 'POST',
        body: JSON.stringify(payload)
      });

      if (register) {
        // The account exists but the customer is not signed in; send them to log in.
        const email = form.email;
        setSuccess(data.message || 'Account created successfully. Redirecting you to the login page…');
        setForm(f => ({ ...f, password: '', confirm_password: '' }));
        redirectTimer.current = setTimeout(() => {
          navigate('/login', { replace: true, state: { registered: true, email } });
        }, 1600);
        return;
      }

      login(data);
      const next = params.get('next');
      const safeNext = sameSitePath(next);

      navigate(safeNext || (data.user.role === 'customer' ? '/' : data.user.role === 'admin' ? '/admin/overview' : '/staff/overview'), { replace: true });

    } catch (err) {
      fail(err.message);
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className={`auth-split-page ${register ? 'is-register' : 'is-login'}`}>
      {/* Photo hero: shown on phones and tablets, where the side photo panel is hidden. */}
      <section className="auth-mobile-hero">
        <SlideStack activeSlide={activeSlide} className="auth-mobile-hero-image" />
        <div className="auth-mobile-hero-shade" />
        <div className="auth-mobile-hero-content">
          <span className="auth-eyebrow">
            {register ? 'Your next celebration starts here' : 'Good to see you again'}
          </span>
          <p className="auth-mobile-hero-title">
            {register ? <>Plan a feast your guests <em>will remember.</em></> : <>Let's plan something <em>delicious.</em></>}
          </p>
          <ul className="auth-mobile-hero-chips">
            {PERKS.map(perk => (
              <li key={perk.title}><Icon name={perk.icon} size={14} />{perk.title}</li>
            ))}
          </ul>
        </div>
      </section>

      <div className="auth-left-pane">
        <div className="auth-card">
          <div className="auth-header">
            <span className="auth-card-badge" aria-hidden="true">
              <Icon name={register ? 'personAdd' : 'person'} size={28} />
            </span>
            <h1 className="auth-title">{register ? 'Create an account' : 'Welcome Back!'}</h1>
            <p className="auth-subtitle">
              {register
                ? 'Join CaterEase to book packages and track every detail of your event.'
                : 'Log in to book your event and check on your reservations.'}
            </p>
          </div>

          {expired && !error && !success && (
            <div className="auth-status-banner auth-status-warning ui-pop" role="status">
              Your session has ended. Please log in again to continue where you left off.
            </div>
          )}

          {success && (
            <div className="auth-status-banner auth-status-success ui-pop" role="status">
              {success}
            </div>
          )}

          {error && (
            <div key={errorKey} className="auth-status-banner auth-status-error ui-shake" role="alert">
              {error}
            </div>
          )}

          <form onSubmit={handleSubmit} className="auth-form">
            {register && (
              <>
                <div className="field-pair">
                  <div className="auth-input-group">
                    <span className="auth-input-icon"><Icon name="user" /></span>
                    <input
                      type="text"
                      required
                      placeholder="First Name"
                      aria-label="First Name"
                      autoComplete="given-name"
                      value={form.first_name}
                      onChange={(e) => setForm({ ...form, first_name: e.target.value })}
                      className="auth-pill-input auth-pill-input--icon"
                    />
                  </div>
                  <div className="auth-input-group">
                    <span className="auth-input-icon"><Icon name="user" /></span>
                    <input
                      type="text"
                      required
                      placeholder="Last Name"
                      aria-label="Last Name"
                      autoComplete="family-name"
                      value={form.last_name}
                      onChange={(e) => setForm({ ...form, last_name: e.target.value })}
                      className="auth-pill-input auth-pill-input--icon"
                    />
                  </div>
                </div>
                <div className="field-pair field-pair--compact">
                  <div className="auth-input-group">
                    <span className="auth-input-icon"><Icon name="tag" /></span>
                    <input
                      type="text"
                      placeholder="M.I."
                      aria-label="Middle initial (optional)"
                      autoComplete="additional-name"
                      maxLength="2"
                      value={form.middle_initial}
                      onChange={(e) => setForm({ ...form, middle_initial: e.target.value })}
                      className="auth-pill-input auth-pill-input--icon"
                    />
                  </div>
                  <div className="auth-input-group">
                    <span className="auth-input-icon"><Icon name="tag" /></span>
                    <input
                      type="text"
                      placeholder="Suffix"
                      aria-label="Suffix (optional)"
                      autoComplete="honorific-suffix"
                      maxLength="10"
                      value={form.suffix}
                      onChange={(e) => setForm({ ...form, suffix: e.target.value })}
                      className="auth-pill-input auth-pill-input--icon"
                    />
                  </div>
                </div>
                <p className="auth-field-hint">Middle initial and suffix are optional.</p>
              </>
            )}
            
            <div className="auth-input-group">
              <span className="auth-input-icon"><Icon name="mail" /></span>
              <input
                type="email"
                required
                placeholder="Email"
                aria-label="Email"
                autoComplete="email"
                value={form.email}
                onChange={(e) => setForm({ ...form, email: e.target.value })}
                className="auth-pill-input auth-pill-input--icon"
              />
            </div>

            <div className="auth-input-group">
              <span className="auth-input-icon"><Icon name="lock" /></span>
              <input
                type={showPassword ? 'text' : 'password'}
                required
                placeholder="Password"
                aria-label="Password"
                autoComplete={register ? 'new-password' : 'current-password'}
                value={form.password}
                onChange={(e) => setForm({ ...form, password: e.target.value })}
                className="auth-pill-input auth-pill-input--icon auth-pill-input--password"
              />
              <button
                type="button"
                className="auth-eye-toggle"
                aria-label={showPassword ? 'Hide password' : 'Show password'}
                onClick={() => setShowPassword((prev) => !prev)}
              >
                {showPassword ? (
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94" />
                    <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" />
                    <line x1="1" y1="1" x2="23" y2="23" />
                  </svg>
                ) : (
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                    <circle cx="12" cy="12" r="3" />
                  </svg>
                )}
              </button>
            </div>

            {register && (
              <p className={`auth-field-hint ${form.password.length >= 8 ? 'is-met' : ''}`}>
                <span aria-hidden="true">{form.password.length >= 8 ? '✓' : '•'}</span> At least 8 characters
              </p>
            )}

            {register && (
              <div className="auth-input-group">
                <span className="auth-input-icon"><Icon name="lock" /></span>
                <input
                  type={showConfirmPassword ? 'text' : 'password'}
                  required
                  placeholder="Confirm Password"
                  aria-label="Confirm Password"
                  autoComplete="new-password"
                  value={form.confirm_password}
                  onChange={(e) => setForm({ ...form, confirm_password: e.target.value })}
                  className="auth-pill-input auth-pill-input--icon auth-pill-input--password"
                />
                <button
                  type="button"
                  className="auth-eye-toggle"
                  aria-label={showConfirmPassword ? 'Hide password' : 'Show password'}
                  onClick={() => setShowConfirmPassword((prev) => !prev)}
                >
                  {showConfirmPassword ? (
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                      <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94" />
                      <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" />
                      <line x1="1" y1="1" x2="23" y2="23" />
                    </svg>
                  ) : (
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                      <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                      <circle cx="12" cy="12" r="3" />
                    </svg>
                  )}
                </button>
              </div>
            )}

            {!register && (
              <div className="auth-forgot-row">
                <a href="#forgot" className="auth-forgot-link" onClick={(e) => { e.preventDefault(); setShowForgot(true); }}>
                  Forgot Password?
                </a>
              </div>
            )}

            <button type="submit" className="auth-login-btn" disabled={saving || (register && Boolean(success))}>
              {saving ? 'Please wait...' : register && success ? 'Redirecting…' : register ? 'Sign Up' : 'Login'}
            </button>
          </form>

          <p className="auth-footer-text">
            {register ? 'Already have an account?' : "Don't have an account?"}{' '}
            <Link to={register ? '/login' : '/register'} className="auth-register-link">
              {register ? 'Login' : 'Register Now'}
            </Link>
          </p>
        </div>

        {/* Reasons to book: shown under the form on phones and tablets. */}
        <ul className="auth-perks">
          {PERKS.map(perk => (
            <li key={perk.title} className="auth-perk">
              <span className="auth-perk-icon"><Icon name={perk.icon} size={20} /></span>
              <span>
                <strong>{perk.title}</strong>
                <small>{perk.text}</small>
              </span>
            </li>
          ))}
        </ul>
      </div>

      <div className="auth-right-pane">
        <div className="auth-carousel">
          <SlideStack activeSlide={activeSlide} className="auth-carousel-image" />
          <div className="auth-carousel-overlay" />
          <div className="auth-carousel-dots" role="tablist" aria-label="Catering showcase">
            {SHOWCASE_SLIDES.map((slide, index) => (
              <button
                key={slide.alt}
                type="button"
                role="tab"
                aria-selected={activeSlide === index}
                aria-label={`View slide ${index + 1}`}
                className={`auth-carousel-dot ${activeSlide === index ? 'is-active' : ''}`}
                onClick={() => setActiveSlide(index)}
              />
            ))}
          </div>
        </div>
      </div>

      <Modal
        open={showForgot}
        title="Forgot your password?"
        onClose={() => setShowForgot(false)}
        footer={<button type="button" className="ce-btn ce-btn-gold" onClick={() => setShowForgot(false)}>Got it</button>}
      >
        <div className="forgot-steps">
          <p>For your security, passwords are reset by a CaterEase administrator.</p>
          <ol>
            <li>Contact the CaterEase administrator or front desk and give them the email address you registered with.</li>
            <li>They will give you a <strong>temporary password</strong> privately.</li>
            <li>Log in with it, then open <strong>Account</strong> and change it to a new password of your own.</li>
          </ol>
          <p className="ui-muted">Resetting signs out any session still using your old password.</p>
        </div>
      </Modal>
    </div>
  );
}

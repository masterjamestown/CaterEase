import { useState } from 'react';
import { api } from '../api';
import { useAuth } from '../AuthContext';
import { Alert } from './ui';

function PasswordInput({ label, value, onChange, autoComplete }) {
  const [show, setShow] = useState(false);
  return (
    <label className="ps-field">
      {label}
      <span className="ps-password">
        <input type={show ? 'text' : 'password'} required value={value} autoComplete={autoComplete} onChange={e => onChange(e.target.value)} />
        <button type="button" className="ps-eye" onClick={() => setShow(s => !s)} aria-label={show ? `Hide ${label.toLowerCase()}` : `Show ${label.toLowerCase()}`}>
          {show ? 'Hide' : 'Show'}
        </button>
      </span>
    </label>
  );
}

export default function ProfileSettings() {
  const { user, updateUser } = useAuth();
  const [name, setName] = useState(user?.full_name || '');
  const [nameMsg, setNameMsg] = useState({ type: '', text: '' });
  const [savingName, setSavingName] = useState(false);

  const [pw, setPw] = useState({ current: '', next: '', confirm: '' });
  const [pwMsg, setPwMsg] = useState({ type: '', text: '' });
  const [savingPw, setSavingPw] = useState(false);

  async function saveName(e) {
    e.preventDefault();
    setSavingName(true);
    setNameMsg({ type: '', text: '' });
    try {
      const res = await api('/account/profile', { method: 'PATCH', body: JSON.stringify({ full_name: name }) });
      updateUser(res.user);
      setNameMsg({ type: 'success', text: res.message });
    } catch (err) {
      setNameMsg({ type: 'error', text: err.message });
    } finally {
      setSavingName(false);
    }
  }

  async function savePassword(e) {
    e.preventDefault();
    setPwMsg({ type: '', text: '' });
    if (pw.next !== pw.confirm) {
      setPwMsg({ type: 'error', text: 'The new passwords do not match.' });
      return;
    }
    setSavingPw(true);
    try {
      const res = await api('/account/password', {
        method: 'PATCH',
        body: JSON.stringify({ current_password: pw.current, new_password: pw.next }),
      });
      setPw({ current: '', next: '', confirm: '' });
      setPwMsg({ type: 'success', text: res.message });
    } catch (err) {
      setPwMsg({ type: 'error', text: err.message });
    } finally {
      setSavingPw(false);
    }
  }

  return (
    <div className="ps-grid">
      <form className="ps-card" onSubmit={saveName}>
        <h2>Profile</h2>
        <Alert type={nameMsg.type || 'error'} onClose={() => setNameMsg({ type: '', text: '' })}>{nameMsg.text}</Alert>
        <label className="ps-field">
          Full name
          <input required minLength={2} maxLength={120} value={name} autoComplete="name" onChange={e => setName(e.target.value)} />
        </label>
        <label className="ps-field">
          Email <span className="optional">(used to log in; cannot be changed)</span>
          <input value={user?.email || ''} disabled readOnly />
        </label>
        <button type="submit" className="ce-btn ce-btn-gold" disabled={savingName || name.trim() === user?.full_name}>
          {savingName ? 'Saving…' : 'Save name'}
        </button>
      </form>

      <form className="ps-card" onSubmit={savePassword}>
        <h2>Change password</h2>
        <Alert type={pwMsg.type || 'error'} onClose={() => setPwMsg({ type: '', text: '' })}>{pwMsg.text}</Alert>
        <PasswordInput label="Current password" value={pw.current} autoComplete="current-password" onChange={v => setPw({ ...pw, current: v })} />
        <PasswordInput label="New password" value={pw.next} autoComplete="new-password" onChange={v => setPw({ ...pw, next: v })} />
        <PasswordInput label="Confirm new password" value={pw.confirm} autoComplete="new-password" onChange={v => setPw({ ...pw, confirm: v })} />
        <p className="ps-hint">8 to 72 characters, with at least one letter and one number. Other devices will be signed out.</p>
        <button type="submit" className="ce-btn ce-btn-gold" disabled={savingPw || !pw.current || !pw.next || !pw.confirm}>
          {savingPw ? 'Saving…' : 'Change password'}
        </button>
      </form>
    </div>
  );
}

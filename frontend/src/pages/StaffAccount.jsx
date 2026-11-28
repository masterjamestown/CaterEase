import ProfileSettings from '../components/ProfileSettings';

export default function StaffAccount() {
  return (
    <section className="admin-page-wrapper">
      <div className="admin-header">
        <div>
          <span className="ce-eyebrow">YOUR ACCOUNT</span>
          <h1 className="admin-title">My <span className="ce-gold-italic">Account</span></h1>
        </div>
        <p className="admin-subtitle">Update your name and password.</p>
      </div>
      <ProfileSettings />
    </section>
  );
}

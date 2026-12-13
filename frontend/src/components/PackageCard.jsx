import { useState } from 'react';
import { Link } from 'react-router-dom';
import { guestLabel, guestRange, peso } from '../api';
import { packageImage } from '../packageImages';
import { Modal } from './ui';
import PackageMenu, { menuPreview } from './PackageMenu';

/** Marks a halal package (halal dishes only). */
export function HalalBadge({ inline = false }) {
  return (
    <span className={`halal-badge ${inline ? 'is-inline' : ''}`} title="Halal dishes only: no pork, no lard, no alcohol">
      Halal
    </span>
  );
}

function guestText(pkg) {
  return pkg.maximum_guests ? guestRange(pkg.minimum_guests, pkg.maximum_guests) : `min. ${guestLabel(pkg.minimum_guests)}`;
}

function PackageDetails({ pkg, open, onClose, canBook, badge, meta }) {
  const price = Number(pkg.price_per_guest) || 0;
  const min = Number(pkg.minimum_guests) || 0;
  const max = Number(pkg.maximum_guests) || 0;
  const estimate = max && max !== min ? `${peso(price * min)} – ${peso(price * max)}` : `from ${peso(price * min)}`;

  return (
    <Modal
      open={open}
      onClose={onClose}
      title={pkg.name}
      footer={
        <>
          <button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={onClose}>Close</button>
          {canBook && <Link to={`/book?package=${pkg.package_id}`} className="ce-btn ce-btn-gold ce-btn-sm">Book this package ↗</Link>}
        </>
      }
    >
      <div className="pkg-detail">
        <div className="pkg-detail-img">
          <img src={packageImage(pkg)} alt="" />
          {badge && <span className="ce-package-badge">{badge}</span>}
          {pkg.is_halal && <HalalBadge />}
        </div>
        {meta && <span className="ce-eyebrow">{meta}</span>}
        {pkg.is_halal && (
          <p className="pkg-halal-note">Every dish is halal: no pork, no lard and no alcohol.</p>
        )}
        <p className="pkg-detail-desc">{pkg.description}</p>
        <div className="pkg-detail-menu">
          <h3>What's on the menu</h3>
          <PackageMenu items={pkg.menu_items} choices={pkg.course_choices} />
        </div>
        <dl className="pkg-detail-facts">
          <div><dt>Price per guest</dt><dd>{peso(price)}</dd></div>
          <div><dt>Guest capacity</dt><dd>{guestText(pkg)}</dd></div>
          <div className="pkg-detail-wide"><dt>Estimated total</dt><dd>{estimate}</dd></div>
        </dl>
        <p className="pkg-detail-note">
          The estimate is price per guest × number of guests. Your final quote is computed when you book and is confirmed by our staff.
        </p>
      </div>
    </Modal>
  );
}

export default function PackageCard({ pkg, canBook, badge, meta }) {
  const [open, setOpen] = useState(false);
  const openDetails = () => setOpen(true);

  return (
    <>
      <article
        className="ce-package-card ui-lift ce-package-clickable"
        role="button"
        tabIndex={0}
        aria-label={`View details of ${pkg.name}`}
        onClick={openDetails}
        onKeyDown={e => { if (e.target === e.currentTarget && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openDetails(); } }}
      >
        <div className="ce-package-img">
          <img src={packageImage(pkg)} alt={pkg.name} loading="lazy" />
          {badge && <span className="ce-package-badge">{badge}</span>}
          {pkg.is_halal && <HalalBadge />}
        </div>
        <div className="ce-package-body">
          {meta && <span className="ce-eyebrow">{meta}</span>}
          <h3>{pkg.name}</h3>
          <p>{pkg.description}</p>
          {pkg.menu_items?.length > 0 && (
            <p className="ce-package-menu-preview">
              <span>Menu</span>
              {menuPreview(pkg.menu_items)}
            </p>
          )}
          <div className="ce-package-footer">
            <div>
              <strong className="ce-price">{peso(pkg.price_per_guest)}</strong>
              <span className="ce-min-guests">per guest · {guestText(pkg)}</span>
            </div>
            {canBook && (
              <Link to={`/book?package=${pkg.package_id}`} className="ce-btn ce-btn-gold ce-btn-sm" onClick={e => e.stopPropagation()}>Book now ↗</Link>
            )}
          </div>
        </div>
      </article>
      <PackageDetails pkg={pkg} open={open} onClose={() => setOpen(false)} canBook={canBook} badge={badge} meta={meta} />
    </>
  );
}

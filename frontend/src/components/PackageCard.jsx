import { Link } from 'react-router-dom';
import { guestLabel, guestRange, peso } from '../api';
import { packageImage } from '../packageImages';

export default function PackageCard({ pkg, canBook, badge, meta }) {
  return (
    <article className="ce-package-card ui-lift">
      <div className="ce-package-img">
        <img src={packageImage(pkg)} alt={pkg.name} loading="lazy" />
        {badge && <span className="ce-package-badge">{badge}</span>}
      </div>
      <div className="ce-package-body">
        {meta && <span className="ce-eyebrow">{meta}</span>}
        <h3>{pkg.name}</h3>
        <p>{pkg.description}</p>
        <div className="ce-package-footer">
          <div>
            <strong className="ce-price">{peso(pkg.price_per_guest)}</strong>
            <span className="ce-min-guests">
              per guest · {pkg.maximum_guests ? guestRange(pkg.minimum_guests, pkg.maximum_guests) : `min. ${guestLabel(pkg.minimum_guests)}`}
            </span>
          </div>
          {canBook && (
            <Link to={`/book?package=${pkg.package_id}`} className="ce-btn ce-btn-gold ce-btn-sm">Book now ↗</Link>
          )}
        </div>
      </div>
    </article>
  );
}

import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../AuthContext';
import PackageCard from '../components/PackageCard';
import { packageImage } from '../packageImages';
import { Reveal } from '../components/ui';

const WINDOW_LABELS = { 30: 'Last 30 days', 90: 'Last 90 days', 365: 'Last 12 months' };

function PackageSection({ id, eyebrow, title, accent, description, packages, canBook, badge, meta, children }) {
  return (
    <section className="ce-section ce-packages-section ce-discovery" id={id}>
      <div className="ce-container">
        <Reveal className="ce-section-header">
          <div>
            <span className="ce-eyebrow">{eyebrow}</span>
            <h2 className="ce-section-title">{title} <span className="ce-gold">{accent}</span></h2>
          </div>
          <div className="ce-section-side">
            <p className="ce-section-desc">{description}</p>
            {children}
          </div>
        </Reveal>
        <div className="ce-packages-grid">
          {packages.map((pkg, i) => (
            <Reveal key={pkg.package_id} delay={Math.min(i, 3) * 90}>
              <PackageCard pkg={pkg} canBook={canBook} badge={badge?.(pkg)} meta={meta?.(pkg, i)} />
            </Reveal>
          ))}
        </div>
      </div>
    </section>
  );
}

const TESTIMONIALS = [
  {
    headline: '“Im so happy!”',
    review: 'CaterEase made our wedding day truly special. The food was a sensation, and their attention to detail was impeccable. They turned our vision into reality. Highly recommended!',
    author: 'Jims x Peter',
    image: 'https://images.unsplash.com/photo-1519225421980-715cb0215aed?q=80&w=1000&auto=format&fit=crop',
  },
  {
    headline: '“Sheeesh, Napakaangas!”',
    review: 'Our corporate gala for 120 guests went off without a hitch. The Golden Occasion menu was a hit and the staff handled every dietary request with grace.',
    author: 'Pidru',
    image: 'https://images.unsplash.com/photo-1511795409834-ef04bbd61622?q=80&w=1000&auto=format&fit=crop',
  },
  {
    headline: '“Unforgettable family reunion”',
    review: 'Booking was effortless and the Grand Feast spread had everyone talking. We will definitely book CaterEase again for our next milestone!',
    author: 'Darius Santos',
    image: 'https://images.unsplash.com/photo-1555244162-803834f70033?q=80&w=1000&auto=format&fit=crop',
  },
];

export default function Home() {
  const { user } = useAuth();
  const [packages, setPackages] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [discovery, setDiscovery] = useState(null);
  const [pickWindow, setPickWindow] = useState(90);

  const [testimonialIndex, setTestimonialIndex] = useState(0);
  const [inquiry, setInquiry] = useState({ name: '', number: '', email: '', eventType: '', message: '' });
  const [inquirySent, setInquirySent] = useState(false);
  const [newsletterEmail, setNewsletterEmail] = useState('');
  const [subscribed, setSubscribed] = useState(false);

  useEffect(() => {
    api('/packages').then(setPackages).catch(err => setError(err.message)).finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    api(`/packages/discovery?window=${pickWindow}`).then(setDiscovery).catch(() => setDiscovery(null));
  }, [pickWindow]);

  const [liveTestimonials, setLiveTestimonials] = useState([]);

  useEffect(() => {
    api('/testimonials').then(setLiveTestimonials).catch(() => setLiveTestimonials([]));
  }, []);

  // Real customer feedback (4+ stars) wins; the sample quotes only fill an empty section.
  const testimonials = liveTestimonials.length
    ? liveTestimonials.map(t => ({
        headline: `“${t.headline.replace(/^[“"']+|[”"']+$/g, '')}”`,
        review: t.review,
        author: t.package_name ? `${t.author} · ${t.package_name}` : t.author,
        rating: t.rating,
        image: packageImage({ package_id: t.package_id ?? t.report_id })
      }))
    : TESTIMONIALS;
  const currentTestimonial = testimonials[testimonialIndex % testimonials.length];

  const handlePrevTestimonial = () => {
    setTestimonialIndex((prev) => (prev === 0 ? testimonials.length - 1 : prev - 1));
  };

  const handleNextTestimonial = () => {
    setTestimonialIndex((prev) => (prev + 1) % testimonials.length);
  };

  const handleInquirySubmit = (e) => {
    e.preventDefault();
    setInquirySent(true);
    setInquiry({ name: '', number: '', email: '', eventType: '', message: '' });
  };

  const handleNewsletterSubmit = (e) => {
    e.preventDefault();
    if (!newsletterEmail.trim()) return;
    setSubscribed(true);
    setNewsletterEmail('');
  };

  const canBook = !user || user.role === 'customer';

  return (
    <div className="ce-page">
      <header className="ce-hero">
        <div className="ce-container ce-hero-inner">
          <span className="ce-eyebrow">EFFORTLESS CATERING MANAGEMENT</span>
          <h1 className="ce-hero-title">
            Smart catering management, made <span className="ce-gold-italic">simple!</span>
          </h1>
          <p className="ce-hero-subtitle">
            Explore thoughtfully crafted catering packages, book your celebration, and track every detail in one place.
          </p>
          <div className="ce-hero-actions">
            <a href="#packages" className="ce-btn ce-btn-gold">Explore packages</a>
            {canBook && <Link to="/book" className="ce-btn ce-btn-outline">Book Now!</Link>}
          </div>
        </div>
      </header>

      <main>
        <section className="ce-section ce-gallery-section" id="gallery">
          <div className="ce-container">
            <span className="ce-eyebrow">EXPLORE OUR GALLERY!!!</span>
            <h2 className="ce-section-title">Delight in Our <span className="ce-gold">Culinary Creations!</span></h2>
            <Reveal className="ce-gallery-grid">
              <div className="ce-gallery-tall">
                <img src="https://images.unsplash.com/photo-1551024709-8f23befc6f87?q=80&w=900&auto=format&fit=crop" alt="Appetizers" />
              </div>
              <div className="ce-gallery-stack">
                <div className="ce-gallery-wide">
                  <img src="https://images.unsplash.com/photo-1544025162-d76694265947?q=80&w=900&auto=format&fit=crop" alt="Entrees" />
                </div>
                <div className="ce-gallery-wide">
                  <img src="https://images.unsplash.com/photo-1555244162-803834f70033?q=80&w=900&auto=format&fit=crop" alt="Buffet" />
                </div>
              </div>
              <div className="ce-gallery-tall">
                <img src="https://images.unsplash.com/photo-1504674900247-0877df9cc836?q=80&w=900&auto=format&fit=crop" alt="Banquet" />
              </div>
            </Reveal>
          </div>
        </section>

        {discovery?.featured?.length > 0 && (
          <PackageSection
            id="featured"
            eyebrow="HAND-PICKED BY OUR TEAM"
            title="Featured"
            accent="Packages"
            description="Signature menus our team recommends this season."
            packages={discovery.featured}
            canBook={canBook}
            badge={() => '★ Featured'}
          />
        )}

        {discovery?.top_picks?.length > 0 && (
          <PackageSection
            id="top-picks"
            eyebrow="TRENDING WITH OUR CUSTOMERS"
            title="Top"
            accent="Picks"
            description="Ranked by real bookings (cancelled bookings excluded)."
            packages={discovery.top_picks}
            canBook={canBook}
            badge={(pkg) => `#${discovery.top_picks.indexOf(pkg) + 1} Top pick`}
            meta={(pkg) => `${pkg.booking_count} booking${pkg.booking_count === 1 ? '' : 's'} · ${WINDOW_LABELS[discovery.window_days].toLowerCase()}`}
          >
            <div className="ce-window-toggle" role="group" aria-label="Top picks period">
              {(discovery.available_windows || [30, 90, 365]).map(w => (
                <button key={w} type="button" className={pickWindow === w ? 'is-active' : ''} aria-pressed={pickWindow === w} onClick={() => setPickWindow(w)}>
                  {WINDOW_LABELS[w]}
                </button>
              ))}
            </div>
          </PackageSection>
        )}

        {discovery?.popular?.length > 0 && (
          <PackageSection
            id="popular"
            eyebrow="ALL-TIME FAVOURITES"
            title="Popular"
            accent="Packages"
            description="Our most-booked packages of all time."
            packages={discovery.popular}
            canBook={canBook}
            meta={(pkg) => `${pkg.booking_count} booking${pkg.booking_count === 1 ? '' : 's'} all time`}
          />
        )}

        <section className="ce-section ce-packages-section" id="packages">
          <div className="ce-container">
            <Reveal className="ce-section-header">
              <div>
                <span className="ce-eyebrow">CURATED FOR EVERY CELEBRATION!</span>
                <h2 className="ce-section-title">Explore All <span className="ce-gold">Packages</span></h2>
              </div>
              <p className="ce-section-desc">From intimate get-togethers to grand gatherings, explore a menu made for your occasion.</p>
            </Reveal>

            {loading && <div className="ce-skeleton-grid" aria-label="Loading packages">{[0, 1, 2].map(i => <div key={i} className="ce-skeleton-card" />)}</div>}
            {error && <div className="notice warning">{error}</div>}
            {!loading && !error && !packages.length && <div className="empty">No packages are available right now. Please check back soon.</div>}

            <div className="ce-packages-grid">
              {packages.map((pkg, index) => (
                <Reveal key={pkg.package_id} delay={Math.min(index % 3, 2) * 90}>
                  <PackageCard pkg={pkg} canBook={canBook} meta={`PACKAGE ${String(index + 1).padStart(2, '0')}`} badge={pkg.is_featured ? '★ Featured' : null} />
                </Reveal>
              ))}
            </div>
          </div>
        </section>

        <section className="ce-section ce-chef-section" id="chefs">
          <Reveal className="ce-container ce-chef-grid">
            <div className="ce-chef-copy">
              <span className="ce-eyebrow">MEET OUR CHEFS</span>
              <h2 className="ce-section-title">The Chefs Behind <span className="ce-gold">Culinary Brilliance</span></h2>
              <p>Meet the creative genius behind our exceptional cuisine. Chef Darius and Chef Jims craft unforgettable dishes that delight every palate!</p>
              <a href="#inquiry" className="ce-btn ce-btn-gold">More about us ↗</a>
            </div>
            <div className="ce-chef-cards">
              <article className="ce-chef-card">
                <div className="ce-chef-photo">
                  <img src="https://images.unsplash.com/photo-1583394293214-28ded15ee548?q=80&w=800&auto=format&fit=crop" alt="Darius the great" />
                </div>
                <h3>Darius the great</h3>
                <span>Executive Chef</span>
              </article>
              <article className="ce-chef-card">
                <div className="ce-chef-photo">
                  <img src="https://images.unsplash.com/photo-1577219491135-ce391730fb2c?q=80&w=800&auto=format&fit=crop" alt="Jims Pidru" />
                </div>
                <h3>Jims Pidru</h3>
                <span>Sous Chef</span>
              </article>
            </div>
          </Reveal>
        </section>

        <section className="ce-banner">
          <div className="ce-banner-overlay" />
          <div className="ce-container ce-banner-content">
            <h2>Ready to book the catering for your event?</h2>
            {canBook && <Link to="/book" className="ce-btn ce-btn-gold">Book Now!</Link>}
          </div>
        </section>

        <section className="ce-section ce-testimonial-section" id="testimonials">
          <div className="ce-container">
            <span className="ce-eyebrow">WHAT THEY SAY?</span>
            <h2 className="ce-section-title">Exquisite Catering, <br /><span className="ce-gold">Unforgettable Memories</span></h2>
            <Reveal className="ce-testimonial-wrapper">
              <div className="ce-quote-mark" aria-hidden="true">“</div>
              <article className="ce-testimonial-card">
                <div className="ce-testimonial-content">
                  <h3>{currentTestimonial.headline}</h3>
                  {currentTestimonial.rating && <div aria-label={`${currentTestimonial.rating} out of 5 stars`} style={{ color: 'var(--warm-gold-deep)', letterSpacing: 2 }}>{'★'.repeat(currentTestimonial.rating)}{'☆'.repeat(5 - currentTestimonial.rating)}</div>}
                  <p>{currentTestimonial.review}</p>
                  <div className="ce-testimonial-footer">
                    <strong>{currentTestimonial.author}</strong>
                    <div className="ce-testimonial-controls">
                      <button type="button" className="ce-arrow-btn" onClick={handlePrevTestimonial} aria-label="Previous testimonial">←</button>
                      <button type="button" className="ce-arrow-btn ce-arrow-btn-gold" onClick={handleNextTestimonial} aria-label="Next testimonial">→</button>
                    </div>
                  </div>
                </div>
                <div className="ce-testimonial-image">
                  <img src={currentTestimonial.image} alt={currentTestimonial.author} />
                </div>
              </article>
            </Reveal>
          </div>
        </section>

        <section className="ce-section ce-inquiry-section" id="inquiry">
          <div className="ce-container">
            <div className="ce-inquiry-card">
              <h2>Tell Us about your event, so we can give you references about the catering</h2>
              {inquirySent && <div className="ce-alert-success" role="status">Thank you! Your inquiry has been received. We will send tailored catering references shortly.</div>}
              <form className="ce-inquiry-form" onSubmit={handleInquirySubmit}>
                <input type="text" required placeholder="Your name" value={inquiry.name} onChange={(e) => setInquiry({ ...inquiry, name: e.target.value })} />
                <div className="ce-form-row">
                  <input type="tel" required placeholder="Number" value={inquiry.number} onChange={(e) => setInquiry({ ...inquiry, number: e.target.value })} />
                  <input type="email" required placeholder="Email" value={inquiry.email} onChange={(e) => setInquiry({ ...inquiry, email: e.target.value })} />
                </div>
                <select required value={inquiry.eventType} onChange={(e) => setInquiry({ ...inquiry, eventType: e.target.value })}>
                  <option value="">Select your event</option>
                  <option value="wedding">Wedding Reception</option>
                  <option value="birthday">Birthday Celebration</option>
                  <option value="corporate">Corporate Gala</option>
                  <option value="reunion">Family Reunion</option>
                  <option value="anniversary">Anniversary Dinner</option>
                </select>
                <textarea rows={4} required placeholder="Message" value={inquiry.message} onChange={(e) => setInquiry({ ...inquiry, message: e.target.value })} />
                <button type="submit" className="ce-btn ce-btn-gold ce-btn-full">Send message</button>
              </form>
            </div>
          </div>
        </section>
      </main>

      <footer className="ce-footer">
        <div className="ce-container">
          <div className="ce-footer-top">
            <div className="ce-footer-brand-area">
              <img src="/logo.png" alt="CaterEase Logo" className="footer-logo" />
            </div>
            <div className="ce-footer-newsletter">
              <h4>Newsletter subscription</h4>
              <p>Receive our seasonal menus &amp; event updates in your inbox</p>
              <form className="ce-newsletter-form" onSubmit={handleNewsletterSubmit}>
                <input type="email" required placeholder="Email" value={newsletterEmail} onChange={(e) => setNewsletterEmail(e.target.value)} />
                <button type="submit" className="ce-btn ce-btn-gold">Subscribe Now</button>
              </form>
              {subscribed && <small className="ce-subscribed-msg">Subscribed! Thank you for joining CaterEase.</small>}
            </div>
          </div>
          <div className="ce-footer-grid">
            <div>
              <h4>Quick Links</h4>
              <ul>
                <li><a href="#gallery">Gallery</a></li>
                <li><a href="#packages">Packages</a></li>
                <li><a href="#chefs">Our Chefs</a></li>
                <li><a href="#testimonials">Testimonials</a></li>
              </ul>
            </div>
            <div>
              <h4>Customer Support</h4>
              <ul>
                <li><a href="#inquiry">Contact Us</a></li>
                <li><a href="#packages">FAQs</a></li>
                <li><a href="#inquiry">Privacy Policy</a></li>
                <li><a href="#inquiry">Terms of Service</a></li>
              </ul>
            </div>
            <div>
              <h4>Contact Information</h4>
              <ul>
                <li>Email: hello@caterease.com</li>
                <li>Phone: +63 (02) 8123-4567</li>
                <li>Address: 123 Kanya kanya na to Ave, Sabulakan City</li>
              </ul>
            </div>
          </div>
          <div className="ce-footer-bottom">
            <span>© 2026 CaterEase. All rights reserved.</span>
            <span>Catering Management System</span>
          </div>
        </div>
      </footer>
    </div>
  );
}
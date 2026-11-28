const IMAGES = [
  'https://images.unsplash.com/photo-1555244162-803834f70033?q=80&w=1000&auto=format&fit=crop',
  'https://images.unsplash.com/photo-1511795409834-ef04bbd61622?q=80&w=1000&auto=format&fit=crop',
  'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?q=80&w=1000&auto=format&fit=crop',
  'https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?q=80&w=1000&auto=format&fit=crop'
];

// Keyed by package id so a package shows the same photo in every section.
export function packageImage(pkg) {
  return IMAGES[Math.abs(Number(pkg?.package_id) || 0) % IMAGES.length];
}

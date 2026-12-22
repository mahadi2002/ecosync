'use strict';

// Landing page (public/home.html): the pilot figures count up as they come into view. The page is
// static and complete without this script; motion.js does the reveal and the counting.
document.addEventListener('DOMContentLoaded', () => {
  if (typeof EcoMotion === 'undefined') return;
  document.querySelectorAll('.stat').forEach((stat) => {
    stat.addEventListener('revealed', () => {
      const big = stat.querySelector('.big');
      const value = Number(big.textContent.replace(/,/g, ''));
      if (!Number.isFinite(value)) return;
      const digits = (big.textContent.split('.')[1] || '').length;
      EcoMotion.countTo(big, value, (n) => n.toFixed(digits), 1100);
    }, { once: true });
  });
});

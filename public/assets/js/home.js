'use strict';

// Landing page (public/home.html): the pilot figures count up as they come into view. The page is
// static and complete without this script; motion.js does the reveal and the counting.
document.addEventListener('DOMContentLoaded', () => {
  // The phone menu closes after a choice, on Escape and on a press outside it.
  const menu = document.querySelector('.home-menu');
  menu.addEventListener('click', (event) => { if (event.target.closest('a')) menu.open = false; });
  document.addEventListener('click', (event) => { if (!menu.contains(event.target)) menu.open = false; });
  menu.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || !menu.open) return;
    menu.open = false;
    menu.querySelector('summary').focus();
  });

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

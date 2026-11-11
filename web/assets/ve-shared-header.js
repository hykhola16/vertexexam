'use strict';
(function () {
  function init() {
    const nav = document.getElementById('ve-public-nav');
    const button = document.getElementById('ve-public-menu');
    if (!nav || !button) return;
    function closeMenu() { nav.classList.remove('open'); button.setAttribute('aria-expanded', 'false'); }
    button.addEventListener('click', function () {
      const open = button.getAttribute('aria-expanded') !== 'true';
      nav.classList.toggle('open', open);
      button.setAttribute('aria-expanded', String(open));
    });
    nav.addEventListener('click', function (event) { if (event.target.closest('a')) closeMenu(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeMenu(); });
    document.addEventListener('click', function (event) { if (!event.target.closest('.ve-public-header')) closeMenu(); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
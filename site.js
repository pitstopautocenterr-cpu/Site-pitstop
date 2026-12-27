(() => {
  const dock = document.querySelector('[data-bottom-dock]');
  if (!dock) return;
  const tabs = [...dock.querySelectorAll('[data-dock-tab]')];
  const indicator = dock.querySelector('.bottom-nav__indicator');
  const file = location.pathname.split('/').pop().toLowerCase();
  const currentRoute = file === 'privacidade.html' ? 'privacidade' : file === 'termos.html' ? 'termos' : 'inicio';
  const current = tabs.find(tab => tab.dataset.route === currentRoute) || tabs[0];
  current.setAttribute('aria-current', 'page');

  const slideTo = tab => {
    indicator.style.setProperty('--dock-x', `${tab.offsetLeft}px`);
    indicator.style.setProperty('--dock-width', `${tab.offsetWidth}px`);
  };

  tabs.forEach(tab => {
    tab.addEventListener('pointerenter', () => slideTo(tab));
    tab.addEventListener('focus', () => slideTo(tab));
  });
  dock.addEventListener('pointerleave', () => slideTo(current));
  window.addEventListener('resize', () => slideTo(current));
  requestAnimationFrame(() => slideTo(current));
})();
(() => {
  const menuButton = document.querySelector('.mobile-menu');
  const mobileNavigation = document.querySelector('#mobile-navigation');
  if (menuButton && mobileNavigation) {
    menuButton.addEventListener('click', () => {
      const isOpen = document.body.classList.toggle('menu-open');
      menuButton.setAttribute('aria-expanded', String(isOpen));
      menuButton.setAttribute('aria-label', isOpen ? 'Tutup menu' : 'Buka menu');
    });
    mobileNavigation.addEventListener('click', (event) => {
      if (event.target.closest('a')) {
        document.body.classList.remove('menu-open');
        menuButton.setAttribute('aria-expanded', 'false');
        menuButton.setAttribute('aria-label', 'Buka menu');
      }
    });
  }

  document.querySelectorAll('img').forEach((image) => {
    image.addEventListener('error', () => {
      image.classList.add('image-unavailable');
      if (!image.dataset.fallbackApplied) {
        image.dataset.fallbackApplied = 'true';
        image.src = 'assets/products/product-placeholder.svg';
      }
    }, { once: true });
  });

  document.addEventListener('keydown', (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
      const search = document.querySelector('.search input[name="q"]');
      if (search) { event.preventDefault(); search.focus(); }
    }
  });
})();

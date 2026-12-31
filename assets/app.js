(() => {
  document.querySelectorAll('[data-detail-stepper]').forEach((stepper) => {
    const input = stepper.querySelector('input[name="qty"]');
    const minus = stepper.querySelector('[data-step="-1"]');
    const plus = stepper.querySelector('[data-step="1"]');
    const min = Number(input.min);
    const max = Number(input.max);
    const updateButtons = () => {
      const value = Number(input.value);
      minus.disabled = value <= min;
      plus.disabled = value >= max;
    };
    const clamp = (value) => Math.min(max, Math.max(min, Math.trunc(value) || min));
    stepper.addEventListener('click', (event) => {
      const button = event.target.closest('[data-step]');
      if (!button) return;
      input.value = String(clamp(Number(input.value) + Number(button.dataset.step)));
      updateButtons();
    });
    input.addEventListener('input', updateButtons);
    input.addEventListener('change', () => {
      input.value = String(clamp(Number(input.value)));
      updateButtons();
    });
    updateButtons();
  });

  let quantityPending = false;
  const quantityForms = () => [...document.querySelectorAll('[data-quantity-control]')];
  const syncQuantityButtons = () => {
    quantityForms().forEach((form) => {
      const quantity = Number(form.querySelector('[data-quantity]').textContent);
      form.querySelector('[value="-1"]').disabled = quantityPending || quantity <= 0;
      form.querySelector('[value="1"]').disabled = quantityPending || quantity >= Number(form.dataset.stock);
    });
  };
  const showQuantityError = () => {
    let message = document.querySelector('#quantity-error');
    if (!message) {
      message = document.createElement('div');
      message.id = 'quantity-error';
      message.className = 'quantity-error';
      message.setAttribute('role', 'alert');
      document.body.append(message);
    }
    message.textContent = 'Jumlah belum dapat diperbarui. Muat ulang halaman untuk melihat jumlah terbaru.';
  };
  document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-quantity-control]');
    if (!form) return;
    event.preventDefault();
    if (quantityPending || !event.submitter) return;
    const data = new FormData(form);
    data.set('delta', event.submitter.value);
    quantityPending = true;
    syncQuantityButtons();
    try {
      const response = await fetch(window.location.href, {
        method: 'POST', body: data, headers: { Accept: 'application/json' }
      });
      if (!response.ok) throw new Error('Request failed');
      const result = await response.json();
      quantityForms().filter((item) => item.dataset.productId === form.dataset.productId).forEach((item) => {
        item.dataset.stock = String(result.stock);
        item.querySelector('[data-quantity]').textContent = String(result.quantity);
        const row = item.closest('.cart-item');
        if (row) {
          if (result.quantity === 0) row.remove();
          else row.querySelector('[data-line-total]').textContent = result.lineTotal;
        }
      });
      document.querySelectorAll('[data-cart-count]').forEach((badge) => {
        badge.textContent = String(result.count);
        if (badge.tagName === 'B') badge.hidden = result.count === 0;
      });
      document.querySelectorAll('[data-cart-total]').forEach((total) => { total.textContent = result.total; });
      document.querySelector('#quantity-error')?.remove();
      if (document.querySelector('[data-cart-total]') && !document.querySelector('.cart-items .cart-item')) {
        window.location.reload();
      }
    } catch (error) {
      showQuantityError();
    } finally {
      quantityPending = false;
      syncQuantityButtons();
    }
  });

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

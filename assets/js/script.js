/* EventMS progressive enhancements. Every page remains usable without JavaScript. */
document.addEventListener('DOMContentLoaded', function () {
  document.body.classList.add('js-enabled');
  var siteHeader = document.querySelector('.site-header');
  function updateHeaderScrollState() {
    if (siteHeader) siteHeader.classList.toggle('is-scrolled', window.scrollY > 12);
  }
  updateHeaderScrollState();
  window.addEventListener('scroll', updateHeaderScrollState, { passive: true });
  if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var revealObserver = new IntersectionObserver(function (entries, observer) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -24px 0px' });
    document.querySelectorAll('.category-tile,.home-event-card,.home-step-card').forEach(function (item) {
      item.classList.add('reveal-on-scroll');
      revealObserver.observe(item);
    });
  }
  replaceLegacyIcons();
  initializeEventImageFallbacks();
  initializeCoverPreviews();
  initializeHostEventPreview();
  initializeTicketCheckout();
  initializeEventDateFields();
  initializeLoadingRegions();
  document.querySelectorAll('[data-newsletter-button]').forEach(function (button) {
    button.addEventListener('click', function () {
      var email = document.getElementById('footer-newsletter-email');
      var message = document.getElementById('footer-newsletter-message');
      if (email && !email.checkValidity()) {
        email.reportValidity();
        return;
      }
      if (message) message.textContent = 'Sign-up is not live yet. Email hello@eventms.com if you would like event updates.';
    });
  });
  document.querySelectorAll('.btn-close:not([aria-label])').forEach(function (button) { button.setAttribute('aria-label', 'Close'); });
  document.querySelectorAll('.modal').forEach(function (modal) { modal.setAttribute('aria-hidden', 'true'); });
  var menuButton = document.querySelector('.menu-toggle');
  var navigation = document.querySelector('.primary-nav');
  if (menuButton && navigation) {
    function closePrimaryNavigation(returnFocus) {
      navigation.classList.remove('is-open');
      document.body.classList.remove('navigation-open');
      menuButton.setAttribute('aria-expanded', 'false');
      menuButton.setAttribute('aria-label', 'Open navigation');
      if (returnFocus) menuButton.focus();
    }

    menuButton.addEventListener('click', function () {
      var open = menuButton.getAttribute('aria-expanded') !== 'true';
      menuButton.setAttribute('aria-expanded', String(open));
      menuButton.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
      navigation.classList.toggle('is-open', open);
      document.body.classList.toggle('navigation-open', open);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && navigation.classList.contains('is-open')) {
        closePrimaryNavigation(true);
      }
    });
    document.addEventListener('click', function (event) {
      if (navigation.classList.contains('is-open') && !navigation.contains(event.target) && !menuButton.contains(event.target)) {
        closePrimaryNavigation(false);
      }
    });
    navigation.addEventListener('click', function (event) {
      if (event.target.closest('a')) closePrimaryNavigation(false);
    });
  }

  var workspaceButton = document.querySelector('.workspace-toggle');
  var workspaceNavigation = document.getElementById('sidebarMenu');
  if (workspaceButton && workspaceNavigation) {
    document.body.classList.add('has-workspace-nav');
    workspaceButton.hidden = false;
    function closeWorkspaceNavigation(returnFocus) {
      workspaceNavigation.classList.remove('is-drawer-open');
      document.body.classList.remove('workspace-open');
      workspaceButton.setAttribute('aria-expanded', 'false');
      workspaceButton.setAttribute('aria-label', 'Open workspace navigation');
      if (returnFocus) workspaceButton.focus();
    }
    workspaceButton.addEventListener('click', function () {
      var open = workspaceButton.getAttribute('aria-expanded') !== 'true';
      workspaceButton.setAttribute('aria-expanded', String(open));
      workspaceButton.setAttribute('aria-label', open ? 'Close workspace navigation' : 'Open workspace navigation');
      workspaceNavigation.classList.toggle('is-drawer-open', open);
      document.body.classList.toggle('workspace-open', open);
    });
    workspaceNavigation.addEventListener('click', function (event) {
      if (event.target.closest('a')) closeWorkspaceNavigation(false);
    });
    document.addEventListener('click', function (event) {
      if (document.body.classList.contains('workspace-open') && !workspaceNavigation.contains(event.target) && !workspaceButton.contains(event.target)) {
        closeWorkspaceNavigation(false);
      }
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && document.body.classList.contains('workspace-open')) closeWorkspaceNavigation(true);
    });
  }

  document.querySelectorAll('.nav-user').forEach(function (button) {
    var menu = document.getElementById(button.getAttribute('aria-controls'));
    if (!menu) return;
    button.addEventListener('click', function () {
      var open = button.getAttribute('aria-expanded') !== 'true';
      button.setAttribute('aria-expanded', String(open));
      menu.hidden = !open;
    });
    button.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        button.setAttribute('aria-expanded', 'true');
        menu.hidden = false;
        var firstLink = menu.querySelector('a');
        if (firstLink) firstLink.focus();
      }
    });
    menu.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        menu.hidden = true;
        button.setAttribute('aria-expanded', 'false');
        button.focus();
      }
    });
    document.addEventListener('click', function (event) {
      if (!button.parentElement.contains(event.target)) {
        button.setAttribute('aria-expanded', 'false');
        menu.hidden = true;
      }
    });
  });

  document.addEventListener('click', function (event) {
    var dismiss = event.target.closest('[data-bs-dismiss="alert"], [data-bs-dismiss="modal"]');
    if (dismiss) {
      var panel = dismiss.closest('.alert, .modal');
      if (panel) panel.classList.remove('show');
      if (panel && panel.classList.contains('modal')) {
        panel.hidden = true; panel.setAttribute('aria-hidden', 'true'); panel.removeAttribute('aria-modal');
        if (panel._trigger) panel._trigger.focus();
      }
      else if (panel) panel.remove();
      return;
    }
    var opener = event.target.closest('[data-bs-toggle="modal"]');
    if (opener) {
      var modal = document.querySelector(opener.getAttribute('data-bs-target'));
      if (modal) {
        modal._trigger = opener; modal.hidden = false; modal.classList.add('show');
        modal.setAttribute('aria-modal', 'true'); modal.setAttribute('aria-hidden', 'false');
        var firstControl = modal.querySelector('button, a[href], input, select, textarea');
        if (firstControl) firstControl.focus();
      }
    }
    if (event.target.classList.contains('modal')) {
      event.target.hidden = true;
      event.target.classList.remove('show');
      event.target.setAttribute('aria-hidden', 'true'); event.target.removeAttribute('aria-modal');
      if (event.target._trigger) event.target._trigger.focus();
    }
  });

  document.querySelectorAll('.alert-dismissible').forEach(function (alert) {
    if (!alert.hasAttribute('role')) alert.setAttribute('role', 'alert');
    if (!alert.hasAttribute('aria-live')) alert.setAttribute('aria-live', 'polite');
    window.setTimeout(function () { if (alert.isConnected) alert.remove(); }, 8000);
  });

  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (form.dataset.submitting === 'true') { event.preventDefault(); return; }
      if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); return; }
      if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) { event.preventDefault(); return; }
      var submit = event.submitter || form.querySelector('[type="submit"]');
      if (submit && !submit.disabled) {
        form.dataset.submitting = 'true';
        submit.classList.add('is-loading');
        submit.setAttribute('aria-busy', 'true');
        submit.setAttribute('aria-label', 'Please wait');
        submit.disabled = true;
        showLoadingForForm(form);
        showToast('Please wait while we save your changes.', 'info');
        window.setTimeout(function () {
          if (form.dataset.submitting === 'true') {
            form.dataset.submitting = 'false';
            submit.disabled = false;
            submit.classList.remove('is-loading');
            submit.removeAttribute('aria-busy');
            submit.removeAttribute('aria-label');
            showToast('This is taking longer than expected. Check your connection and try again.', 'warning');
          }
        }, 30000);
      }
    });
  });

  document.querySelectorAll('[data-submit-on-change]').forEach(function (control) {
    control.addEventListener('change', function () {
      if (control.form && control.form.requestSubmit) control.form.requestSubmit();
    });
  });
  document.querySelectorAll('[data-print]').forEach(function (button) {
    button.addEventListener('click', function () { window.print(); });
  });
  document.querySelectorAll('[data-export-href]').forEach(function (button) {
    button.addEventListener('click', function () { window.location.assign(button.dataset.exportHref); });
  });
  document.querySelectorAll('[data-confirm-click]').forEach(function (button) {
    button.addEventListener('click', function (event) {
      if (!window.confirm(button.dataset.confirmClick)) event.preventDefault();
    });
  });

  document.querySelectorAll('[data-password-target]').forEach(function (button) {
    button.addEventListener('click', function () {
      var input = document.getElementById(button.dataset.passwordTarget);
      if (!input) return;
      var reveal = input.type === 'password';
      input.type = reveal ? 'text' : 'password';
      button.textContent = reveal ? 'Hide' : 'Show';
      button.setAttribute('aria-label', (reveal ? 'Hide' : 'Show') + ' ' + (input.id === 'confirm_password' ? 'confirmation password' : 'password'));
    });
  });

  var loginPasswordToggle = document.getElementById('togglePassword');
  if (loginPasswordToggle) loginPasswordToggle.addEventListener('click', function () {
    var password = document.getElementById('password');
    if (!password) return;
    var visible = password.type === 'password';
    password.type = visible ? 'text' : 'password';
    loginPasswordToggle.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
  });

  document.querySelectorAll('[data-confirm-password]').forEach(function (input) {
    input.addEventListener('input', function () {
      var password = document.querySelector('[data-password="' + input.dataset.confirmPassword + '"]');
      input.setCustomValidity(password && input.value !== password.value ? 'Passwords do not match' : '');
    });
  });
  document.querySelectorAll('[data-countdown]').forEach(function (element) {
    var until = new Date(element.dataset.countdown).getTime();
    function update() {
      var remaining = until - Date.now();
      if (remaining <= 0) { element.textContent = 'Event has started'; return; }
      var days = Math.floor(remaining / 86400000);
      var hours = Math.floor((remaining % 86400000) / 3600000);
      var minutes = Math.floor((remaining % 3600000) / 60000);
      element.textContent = days + 'd ' + hours + 'h ' + minutes + 'm';
    }
    update(); window.setInterval(update, 60000);
  });

  var main = document.querySelector('main');
  if (main && !main.id) main.id = 'main-content';

  document.querySelectorAll('.table-responsive table').forEach(function (table) {
    var labels = Array.prototype.map.call(table.querySelectorAll('thead th'), function (heading) { return heading.textContent.trim(); });
    table.querySelectorAll('tbody tr').forEach(function (row) {
      Array.prototype.forEach.call(row.children, function (cell, index) {
        if (cell.tagName === 'TD' && !cell.hasAttribute('colspan') && labels[index]) cell.dataset.label = labels[index];
      });
    });
  });
  var revealItems = document.querySelectorAll('main section, main > section');
  if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) { entry.target.classList.add('is-visible'); observer.unobserve(entry.target); }
      });
    }, { threshold: 0.08 });
    revealItems.forEach(function (item) { item.classList.add('reveal'); observer.observe(item); });
  }
});

function initializeEventDateFields() {
  var startFields = document.querySelectorAll('input[name="event_date"]');
  startFields.forEach(function (start) {
    var form = start.closest('form');
    var end = form ? form.querySelector('input[name="end_date"]') : null;
    if (!end) return;

    function syncEndMinimum() {
      if (!start.value) {
        end.removeAttribute('min');
        return;
      }
      end.min = start.value;
    }

    start.addEventListener('change', syncEndMinimum);
    syncEndMinimum();
  });
}

function initializeTicketCheckout() {
  document.querySelectorAll('[data-ticket-checkout]').forEach(function (form) {
    var typeSelect = form.querySelector('select[name="ticket_type_id"]');
    var quantity = form.querySelector('input[name="quantity"]');
    var subtotal = form.querySelector('[data-checkout-subtotal]');
    if (!typeSelect || !quantity || !subtotal) return;
    var quantityControls = quantity.closest('.checkout-quantity');
    if (quantityControls) {
      [-1, 1].forEach(function (step) {
        var button = document.createElement('button');
        button.type = 'button';
        button.dataset.quantityAdjust = String(step);
        button.setAttribute('aria-label', step < 0 ? 'Remove one ticket' : 'Add one ticket');
        button.textContent = step < 0 ? '−' : '+';
        if (step < 0) quantityControls.insertBefore(button, quantity);
        else quantityControls.appendChild(button);
      });
    }

    function updateSubtotal() {
      var selectedOption = typeSelect.options[typeSelect.selectedIndex];
      var priceMinor = Number(selectedOption && selectedOption.dataset.priceMinor);
      var count = Number(quantity.value);
      var totalMinor = Number.isFinite(priceMinor) && Number.isFinite(count) ? priceMinor * count : 0;
      subtotal.textContent = 'GH₵ ' + (totalMinor / 100).toFixed(2);
    }

    form.querySelectorAll('[data-quantity-adjust]').forEach(function (button) {
      button.addEventListener('click', function () {
        var minimum = Number(quantity.min) || 1;
        var maximum = Number(quantity.max) || 10;
        var current = Number(quantity.value) || minimum;
        quantity.value = String(Math.min(maximum, Math.max(minimum, current + Number(button.dataset.quantityAdjust))));
        quantity.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });

    typeSelect.addEventListener('change', updateSubtotal);
    quantity.addEventListener('input', updateSubtotal);
    quantity.addEventListener('change', function () {
      var minimum = Number(quantity.min) || 1;
      var maximum = Number(quantity.max) || 10;
      var current = Number(quantity.value);
      if (Number.isFinite(current)) quantity.value = String(Math.min(maximum, Math.max(minimum, current)));
      updateSubtotal();
    });
    updateSubtotal();
  });
}

function initializeEventImageFallbacks() {
  document.querySelectorAll('img[data-event-image], img.event-card-image, .hero-photo img, .event-detail-hero img, .auth-story img, .booking-event-image, .dashboard-discovery-image img').forEach(function (image) {
    function hideMissingImage() {
      image.hidden = true;
      image.style.display = 'none';
    }
    if (!image.getAttribute('src')) {
      hideMissingImage();
      return;
    }
    image.addEventListener('error', hideMissingImage, { once: true });
    if (image.complete && image.naturalWidth === 0) hideMissingImage();
  });
}

function initializeCoverPreviews() {
  document.querySelectorAll('input[type="file"][data-preview-target]').forEach(function (input) {
    var preview = document.getElementById(input.dataset.previewTarget);
    var image = preview && preview.querySelector('img');
    if (!preview || !image) return;
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file) {
        preview.hidden = !preview.querySelector('img[data-event-image]');
        return;
      }
      if (!/^image\/(jpeg|png|webp)$/i.test(file.type) || file.size > 5 * 1024 * 1024) {
        input.value = '';
        showToast('Choose a JPEG, PNG or WebP image smaller than 5 MB.', 'warning');
        return;
      }
      if (image.dataset.objectUrl) URL.revokeObjectURL(image.dataset.objectUrl);
      var objectUrl = URL.createObjectURL(file);
      var validationImage = new Image();
      validationImage.onload = function () {
        if (validationImage.naturalWidth < 480 || validationImage.naturalHeight < 480) {
          URL.revokeObjectURL(objectUrl);
          input.value = '';
          showToast('Choose a clearer image at least 480 by 480 pixels.', 'warning');
          return;
        }
        image.dataset.objectUrl = objectUrl;
        image.src = objectUrl;
        image.alt = 'Preview of ' + file.name;
        preview.hidden = false;
        input.dispatchEvent(new CustomEvent('event-cover-preview-ready', { detail: { src: objectUrl } }));
      };
      validationImage.onerror = function () {
        URL.revokeObjectURL(objectUrl);
        input.value = '';
        showToast('Choose a valid JPEG, PNG or WebP image.', 'warning');
      };
      validationImage.src = objectUrl;
    });
  });
}

function initializeHostEventPreview() {
  var preview = document.querySelector('[data-host-event-preview]');
  if (!preview) return;

  var titleInput = document.getElementById('event-name');
  var dateInput = document.getElementById('event-start');
  var cityInput = document.getElementById('venue-city');
  var priceInput = document.getElementById('ticket-price');
  var categoryInput = document.getElementById('eventCategory');
  var coverInput = document.getElementById('eventCover');
  var titlePreview = document.getElementById('host-preview-title');
  var datePreview = document.getElementById('host-preview-date');
  var cityPreview = document.getElementById('host-preview-city');
  var pricePreview = document.getElementById('host-preview-price');
  var categoryPreview = preview.querySelector('.host-event-preview__category');
  var imagePreview = document.getElementById('host-preview-image');

  function updateTextPreview() {
    if (titleInput && titlePreview) titlePreview.textContent = titleInput.value.trim() || 'Your event name';
    if (cityInput && cityPreview) cityPreview.textContent = cityInput.value.trim() || 'City or town';
    if (dateInput && datePreview) {
      if (!dateInput.value) {
        datePreview.textContent = 'Date and time';
      } else {
        var date = new Date(dateInput.value);
        datePreview.textContent = Number.isNaN(date.getTime())
          ? 'Date and time'
          : new Intl.DateTimeFormat(undefined, { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(date);
      }
    }
    if (priceInput && pricePreview) {
      if (priceInput.value === '') {
        pricePreview.textContent = 'Set your ticket price';
      } else {
        var price = Number(priceInput.value);
        pricePreview.textContent = Number.isFinite(price)
          ? (price <= 0 ? 'Free' : 'GHS ' + price.toFixed(2))
          : 'Set your ticket price';
      }
    }
    if (categoryInput && categoryPreview) categoryPreview.textContent = categoryInput.value || 'Your category';
  }

  [titleInput, dateInput, cityInput, priceInput, categoryInput].forEach(function (input) {
    if (!input) return;
    input.addEventListener('input', updateTextPreview);
    input.addEventListener('change', updateTextPreview);
  });
  if (coverInput && imagePreview) {
    coverInput.addEventListener('change', function () {
      if (!coverInput.files || !coverInput.files.length) {
        imagePreview.removeAttribute('src');
        imagePreview.hidden = true;
      } else {
        imagePreview.hidden = true;
      }
    });
    coverInput.addEventListener('event-cover-preview-ready', function (event) {
      imagePreview.src = event.detail.src;
      imagePreview.hidden = false;
    });
  }
  updateTextPreview();
}

function replaceLegacyIcons() {
  var iconPaths = {
    calendar: 'M8 2v4m8-4v4M4 10h16M5 4h14a1 1 0 0 1 1 1v15H4V5a1 1 0 0 1 1-1z',
    'calendar-alt': 'M8 2v4m8-4v4M4 10h16M5 4h14a1 1 0 0 1 1 1v15H4V5a1 1 0 0 1 1-1z',
    'calendar-days': 'M8 2v4m8-4v4M4 10h16M5 4h14a1 1 0 0 1 1 1v15H4V5a1 1 0 0 1 1-1zM8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01',
    search: 'm20 20-4.5-4.5M18 10.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z',
    user: 'M20 21a8 8 0 0 0-16 0m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
    'user-circle': 'M20 21a8 8 0 0 0-16 0m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
    'map-marker-alt': 'M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Zm-5 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    'location-dot': 'M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Zm-5 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    'map-pin': 'M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Zm-5 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    ticket: 'M3 7h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4V7Zm12 0v2m0 2v2m0 2v2',
    'ticket-alt': 'M3 7h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4V7Zm12 0v2m0 2v2m0 2v2',
    'arrow-right': 'M4 12h16m-7-7 7 7-7 7',
    'arrow-left': 'M20 12H4m7 7-7-7 7-7',
    edit: 'm14 5 5 5M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16l-1 4Z',
    plus: 'M12 5v14m-7-7h14',
    'plus-circle': 'M12 8v8m-4-4h8m6 0a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z',
    trash: 'M4 7h16m-10 4v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3',
    check: 'm5 12 4 4L19 6',
    'check-circle': 'm8 12 3 3 5-6m6 3a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z',
    lock: 'M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0v3',
    shield: 'M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z',
    'shield-halved': 'M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Zm0-18v17',
    clock: 'M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    'sign-out-alt': 'M10 17l5-5-5-5m5 5H3m9-9h8v18h-8',
    'gauge-high': 'M4 19a9 9 0 1 1 16 0M12 13l5-5m-5 5v.01',
    'tachometer-alt': 'M4 19a9 9 0 1 1 16 0M12 13l5-5m-5 5v.01',
    'id-card': 'M3 5h18v14H3zM7 10a2 2 0 1 0 4 0 2 2 0 0 0-4 0Zm-1 6a3 3 0 0 1 6 0m3-5h4m-4 4h4',
    coins: 'M12 8c4 0 7-1.3 7-3s-3-3-7-3-7 1.3-7 3 3 3 7 3Zm-7-3v5c0 1.7 3 3 7 3 1 0 2-.1 3-.3M5 10v5c0 1.7 3 3 7 3m7-4c0-1.7-1.6-3-3.5-3S12 12.3 12 14s1.6 3 3.5 3 3.5 1.3 3.5 3-1.6 3-3.5 3S12 21.7 12 20',
    eye: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Zm10 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
    'eye-slash': 'm3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10 10 0 0 1 12 5c6.5 0 10 7 10 7a16 16 0 0 1-3 3.8M6.2 6.2C3.4 8 2 12 2 12s3.5 7 10 7c1 0 1.9-.2 2.7-.5',
    info: 'M12 11v6m0-10h.01m9 5a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    'circle-info': 'M12 11v6m0-10h.01m9 5a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    warning: 'M12 3 2 21h20L12 3Zm0 7v4m0 3h.01',
    'triangle-exclamation': 'M12 3 2 21h20L12 3Zm0 7v4m0 3h.01',
    compass: 'm16.2 7.8-2.5 5.9-5.9 2.5 2.5-5.9 5.9-2.5ZM21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    home: 'm3 10 9-7 9 7v10h-6v-6H9v6H3V10Z',
    music: 'M9 18V5l12-2v13M9 18a3 3 0 1 1-3-3 3 3 0 0 1 3 3Zm12-2a3 3 0 1 1-3-3 3 3 0 0 1 3 3Z'
  };
  document.querySelectorAll('i[class*="fa-"]').forEach(function (oldIcon) {
    var iconClass = Array.prototype.find.call(oldIcon.classList, function (name) { return name.indexOf('fa-') === 0; });
    var name = iconClass ? iconClass.slice(3) : 'circle-info';
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    var utilityClasses = Array.prototype.filter.call(oldIcon.classList, function (className) {
      return className !== 'fas' && className !== 'far' && className !== 'fa' && !/^fa-/.test(className);
    });
    if (oldIcon.classList.contains('fa-2x')) utilityClasses.push('fa-2x');
    if (oldIcon.classList.contains('fa-4x')) utilityClasses.push('fa-4x');
    svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('class', 'ui-icon ' + utilityClasses.join(' ')); svg.setAttribute('aria-hidden', 'true');
    var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', iconPaths[name] || iconPaths['circle-info']);
    path.setAttribute('fill', 'none'); path.setAttribute('stroke', 'currentColor'); path.setAttribute('stroke-width', '1.5');
    path.setAttribute('stroke-linecap', 'round'); path.setAttribute('stroke-linejoin', 'round'); svg.appendChild(path);
    var parent = oldIcon.parentElement;
    if (parent && !parent.textContent.trim() && !parent.getAttribute('aria-label') && /^(A|BUTTON)$/.test(parent.tagName)) {
      var labels = {edit:'Edit',trash:'Delete',search:'Search',ticket:'View ticket', 'ticket-alt':'View ticket', 'arrow-right':'Continue', 'arrow-left':'Go back', plus:'Add', 'plus-circle':'Add', check:'Confirm', 'sign-out-alt':'Sign out'};
      parent.setAttribute('aria-label', labels[name] || name.replace(/-/g, ' '));
    }
    oldIcon.replaceWith(svg);
  });
}

function showLoading(element) {
  element = element || document.body;
  var loader = document.createElement('div');
  loader.className = 'loader'; loader.setAttribute('role', 'status');
  loader.setAttribute('aria-label', 'Loading'); element.appendChild(loader); return loader;
}
function hideLoading(loader) { if (loader && loader.parentNode) loader.remove(); }
function initializeLoadingRegions() {
  document.querySelectorAll('[data-loading-region]').forEach(function (region) {
    region.setAttribute('aria-busy', 'false');
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-submitting]').forEach(function (form) {
      form.dataset.submitting = 'false';
      form.querySelectorAll('[type="submit"]').forEach(function (submit) {
        submit.disabled = false;
        submit.classList.remove('is-loading');
        submit.removeAttribute('aria-busy');
        submit.removeAttribute('aria-label');
      });
    });
  });
}
function showLoadingForForm(form) {
  var region = form.closest('[data-loading-region]');
  if (!region) {
    var mainRegion = document.querySelector('main [data-loading-region]');
    region = mainRegion && form.closest('main') ? mainRegion : null;
  }
  if (!region) return;
  region.setAttribute('aria-busy', 'true');
  var type = region.dataset.loadingRegion || 'cards';
  var count = type === 'stats' ? 4 : 3;
  var skeleton = document.createElement('div');
  skeleton.className = 'skeleton-region';
  skeleton.setAttribute('role', 'status');
  skeleton.setAttribute('aria-label', 'Loading');
  for (var i = 0; i < count; i++) {
    var card = document.createElement('div');
    card.className = type === 'stats' ? 'skeleton-card skeleton-card--stat' : 'skeleton-card';
    card.innerHTML = '<span class="skeleton-line skeleton-line--media"></span><span class="skeleton-line skeleton-line--title"></span><span class="skeleton-line skeleton-line--short"></span>';
    skeleton.appendChild(card);
  }
  region.replaceChildren(skeleton);
}
function showToast(message, type) {
  var stack = document.querySelector('.toast-stack');
  if (!stack) {
    stack = document.createElement('div');
    stack.className = 'toast-stack';
    stack.setAttribute('role', 'region');
    stack.setAttribute('aria-label', 'Notifications');
    stack.setAttribute('aria-live', 'polite');
    document.body.appendChild(stack);
  }
  var alert = document.createElement('div');
  var allowed = ['success', 'danger', 'warning', 'info'];
  alert.className = 'alert alert-' + (allowed.indexOf(type) >= 0 ? type : 'info');
  alert.setAttribute('role', 'status'); alert.textContent = String(message);
  stack.appendChild(alert); window.setTimeout(function () { alert.remove(); if (!stack.childElementCount) stack.remove(); }, 5000);
}
function confirmAction(message, callback) {
  if (typeof callback === 'function') callback(window.confirm(message || 'Are you sure?'));
}
function ajaxRequest(url, options) {
  options = options || {};
  var xhr = new XMLHttpRequest(); xhr.open(options.method || 'GET', url, true);
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  Object.keys(options.headers || {}).forEach(function (key) { xhr.setRequestHeader(key, options.headers[key]); });
  xhr.onload = function () {
    if (xhr.status >= 200 && xhr.status < 400) {
      try { if (options.success) options.success(JSON.parse(xhr.responseText)); }
      catch (error) { if (options.error) options.error(xhr); }
    } else if (options.error) options.error(xhr);
  };
  xhr.onerror = function () { if (options.error) options.error(xhr); };
  xhr.send(options.data || null); return xhr;
}

(() => {
  // On narrow screens WordPress scrolls its admin bar out of the viewport.
  // Reserve only the part still visible, for both the header and the drawer.
  const adminBar = document.getElementById('wpadminbar');
  let lastAdminOffset = -1;
  function updateAdminOffset() {
    const bounds = adminBar?.getBoundingClientRect();
    const offset = bounds ? Math.max(0, Math.min(bounds.height, bounds.bottom)) : 0;
    if (offset === lastAdminOffset) return;
    document.documentElement.style.setProperty('--vr-admin-offset', offset + 'px');
    lastAdminOffset = offset;
  }
  updateAdminOffset();
  if (adminBar) {
    window.addEventListener('scroll', updateAdminOffset, { passive: true });
    window.addEventListener('resize', updateAdminOffset);
    window.addEventListener('pageshow', updateAdminOffset);
  }

  const toggle = document.querySelector('#vr-toggle');
  const nav = document.querySelector('#vr-menu');
  const contacts = document.querySelector('.vr-contact-dock');
  const shade = document.querySelector('.vr-nav-shade');
  if (toggle && nav && shade) {
    const compact = window.matchMedia('(max-width: 1279px), (hover: none) and (pointer: coarse)');
    function setOpen(open, animate = false) {
      open = Boolean(open && compact.matches);
      // Only user-initiated toggles animate; boot/navigation/restore stay still.
      nav.classList.toggle('vr-drawer-motion', animate);
      nav.classList.toggle('is-open', open);
      nav.inert = compact.matches && !open;
      shade.hidden = !open;
      document.body.classList.toggle('vr-drawer-open', open);
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
      if (open && contacts) contacts.open = false;
    }
    toggle.hidden = false;
    setOpen(false);
    compact.addEventListener('change', () => setOpen(false));
    toggle.addEventListener('click', () => setOpen(!nav.classList.contains('is-open'), true));
    nav.addEventListener('click', event => {
      const link = event.target.closest('a');
      if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || (link.target && link.target !== '_self')) return;
      const destination = new URL(link.href, location.href);
      const sameDocument = destination.origin === location.origin && destination.pathname === location.pathname && destination.search === location.search && Boolean(destination.hash);
      setOpen(false, sameDocument);
    });
    shade.addEventListener('click', () => { setOpen(false, true); toggle.focus(); });
    // Store a closed drawer in the back/forward cache and restore without motion.
    window.addEventListener('pagehide', () => setOpen(false));
    window.addEventListener('pageshow', event => {
      updateAdminOffset();
      if (event.persisted) setOpen(false);
    });
    document.addEventListener('keydown', event => {
      if (!nav.classList.contains('is-open')) return;
      const lastLink = nav.querySelector('a:last-child');
      if (event.key === 'Escape') {
        setOpen(false, true);
        toggle.focus();
      } else if (event.key === 'Tab' && event.shiftKey && document.activeElement === toggle) {
        event.preventDefault();
        lastLink.focus();
      } else if (event.key === 'Tab' && !event.shiftKey && document.activeElement === lastLink) {
        event.preventDefault();
        toggle.focus();
      }
    });
  }
  if (contacts) {
    document.addEventListener('click', event => {
      if (!contacts.contains(event.target) || event.target.closest('.vr-contact-links a')) contacts.open = false;
    });
    document.addEventListener('keydown', event => {
      if (contacts.open && event.key === 'Escape') {
        contacts.open = false;
        contacts.querySelector('summary').focus();
      }
    });
  }
  const infoNav = document.querySelector('.vr-info-nav');
  if (infoNav) {
    const links = [...infoNav.querySelectorAll('a[href^="#"]')];
    const sections = links.map(link => document.getElementById(link.hash.slice(1)));
    function markTopic(section) {
      links.forEach((link, i) => {
        if (sections[i] === section) link.setAttribute('aria-current', 'location');
        else link.removeAttribute('aria-current');
      });
    }
    links.forEach((link, i) => link.addEventListener('click', () => {
      if (sections[i]) {
        sections[i].open = true;
        markTopic(sections[i]);
      }
    }));
    if ('IntersectionObserver' in window) {
      const topics = new IntersectionObserver(() => {
        const current = [...sections].reverse().find(section => section && section.getBoundingClientRect().top <= 150);
        markTopic(current || sections[0]);
      }, { rootMargin: '-100px 0px -60% 0px' });
      sections.filter(Boolean).forEach(section => topics.observe(section));
    }
  }
  document.querySelectorAll('[data-hero-carousel]').forEach(carousel => {
    const stage = carousel.querySelector('[data-hero-stage]');
    const slides = [...stage.querySelectorAll('[data-hero-slide]')];
    const images = slides.map(slide => slide.querySelector('img'));
    const bikeName = carousel.querySelector('[data-hero-bike-name]');
    const total = slides.length;
    let current = 0;
    let swipeStart;
    let ignoreClickUntil = 0;

    function selectBike(index, focus = false) {
      current = (index + total) % total;
      slides.forEach((slide, i) => {
        let position = (i - current + total) % total;
        if (position > total / 2) position -= total;
        slide.dataset.position = position;
        slide.inert = Math.abs(position) > 1;
        const image = images[i];
        if (position === 0 && carousel.dataset.heroSizes && image.sizes !== carousel.dataset.heroSizes) {
          image.sizes = carousel.dataset.heroSizes;
          image.loading = 'eager';
        }
        const source = slide.querySelector('source');
        if (source && position === 0) source.sizes = carousel.dataset.heroSizes;
        if (!slide.inert && source?.dataset.srcset) {
          source.srcset = source.dataset.srcset;
          delete source.dataset.srcset;
        }
        if (!slide.inert && image.dataset.src) {
          if (image.dataset.srcset) image.srcset = image.dataset.srcset;
          image.src = image.dataset.src;
          delete image.dataset.src;
        }
        if (position === 0) slide.setAttribute('aria-current', 'true');
        else slide.removeAttribute('aria-current');
      });
      bikeName.textContent = slides[current].dataset.bikeName;
      if (focus) slides[current].focus({ preventScroll: true });
    }

    stage.addEventListener('click', event => {
      // A completed swipe can still generate a click on the link it started on.
      if (event.detail > 0 && Date.now() < ignoreClickUntil) event.preventDefault();
    });
    carousel.querySelector('[data-hero-prev]').addEventListener('click', () => selectBike(current - 1));
    carousel.querySelector('[data-hero-next]').addEventListener('click', () => selectBike(current + 1));
    carousel.addEventListener('keydown', event => {
      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
      event.preventDefault();
      const direction = event.key === 'ArrowRight' ? 1 : -1;
      selectBike(current + direction, slides.includes(event.target));
    });
    stage.addEventListener('pointerdown', event => {
      if (event.pointerType !== 'touch' || !event.isPrimary) return;
      swipeStart = { id: event.pointerId, x: event.clientX, y: event.clientY };
      ignoreClickUntil = 0;
    });
    stage.addEventListener('pointercancel', () => { swipeStart = undefined; });
    stage.addEventListener('pointerup', event => {
      if (event.pointerId !== swipeStart?.id) return;
      const x = event.clientX - swipeStart.x;
      const y = event.clientY - swipeStart.y;
      swipeStart = undefined;
      if (Math.abs(x) < 36 || Math.abs(x) <= Math.abs(y)) return;
      ignoreClickUntil = Date.now() + 400;
      selectBike(current + (x < 0 ? 1 : -1));
    });

    selectBike(0);
    bikeName.parentElement.hidden = false;
  });
  document.querySelectorAll('[data-bike-gallery]').forEach(gallery => {
    const main = gallery.querySelector('[data-gallery-main]');
    const thumbnails = [...gallery.querySelectorAll('[data-gallery-thumb]')];
    const previous = gallery.querySelector('[data-gallery-prev]');
    const next = gallery.querySelector('[data-gallery-next]');
    if (!main || !previous || !next || !thumbnails.length) return;
    let current = 0;
    function selectPhoto(index, focus = false) {
      current = Math.max(0, Math.min(index, thumbnails.length - 1));
      const chosen = thumbnails[current];
      // A previous photo's srcset must never override the newly selected source.
      main.removeAttribute('srcset');
      main.removeAttribute('sizes');
      if (chosen.dataset.gallerySizes) main.sizes = chosen.dataset.gallerySizes;
      if (chosen.dataset.gallerySrcset) main.srcset = chosen.dataset.gallerySrcset;
      main.src = chosen.dataset.gallerySrc || chosen.href;
      main.alt = chosen.dataset.alt;
      thumbnails.forEach((thumbnail, i) => {
        if (i === current) thumbnail.setAttribute('aria-current', 'true');
        else thumbnail.removeAttribute('aria-current');
      });
      previous.disabled = current === 0;
      next.disabled = current === thumbnails.length - 1;
      gallery.querySelector('[data-gallery-announcement]').textContent = 'Photo ' + (current + 1) + ' of ' + thumbnails.length;
      chosen.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      if (focus) chosen.focus({ preventScroll: true });
    }
    previous.hidden = false;
    next.hidden = false;
    previous.disabled = true;
    previous.addEventListener('click', () => selectPhoto(current - 1));
    next.addEventListener('click', () => selectPhoto(current + 1));
    thumbnails.forEach((thumbnail, i) => thumbnail.addEventListener('click', event => {
      event.preventDefault();
      selectPhoto(i);
    }));
    gallery.querySelector('[data-gallery-thumbs]').addEventListener('keydown', event => {
      let target;
      if (event.key === 'ArrowLeft') target = current - 1;
      if (event.key === 'ArrowRight') target = current + 1;
      if (event.key === 'Home') target = 0;
      if (event.key === 'End') target = thumbnails.length - 1;
      if (target === undefined) return;
      event.preventDefault();
      selectPhoto(target, true);
    });
  });
  document.querySelectorAll('[data-fleet]').forEach(fleet => {
    const controls = fleet.querySelector('.vr-filters');
    const row = fleet.querySelector('.vr-bikes');
    const shelf = fleet.querySelector('.vr-shelf-controls');
    const previous = shelf?.querySelector('[data-shelf-prev]');
    const next = shelf?.querySelector('[data-shelf-next]');
    function updateShelf() {
      if (!shelf) return;
      const limit = row.scrollWidth - row.clientWidth;
      shelf.hidden = limit <= 1;
      previous.setAttribute('aria-disabled', String(row.scrollLeft < 2));
      next.setAttribute('aria-disabled', String(row.scrollLeft >= limit - 2));
    }
    if (shelf) {
      shelf.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || button.getAttribute('aria-disabled') === 'true') return;
        const card = row.querySelector('.vr-bike:not([hidden])');
        if (!card) return;
        const step = card.getBoundingClientRect().width + parseFloat(getComputedStyle(row).columnGap);
        row.scrollBy({ left: (button === previous ? -1 : 1) * step, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
      });
      row.addEventListener('scroll', updateShelf, { passive: true });
      if ('ResizeObserver' in window) {
        new ResizeObserver(updateShelf).observe(row);
      } else {
        window.addEventListener('resize', updateShelf);
        requestAnimationFrame(updateShelf);
      }
    }
    controls.hidden = false;
    controls.addEventListener('click', event => {
      const chosen = event.target.closest('[data-filter]');
      if (!chosen) return;
      const extra = row.querySelector('[data-fleet-extra]');
      if (extra) extra.replaceWith(extra.content);
      controls.querySelectorAll('button').forEach(btn => btn.setAttribute('aria-pressed', String(btn === chosen)));
      let count = 0;
      fleet.querySelectorAll('[data-tags]').forEach(card => {
        card.hidden = chosen.dataset.filter !== 'all' && !card.dataset.tags.split(' ').includes(chosen.dataset.filter);
        if (!card.hidden) {
          count++;
          if (shelf && count > 3) card.hidden = true;
        }
      });
      if (shelf) {
        row.scrollLeft = 0;
        updateShelf();
      }
      const prefix = shelf && count > 3 ? 'Showing 3 of ' : '';
      fleet.querySelector('output').textContent = prefix + count + ' bikes';
    });
  });
})();

(() => {
 const dialog = document.getElementById('vr-rent-dialog');
 if (!dialog?.showModal) return;
 document.querySelectorAll('[data-rent-contact]').forEach(link => link.addEventListener('click', event => {
  if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
  event.preventDefault();
  const name = link.dataset.bikeName;
  const message = 'Hi VietRide, I’d like to rent ' + (name ? 'the ' + name : 'a bike') + '. My dates are ';
  dialog.querySelector('[data-rent-whatsapp]').href = 'https://wa.me/84333578594?text=' + encodeURIComponent(message);
  dialog.querySelector('[data-rent-email]').href = 'mailto:hello@vietride.vn?subject=' + encodeURIComponent(name ? 'Bike rental: ' + name : 'Bike rental enquiry') + '&body=' + encodeURIComponent(message);
  dialog.showModal();
 }));
 dialog.querySelector('[data-close-contact]').addEventListener('click', () => dialog.close());
})();

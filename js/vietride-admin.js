(() => {
  function bindPicker(buttonId, fieldId, multiple) {
    const button = document.getElementById(buttonId);
    const field = document.getElementById(fieldId);
    if (!button || !field || !window.wp?.media) return;
    let picker;
    button.addEventListener('click', () => {
      if (!picker) {
        picker = wp.media({
          title: multiple ? 'Choose bike photos' : 'Choose a preview image',
          button: { text: multiple ? 'Add to gallery' : 'Use as preview' },
          library: { type: ['image/jpeg', 'image/png', 'image/webp'] },
          multiple,
        });
        picker.on('select', () => {
          const urls = picker.state().get('selection').map(image => image.get('url'));
          if (multiple) {
            const existing = field.value.split(/\r?\n/).map(url => url.trim()).filter(Boolean);
            field.value = [...new Set([...existing, ...urls])].join('\n');
          } else {
            field.value = urls[0] || '';
          }
          field.dispatchEvent(new Event('change', { bubbles: true }));
        });
      }
      picker.open();
    });
  }
  bindPicker('vr-choose-photos', 'images', true);
  bindPicker('vr-choose-preview', 'thumb', false);
})();

(() => {
  const gallery = document.getElementById('images');
  const cover = document.getElementById('thumb');
  const editor = document.getElementById('vr-gallery-editor');
  const preview = document.getElementById('vr-cover-preview');
  if (!gallery || !cover || !editor || !preview) return;

  function photos() {
    return [...new Set(gallery.value.split(/\r?\n/).map(url => url.trim()).filter(Boolean))];
  }
  function imageUrl(path) {
    try {
      const url = new URL(path, window.vrFleetMedia?.themeUrl || document.baseURI);
      return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
    } catch {
      return '';
    }
  }
  function savePhotos(urls) {
    gallery.value = urls.join('\n');
    gallery.dispatchEvent(new Event('change', { bubbles: true }));
  }
  function control(label, disabled, action) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'button';
    button.textContent = label;
    button.disabled = disabled;
    button.addEventListener('click', action);
    return button;
  }
  function render() {
    const urls = photos();
    const main = cover.value.trim() || urls[0] || '';
    preview.replaceChildren();
    editor.replaceChildren();
    if (main) {
      const image = document.createElement('img');
      image.src = imageUrl(main);
      image.alt = 'Current cover photo';
      preview.append(image);
    }
    urls.forEach((url, index) => {
      const card = document.createElement('div');
      card.className = 'vr-gallery-photo';
      const image = document.createElement('img');
      image.src = imageUrl(url);
      image.alt = 'Bike photo ' + (index + 1);
      const label = document.createElement('p');
      label.textContent = 'Photo ' + (index + 1) + (url === main ? ' · Cover photo' : '');
      const actions = document.createElement('div');
      actions.className = 'vr-photo-actions';
      actions.append(control('Set as main', url === main, () => {
        cover.value = url;
        savePhotos([url, ...urls.filter(item => item !== url)]);
      }));
      actions.append(control('Move earlier', index === 0, () => {
        [urls[index - 1], urls[index]] = [urls[index], urls[index - 1]];
        savePhotos(urls);
      }));
      actions.append(control('Move later', index === urls.length - 1, () => {
        [urls[index], urls[index + 1]] = [urls[index + 1], urls[index]];
        savePhotos(urls);
      }));
      actions.append(control('Remove', false, () => {
        const remaining = urls.filter(item => item !== url);
        if (cover.value.trim() === url) cover.value = remaining[0] || '';
        savePhotos(remaining);
      }));
      card.append(image, label, actions);
      editor.append(card);
    });
  }
  gallery.addEventListener('input', render);
  gallery.addEventListener('change', render);
  cover.addEventListener('input', render);
  cover.addEventListener('change', render);
  gallery.form.addEventListener('vr-bike-populated', render);
  render();
})();

(() => {
  const admin = document.getElementById('vr-fleet-admin');
  if (!admin || !window.fetch) return;

  const inventory = document.getElementById('vr-fleet-inventory');
  const tools = document.getElementById('vr-firebase-tools');
  const editor = document.getElementById('vr-bike-editor');
  const form = document.getElementById('vr-bike-form');
  const fields = document.getElementById('vr-bike-fields');
  const title = document.getElementById('vr-bike-editor-title');
  const note = document.getElementById('vr-duplicate-note');
  const close = document.getElementById('vr-close-editor');
  const bikeStatus = document.getElementById('vr-bike-status');
  const connectionStatus = document.getElementById('vr-connection-status');
  const inputs = form.elements;
  const filterMode = inputs.filter_mode;
  const filterOptions = [...form.querySelectorAll('input[name="fleet_filters[]"]')];
  const premiumSlugs = new Set(JSON.parse(form.dataset.premiumSlugs));
  const defaults = { type: 'Automatic', fuel: 'petrol', availability: 'on_request', published: true };
  let opener;
  let dirty = false;
  let filtersDirty = false;
  let pending = false;
  let suggestSlug = editor.dataset.mode === 'duplicate';
  let search = '';

  const rows = () => [...inventory.querySelectorAll('[data-bike]')];
  const record = row => JSON.parse(row.dataset.bike);
  const rowFor = slug => rows().find(row => record(row).slug === slug);
  const refreshPhotos = () => form.dispatchEvent(new Event('vr-bike-populated'));

  function setStatus(node, message, kind = '') {
    node.dataset.kind = kind;
    node.querySelector('p').textContent = message;
  }

  function uniqueSlug(base) {
    const taken = new Set(rows().map(row => record(row).slug));
    let slug = base;
    for (let suffix = 2; taken.has(slug); suffix++) slug = base + '-' + suffix;
    return slug;
  }

  function updateAutomaticFilters() {
    if (filterMode.value !== 'automatic') return;
    const automatic = {
      '50cc': inputs.fuel.value === 'petrol' && /^50\s*cc$/i.test(inputs.engine.value.trim()),
      electric: inputs.fuel.value === 'electric',
      scooter: inputs.type.value === 'Automatic',
      premium: premiumSlugs.has(inputs.slug.value),
      'semi-automatic': inputs.type.value === 'Semi-Automatic',
    };
    filterOptions.forEach(input => { input.checked = Boolean(automatic[input.value]); });
  }

  function populateEditorFilters(filters) {
    if (Array.isArray(filters)) {
      filterMode.value = 'custom';
      filterOptions.forEach(input => { input.checked = filters.includes(input.value); });
    } else {
      filterMode.value = 'automatic';
      updateAutomaticFilters();
    }
    filtersDirty = false;
  }

  function populate(bike = {}) {
    for (const input of fields.elements) {
      if (!input.name || input === filterMode || input.name === 'fleet_filters[]') continue;
      const value = bike[input.name] ?? defaults[input.name] ?? '';
      if (input.type === 'checkbox') input.checked = Boolean(value);
      else input.value = Array.isArray(value) ? value.join('\n') : value;
    }
    inputs.version.value = bike._version ?? '';
    populateEditorFilters(bike.fleet_filters);
    inputs.slug.readOnly = Boolean(bike._version);
    refreshPhotos();
  }

  function canLeave() {
    return !pending && (!dirty || window.confirm('Discard unsaved changes to this bike?'));
  }

  function showEditor(link) {
    if (!canLeave()) return;
    opener = link;
    const mode = link.dataset.editorMode;
    const row = link.closest('[data-bike]');
    const bike = row ? record(row) : {};
    if (mode === 'duplicate') {
      bike.slug = uniqueSlug(bike.slug + '-copy');
      bike._version = '';
      delete bike.fleet_filters;
      bike.published = false;
      bike.availability = 'on_request';
    }
    populate(bike);
    dirty = false;
    suggestSlug = mode === 'duplicate';
    note.hidden = !suggestSlug;
    title.textContent = mode === 'new' ? 'Add bike' : (suggestSlug ? 'Duplicate ' : 'Edit ') + bike.brand + ' ' + bike.name;
    setStatus(bikeStatus, '');
    editor.querySelectorAll('details').forEach(section => { section.open = false; });
    editor.hidden = false;
    const firstField = suggestSlug ? inputs.engine : inputs.name;
    firstField.focus({ preventScroll: true });
    if (suggestSlug) firstField.select();
    editor.scrollIntoView({ block: 'start' });
  }

  function hideEditor(restoreFocus) {
    dirty = false;
    editor.hidden = true;
    if (!restoreFocus) return;
    const updated = rowFor(inputs.slug.value);
    const editLink = updated && !updated.hidden ? updated.querySelector('[data-editor-mode="edit"]') : null;
    const original = opener?.isConnected && !opener.closest('[data-bike]')?.hidden ? opener : null;
    (original || editLink || inventory.querySelector('[data-editor-mode="new"]'))?.focus();
  }

  function filterInventory() {
    let visible = 0;
    const words = search.trim().toLowerCase().split(/\s+/);
    for (const row of rows()) {
      const { brand, name, engine, type, slug } = record(row);
      const text = [brand, name, engine, type, slug].join(' ').toLowerCase();
      row.hidden = !words.every(word => text.includes(word));
      if (!row.hidden) visible++;
    }
    const empty = inventory.querySelector('#vr-bike-empty');
    if (empty) empty.hidden = visible > 0;
  }

  function enableSearch() {
    const searchLabel = inventory.querySelector('#vr-bike-search-label');
    if (!searchLabel) return;
    searchLabel.hidden = false;
    searchLabel.querySelector('input').value = search;
    filterInventory();
  }

  function replaceBikeRow(bike, html) {
    const current = rowFor(bike.slug);
    const empty = inventory.querySelector('#vr-bike-empty');
    (current || empty)?.insertAdjacentHTML('beforebegin', html);
    current?.remove();
    filterInventory();
    return rowFor(bike.slug);
  }

  admin.addEventListener('click', event => {
    const link = event.target.closest('a[data-editor-mode], #vr-close-editor');
    if (!link || event.defaultPrevented || event.button !== 0 ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (link !== close) showEditor(link);
    else if (canLeave()) hideEditor(true);
  });
  inventory.addEventListener('input', event => {
    if (event.target.id !== 'vr-bike-search') return;
    search = event.target.value;
    filterInventory();
  });
  form.addEventListener('change', event => {
    dirty = true;
    if (event.target.name === 'fleet_filters[]') {
      filterMode.value = 'custom';
      filtersDirty = true;
    } else if (event.target === filterMode) {
      filtersDirty = true;
      updateAutomaticFilters();
    }
  });
  form.addEventListener('input', event => {
    dirty = true;
    if (event.target === inputs.slug) suggestSlug = false;
    if (suggestSlug && ['brand', 'name', 'engine'].includes(event.target.name)) {
      const base = [inputs.brand.value, inputs.name.value, inputs.engine.value].join(' ')
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
      if (base) inputs.slug.value = uniqueSlug(base);
    }
    if (['brand', 'name', 'engine', 'fuel', 'type', 'slug'].includes(event.target.name)) updateAutomaticFilters();
  });
  window.addEventListener('beforeunload', event => {
    if (!dirty) return;
    event.preventDefault();
    event.returnValue = '';
  });

  admin.addEventListener('submit', async event => {
    const submitted = event.target;
    const action = submitted.elements.vr_action?.value;
    if (!action) return;
    event.preventDefault();
    if (pending || (['settings', 'delete'].includes(action) && !editor.hidden && !canLeave())) return;
    if (action === 'delete' && !window.confirm('Delete ' + record(submitted.closest('[data-bike]')).brand + ' ' + record(submitted.closest('[data-bike]')).name + '? This removes the bike from the fleet. Photos will be kept.')) return;

    const savingBike = submitted === form;
    const savingFilters = action === 'filters';
    let status = savingFilters ? submitted.querySelector('[role="status"]') : (savingBike ? bikeStatus : connectionStatus);
    const data = new FormData(submitted);
    data.set('action', 'vr_firebase_admin');
    const button = event.submitter || submitted.querySelector('[type="submit"]');
    if (button.name) data.set(button.name, button.value);
    const hadSubmitFocus = document.activeElement === button;
    const controls = savingBike ? fields : (savingFilters ? submitted.querySelector('fieldset') : null);
    pending = true;
    button.disabled = true;
    submitted.setAttribute('aria-busy', 'true');
    if (controls) controls.disabled = true;
    setStatus(status, savingFilters ? 'Saving filters…' : (savingBike ? 'Saving bike…' : (action === 'delete' ? 'Deleting bike…' : 'Updating Firebase…')));

    try {
      const response = await fetch(admin.dataset.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' });
      const result = await response.json();
      const details = result.data ?? {};
      if (typeof details.inventory === 'string') {
        inventory.innerHTML = details.inventory;
        enableSearch();
      }
      if (details.bike && typeof details.row === 'string') {
        const updatedRow = replaceBikeRow(details.bike, details.row);
        if (savingFilters && updatedRow) status = updatedRow.querySelector('[role="status"]');
      }
      if (!result.success) {
        if (details.uploaded_photo && savingBike) {
          inputs.images.value = [inputs.images.value.trim(), details.uploaded_photo].filter(Boolean).join('\n');
          inputs.photo.value = '';
          refreshPhotos();
        }
        throw new Error(details.message || 'The action could not be completed. Try again.');
      }
      if (savingBike) {
        populate(details.bike);
        dirty = false;
        suggestSlug = false;
        title.textContent = 'Edit ' + details.bike.brand + ' ' + details.bike.name;
        note.hidden = true;
      } else if (savingFilters) {
        const { bike } = details;
        if (!editor.hidden && inputs.slug.value === bike.slug && inputs.version.value === data.get('version')) {
          inputs.version.value = bike._version;
          if (!filtersDirty) populateEditorFilters(bike.fleet_filters);
        }
      } else {
        if (typeof details.tools === 'string') tools.innerHTML = details.tools;
        if (action === 'settings' || action === 'delete') hideEditor(false);
      }
      setStatus(status, details.message, 'success');
    } catch (error) {
      setStatus(status, error instanceof SyntaxError || error instanceof TypeError
        ? 'WordPress did not return a usable response. Check your connection and try again.'
        : error.message, 'error');
      status.focus();
    } finally {
      if (controls) controls.disabled = false;
      button.disabled = false;
      submitted.removeAttribute('aria-busy');
      pending = false;
      if (hadSubmitFocus && document.activeElement === document.body) {
        (button.isConnected ? button : status).focus({ preventScroll: true });
      }
    }
  });

  enableSearch();
})();

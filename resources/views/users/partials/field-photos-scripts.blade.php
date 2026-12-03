    {{-- Field photos of the selected delineation (#fieldPhotos in workspace-map, viewer in partials field-photos).
         Inlined into workspace-scripts' <script>, so it shares mainMap, csrfToken, the drawing state and the panel
         helpers. selectDrawnFeature calls showFieldPhotos(feature); closing the panel calls hideFieldPhotos().
         Photos are read for their GPS on the server (FieldPhotoProcessor); one without GPS is placed by hand:
         "Place on map", then a click on the map (map clicks on areas are skipped while placing). --}}
    const fieldPhotoBaseUrl = @json(url('/delineations'));
    const FIELD_PHOTO_MAX_BYTES = {{ \App\Models\DelineationPhoto::MAX_UPLOAD_KB }} * 1024;
    const fieldPhotoLayer = L.layerGroup().addTo(mainMap);
    const fieldPhotoState = {
      delineationId: null,
      photos: [],
      canAdd: false,
      max: 0,
      request: 0,
      uploading: false,
      viewerIndex: -1,
      viewerTrigger: null,
      placing: null,
      activePinId: null,
    };

    function isPlacingFieldPhoto() {
      return fieldPhotoState.placing !== null;
    }

    const fieldPhotoEls = {
      section: document.getElementById('fieldPhotos'),
      count: document.getElementById('fieldPhotosCount'),
      empty: document.getElementById('fieldPhotosEmpty'),
      grid: document.getElementById('fieldPhotosGrid'),
      status: document.getElementById('fieldPhotosStatus'),
      addWrap: document.getElementById('fieldPhotosAddWrap'),
      addBtn: document.getElementById('fieldPhotosAddBtn'),
      input: document.getElementById('fieldPhotosInput'),
      viewer: document.getElementById('fieldPhotoViewer'),
      image: document.getElementById('fieldPhotoImage'),
      caption: document.getElementById('fieldPhotoCaption'),
      captionForm: document.getElementById('fieldPhotoCaptionForm'),
      captionInput: document.getElementById('fieldPhotoCaptionInput'),
      meta: document.getElementById('fieldPhotoMeta'),
      showOnMap: document.getElementById('fieldPhotoShowOnMap'),
      place: document.getElementById('fieldPhotoPlace'),
      here: document.getElementById('fieldPhotoHere'),
      editCaption: document.getElementById('fieldPhotoEditCaption'),
      remove: document.getElementById('fieldPhotoDelete'),
      close: document.getElementById('fieldPhotoClose'),
    };

    function fieldPhotoUrl(photoId = null) {
      const base = `${fieldPhotoBaseUrl}/${encodeURIComponent(fieldPhotoState.delineationId)}/photos`;
      return photoId === null ? base : `${base}/${encodeURIComponent(photoId)}`;
    }

    function setFieldPhotoStatus(message, isError = false) {
      const el = fieldPhotoEls.status;
      if (!el) return;
      el.hidden = !message;
      el.textContent = message || '';
      el.classList.toggle('is-error', !!isError);
    }

    function fieldPhotoPlaceText(photo) {
      if (photo.lat === null || photo.lng === null) return { text: 'No location yet', outside: false };
      if (photo.place === 'outside') {
        const distance = photo.distance_m >= 1000
          ? `${(photo.distance_m / 1000).toFixed(1)} km`
          : `${photo.distance_m} m`;
        return { text: `About ${distance} outside this area`, outside: true };
      }
      return {
        text: ({
          manual: 'Placed on the map, inside this area',
          device: 'Phone location when taken, inside this area',
        })[photo.location_source] || 'GPS from the photo, inside this area',
        outside: false,
      };
    }

    function formatFieldPhotoDate(value) {
      const date = value ? new Date(value) : null;
      if (!date || isNaN(date)) return null;
      return date.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
    }

    function renderFieldPhotoPins() {
      fieldPhotoLayer.clearLayers();
      fieldPhotoState.photos.forEach((photo, index) => {
        if (photo.lat === null || photo.lng === null) return;
        const classes = ['field-photo-pin'];
        if (photo.place === 'outside') classes.push('is-outside');
        if (photo.id === fieldPhotoState.activePinId) classes.push('is-active');
        const marker = L.marker([photo.lat, photo.lng], {
          icon: L.divIcon({
            className: '',
            html: `<div class="${classes.join(' ')}"><i class="bi bi-camera-fill" aria-hidden="true"></i></div>`,
            iconSize: [30, 30],
            iconAnchor: [15, 30],
          }),
          title: photo.caption || 'Field photo',
          alt: photo.caption || 'Field photo',
          riseOnHover: true,
          zIndexOffset: photo.id === fieldPhotoState.activePinId ? 1000 : 0,
        }).addTo(fieldPhotoLayer);
        marker.on('click', event => {
          if (event?.originalEvent) event.originalEvent.mangroveLayerClick = true;
          if (isPlacingFieldPhoto()) return;
          openFieldPhotoViewer(index);
        });
      });
    }

    function renderFieldPhotos() {
      const { photos, canAdd, max } = fieldPhotoState;
      const els = fieldPhotoEls;
      if (!els.section) return;
      els.count.textContent = photos.length ? (canAdd ? `${photos.length} of ${max}` : String(photos.length)) : '';
      els.empty.hidden = photos.length > 0;
      els.empty.textContent = canAdd
        ? 'No photos yet. Add photos from the site so the expert can see what is there.'
        : 'No photos yet.';
      els.grid.innerHTML = '';
      photos.forEach((photo, index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'field-photo-thumb';
        const place = fieldPhotoPlaceText(photo);
        const label = [photo.caption || 'Field photo', place.text].join('. ');
        button.setAttribute('aria-label', label);
        button.title = label;
        const img = document.createElement('img');
        img.src = photo.thumb_url;
        img.alt = '';
        img.loading = 'lazy';
        button.append(img);
        const badge = document.createElement('span');
        badge.className = 'field-photo-badge'
          + (photo.lat === null ? ' is-missing' : (place.outside ? ' is-outside' : ''));
        badge.innerHTML = photo.lat === null
          ? '<i class="bi bi-question-lg" aria-hidden="true"></i>'
          : (place.outside ? '<i class="bi bi-exclamation-lg" aria-hidden="true"></i>' : '<i class="bi bi-geo-alt-fill" aria-hidden="true"></i>');
        button.append(badge);
        button.addEventListener('click', () => openFieldPhotoViewer(index, button));
        els.grid.append(button);
      });
      if (fieldPhotoState.uploading) {
        const pending = document.createElement('div');
        pending.className = 'field-photo-thumb is-uploading';
        pending.innerHTML = '<i class="bi bi-arrow-repeat field-photo-spin" aria-hidden="true"></i>';
        els.grid.append(pending);
      }
      els.addWrap.hidden = !canAdd || (photos.length >= max && !fieldPhotoState.uploading);
      els.addBtn.classList.toggle('is-busy', fieldPhotoState.uploading);
      renderFieldPhotoPins();
    }

    async function loadFieldPhotos() {
      const requestId = ++fieldPhotoState.request;
      const delineationId = fieldPhotoState.delineationId;
      try {
        const response = await fetch(fieldPhotoUrl(), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
          cache: 'no-store',
        });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(body?.message || `HTTP ${response.status}`);
        if (requestId !== fieldPhotoState.request || delineationId !== fieldPhotoState.delineationId) return;
        fieldPhotoState.photos = Array.isArray(body.photos) ? body.photos : [];
        fieldPhotoState.canAdd = !!body.can_add;
        fieldPhotoState.max = Number(body.max) || 0;
        setFieldPhotoStatus('');
        renderFieldPhotos();
      } catch (error) {
        if (requestId !== fieldPhotoState.request) return;
        console.error('Unable to load the field photos.', error);
        setFieldPhotoStatus('The photos could not be loaded.', true);
      }
    }

    // Called by selectDrawnFeature: only saved areas that are being looked at (not edited) have photos.
    function showFieldPhotos(feature) {
      const editing = !!feature?.is_editing_boundary || !!feature?.is_editing_revision;
      if (!feature?.delineation_id || editing || !fieldPhotoEls.section) {
        hideFieldPhotos();
        return;
      }
      fieldPhotoEls.section.hidden = false;
      const id = Number(feature.delineation_id);
      if (fieldPhotoState.delineationId !== id) {
        cancelFieldPhotoPlacement();
        closeFieldPhotoViewer(false);
        fieldPhotoState.delineationId = id;
        fieldPhotoState.photos = [];
        fieldPhotoState.canAdd = false;
        fieldPhotoState.activePinId = null;
        fieldPhotoEls.grid.innerHTML = '';
        fieldPhotoEls.empty.hidden = true;
        fieldPhotoEls.addWrap.hidden = true;
        fieldPhotoEls.count.textContent = '';
        fieldPhotoLayer.clearLayers();
        setFieldPhotoStatus('Loading photos...');
      }
      // The same area again (e.g. after a map refresh): keep what is shown and fetch any new photos.
      if (!fieldPhotoState.uploading) loadFieldPhotos();
    }

    function hideFieldPhotos() {
      cancelFieldPhotoPlacement();
      closeFieldPhotoViewer(false);
      fieldPhotoState.request++;
      fieldPhotoState.delineationId = null;
      fieldPhotoState.photos = [];
      fieldPhotoState.activePinId = null;
      fieldPhotoLayer.clearLayers();
      if (fieldPhotoEls.section) fieldPhotoEls.section.hidden = true;
    }

    async function fieldPhotoRequest(url, options) {
      const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'X-Requested-With': 'XMLHttpRequest',
          ...(options.headers || {}),
        },
      });
      const body = await response.json().catch(() => ({}));
      if (!response.ok) {
        const firstError = body?.errors ? Object.values(body.errors).flat()[0] : null;
        throw new Error(firstError || body?.message
          || (response.status === 413 ? 'The photo is too large to upload.' : `The request failed (HTTP ${response.status}).`));
      }
      return body;
    }

    function replaceFieldPhoto(photo) {
      const index = fieldPhotoState.photos.findIndex(item => item.id === photo.id);
      if (index >= 0) fieldPhotoState.photos[index] = photo;
      return index;
    }

    async function uploadFieldPhotos(fileList) {
      const delineationId = fieldPhotoState.delineationId;
      if (!delineationId || fieldPhotoState.uploading) return;
      let files = Array.from(fileList || []);
      if (!files.length) return;

      const tooLarge = files.filter(file => file.size > FIELD_PHOTO_MAX_BYTES);
      files = files.filter(file => file.size <= FIELD_PHOTO_MAX_BYTES);
      if (tooLarge.length) {
        window.AppActions.notify(`${tooLarge.length === 1 ? `"${tooLarge[0].name}" is` : `${tooLarge.length} photos are`} larger than ${Math.round(FIELD_PHOTO_MAX_BYTES / 1048576)} MB and ${tooLarge.length === 1 ? 'was' : 'were'} skipped.`, 'error');
      }
      const room = Math.max(0, fieldPhotoState.max - fieldPhotoState.photos.length);
      if (files.length > room) {
        window.AppActions.notify(`This area can hold ${fieldPhotoState.max} photos: only the first ${room} will be added.`, 'error');
        files = files.slice(0, room);
      }
      if (!files.length) return;

      fieldPhotoState.uploading = true;
      const added = [];
      const failed = [];
      try {
        for (let i = 0; i < files.length; i++) {
          if (fieldPhotoState.delineationId !== delineationId) break; // another area was opened
          setFieldPhotoStatus(files.length > 1 ? `Uploading photo ${i + 1} of ${files.length}...` : 'Uploading the photo...');
          renderFieldPhotos();
          const form = new FormData();
          form.append('photo', files[i]);
          try {
            const body = await fieldPhotoRequest(fieldPhotoUrl(), { method: 'POST', body: form });
            if (body?.photo && fieldPhotoState.delineationId === delineationId) {
              fieldPhotoState.photos.unshift(body.photo);
              added.push(body.photo);
            }
          } catch (error) {
            failed.push(`${files[i].name}: ${error.message}`);
          }
        }
      } finally {
        fieldPhotoState.uploading = false;
      }
      if (fieldPhotoState.delineationId !== delineationId) return;
      setFieldPhotoStatus(failed.length ? failed.join('\n') : '', failed.length > 0);
      renderFieldPhotos();

      if (!added.length) return;
      const missing = added.filter(photo => photo.lat === null).length;
      const outside = added.filter(photo => photo.place === 'outside').length;
      let message = added.length === 1 ? 'Photo added.' : `${added.length} photos added.`;
      if (missing) {
        message += ` ${missing === 1 ? 'One has' : `${missing} have`} no location: open ${missing === 1 ? 'it' : 'each'} and choose Place on map.`;
      } else if (outside) {
        message += ` ${outside === 1 ? 'One was' : `${outside} were`} taken outside this area.`;
      }
      window.AppActions.notify(message, missing || outside ? 'error' : 'success');
    }

    fieldPhotoEls.input?.addEventListener('change', () => {
      const files = fieldPhotoEls.input.files;
      uploadFieldPhotos(files).finally(() => { fieldPhotoEls.input.value = ''; });
    });

    // Viewer
    function renderFieldPhotoViewer() {
      const photo = fieldPhotoState.photos[fieldPhotoState.viewerIndex];
      const els = fieldPhotoEls;
      if (!photo) {
        closeFieldPhotoViewer();
        return;
      }
      els.image.src = photo.url;
      els.image.alt = photo.caption || 'Field photo';
      els.caption.textContent = photo.caption || 'No caption';
      els.caption.classList.toggle('is-empty', !photo.caption);
      els.captionForm.hidden = true;

      const place = fieldPhotoPlaceText(photo);
      const parts = [];
      const taken = formatFieldPhotoDate(photo.taken_at);
      parts.push(`<span><i class="bi bi-clock" aria-hidden="true"></i> ${escapeHtml(taken ? `Taken ${taken}` : `Added ${formatFieldPhotoDate(photo.created_at) || ''}`)}</span>`);
      parts.push(`<span><i class="bi bi-person" aria-hidden="true"></i> ${escapeHtml(photo.uploaded_by)}</span>`);
      parts.push(`<span class="${place.outside ? 'is-outside' : ''}"><i class="bi ${place.outside ? 'bi-exclamation-triangle-fill' : 'bi-geo-alt'}" aria-hidden="true"></i> ${escapeHtml(place.text)}</span>`);
      if (fieldPhotoState.photos.length > 1) {
        parts.push(`<span>${fieldPhotoState.viewerIndex + 1} of ${fieldPhotoState.photos.length}</span>`);
      }
      els.meta.innerHTML = parts.join('');

      const located = photo.lat !== null && photo.lng !== null;
      els.showOnMap.hidden = !located;
      els.place.hidden = !photo.can_manage;
      els.place.querySelector('span').textContent = located ? 'Move on map' : 'Place on map';
      // Phones often drop a picked photo's GPS: on site, the device's own position is the next best thing.
      els.here.hidden = !photo.can_manage || located || !('geolocation' in navigator) || !window.isSecureContext;
      els.editCaption.hidden = !photo.can_manage;
      els.editCaption.querySelector('span').textContent = photo.caption ? 'Edit caption' : 'Add caption';
      els.remove.hidden = !photo.can_manage;
      els.viewer.querySelectorAll('.field-photo-nav').forEach(btn => {
        btn.hidden = fieldPhotoState.photos.length < 2;
      });
    }

    function openFieldPhotoViewer(index, trigger = null) {
      if (!fieldPhotoState.photos[index] || !fieldPhotoEls.viewer) return;
      fieldPhotoState.viewerIndex = index;
      fieldPhotoState.viewerTrigger = trigger || document.activeElement;
      fieldPhotoEls.viewer.hidden = false;
      renderFieldPhotoViewer();
      fieldPhotoEls.close.focus();
    }

    function closeFieldPhotoViewer(restoreFocus = true) {
      if (!fieldPhotoEls.viewer || fieldPhotoEls.viewer.hidden) return;
      fieldPhotoEls.viewer.hidden = true;
      fieldPhotoEls.image.removeAttribute('src');
      fieldPhotoState.viewerIndex = -1;
      const trigger = fieldPhotoState.viewerTrigger;
      fieldPhotoState.viewerTrigger = null;
      if (restoreFocus && trigger && document.contains(trigger)) trigger.focus?.();
    }

    function stepFieldPhotoViewer(step) {
      const count = fieldPhotoState.photos.length;
      if (count < 2 || fieldPhotoState.viewerIndex < 0) return;
      fieldPhotoState.viewerIndex = (fieldPhotoState.viewerIndex + step + count) % count;
      renderFieldPhotoViewer();
    }

    fieldPhotoEls.close?.addEventListener('click', () => closeFieldPhotoViewer());
    fieldPhotoEls.viewer?.addEventListener('click', event => {
      if (event.target === fieldPhotoEls.viewer) closeFieldPhotoViewer();
    });
    fieldPhotoEls.viewer?.querySelectorAll('.field-photo-nav').forEach(btn => {
      btn.addEventListener('click', () => stepFieldPhotoViewer(Number(btn.dataset.step)));
    });
    document.addEventListener('keydown', event => {
      if (isPlacingFieldPhoto() && event.key === 'Escape') {
        cancelFieldPhotoPlacement();
        return;
      }
      if (!fieldPhotoEls.viewer || fieldPhotoEls.viewer.hidden) return;
      if (event.target?.closest?.('textarea, input')) return;
      if (event.key === 'Escape') closeFieldPhotoViewer();
      else if (event.key === 'ArrowLeft') stepFieldPhotoViewer(-1);
      else if (event.key === 'ArrowRight') stepFieldPhotoViewer(1);
    });

    function isSmallScreenPanel() {
      return window.matchMedia('(max-width: 720px)').matches;
    }

    fieldPhotoEls.showOnMap?.addEventListener('click', () => {
      const photo = fieldPhotoState.photos[fieldPhotoState.viewerIndex];
      if (!photo || photo.lat === null) return;
      closeFieldPhotoViewer(false);
      fieldPhotoState.activePinId = photo.id;
      renderFieldPhotoPins();
      if (isSmallScreenPanel()) collapseRightPanel();
      mainMap.flyTo([photo.lat, photo.lng], Math.max(mainMap.getZoom(), 18), { duration: 0.8 });
    });

    fieldPhotoEls.editCaption?.addEventListener('click', () => {
      const photo = fieldPhotoState.photos[fieldPhotoState.viewerIndex];
      if (!photo) return;
      fieldPhotoEls.captionForm.hidden = false;
      fieldPhotoEls.captionInput.value = photo.caption || '';
      fieldPhotoEls.captionInput.focus();
    });

    fieldPhotoEls.captionForm?.addEventListener('submit', async event => {
      event.preventDefault();
      const photo = fieldPhotoState.photos[fieldPhotoState.viewerIndex];
      if (!photo) return;
      const button = fieldPhotoEls.captionForm.querySelector('button[type="submit"]');
      await window.AppActions.run({
        button,
        busyLabel: 'Saving...',
        successMessage: 'Caption saved.',
        errorMessage: 'The caption could not be saved.',
        task: async () => {
          const body = await fieldPhotoRequest(fieldPhotoUrl(photo.id), {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ caption: fieldPhotoEls.captionInput.value }),
          });
          replaceFieldPhoto(body.photo);
          renderFieldPhotos();
          renderFieldPhotoViewer();
        },
      });
    });

    fieldPhotoEls.remove?.addEventListener('click', async () => {
      const photo = fieldPhotoState.photos[fieldPhotoState.viewerIndex];
      if (!photo) return;
      await window.AppActions.run({
        confirm: {
          title: 'Delete this photo?',
          message: 'It is removed from this area for everyone.',
          confirmLabel: 'Delete photo',
          tone: 'danger',
        },
        button: fieldPhotoEls.remove,
        busyLabel: 'Deleting...',
        successMessage: 'Photo deleted.',
        errorMessage: 'The photo could not be deleted.',
        task: async () => {
          await fieldPhotoRequest(fieldPhotoUrl(photo.id), { method: 'DELETE' });
          fieldPhotoState.photos = fieldPhotoState.photos.filter(item => item.id !== photo.id);
          renderFieldPhotos();
          if (!fieldPhotoState.photos.length) {
            closeFieldPhotoViewer();
          } else {
            fieldPhotoState.viewerIndex = Math.min(fieldPhotoState.viewerIndex, fieldPhotoState.photos.length - 1);
            renderFieldPhotoViewer();
          }
        },
      });
    });

    // Placing a photo by hand: the next click on the map sets where it was taken.
    function cancelFieldPhotoPlacement() {
      if (!fieldPhotoState.placing) return;
      fieldPhotoState.placing = null;
      document.body.classList.remove('field-photo-placing');
      document.getElementById('fieldPhotoPlaceBanner')?.remove();
    }

    fieldPhotoEls.place?.addEventListener('click', () => {
      const photo = fieldPhotoState.photos[fieldPhotoState.viewerIndex];
      if (!photo) return;
      if (drawingMode || boundaryEdit || isEditingRejectedRevision) {
        window.AppActions.notify('Finish drawing or editing first, then place the photo.', 'error');
        return;
      }
      closeFieldPhotoViewer(false);
      fieldPhotoState.placing = photo;
      document.body.classList.add('field-photo-placing');
      const banner = document.createElement('div');
      banner.id = 'fieldPhotoPlaceBanner';
      banner.className = 'field-photo-place-banner';
      banner.setAttribute('role', 'status');
      banner.innerHTML = '<i class="bi bi-pin-map-fill" aria-hidden="true"></i><span>Click the map where this photo was taken</span>';
      const cancel = document.createElement('button');
      cancel.type = 'button';
      cancel.textContent = 'Cancel';
      cancel.addEventListener('click', event => {
        event.stopPropagation();
        cancelFieldPhotoPlacement();
      });
      banner.append(cancel);
      L.DomEvent.disableClickPropagation(banner);
      mainMap.getContainer().parentElement?.append(banner);
      if (isSmallScreenPanel()) collapseRightPanel();
    });

    async function saveFieldPhotoLocation(photo, lat, lng) {
      const body = await fieldPhotoRequest(fieldPhotoUrl(photo.id), {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ latitude: lat, longitude: lng }),
      });
      replaceFieldPhoto(body.photo);
      fieldPhotoState.activePinId = body.photo.id;
      renderFieldPhotos();
      window.AppActions.notify(body.photo.place === 'outside'
        ? 'Photo placed. That spot is outside this area.'
        : 'Photo placed on the map.', body.photo.place === 'outside' ? 'error' : 'success');
      return body.photo;
    }

    mainMap.on('click', async event => {
      const photo = fieldPhotoState.placing;
      if (!photo) return;
      if (event?.originalEvent) event.originalEvent.mangroveLayerClick = true;
      cancelFieldPhotoPlacement();
      try {
        await saveFieldPhotoLocation(photo, event.latlng.lat, event.latlng.lng);
      } catch (error) {
        window.AppActions.notify(error.message || 'The photo could not be placed.', 'error');
      }
    });

    fieldPhotoEls.here?.addEventListener('click', async () => {
      const photo = fieldPhotoState.photos[fieldPhotoState.viewerIndex];
      if (!photo) return;
      await window.AppActions.run({
        button: fieldPhotoEls.here,
        busyLabel: 'Finding you...',
        errorMessage: error => error?.code === 1
          ? 'Location access is turned off for this site. Allow it in the browser, or use Place on map.'
          : (error?.message || 'Your location could not be found. Use Place on map instead.'),
        task: async () => {
          const position = await new Promise((resolve, reject) => navigator.geolocation.getCurrentPosition(
            resolve, reject, { enableHighAccuracy: true, timeout: 20000, maximumAge: 60000 }));
          await saveFieldPhotoLocation(photo, position.coords.latitude, position.coords.longitude);
          if (fieldPhotoState.viewerIndex >= 0) renderFieldPhotoViewer();
        },
      });
    });

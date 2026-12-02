    {{-- Shared Leaflet base map: tile layers, drone imagery, resize handling, locate control and layer menus.
         Inlined into a page <script> that has already defined `csrfToken`; defines `mainMap`, `curBase` and the base layers. --}}
    const droneImageryIndexUrl = @json(route('drone-imagery.index'));
    const droneImageryStatusUrl = @json(url('/drone-imagery'));

    // Highest zoom the map allows. Base maps and drone imagery are upscaled past their native zoom
    // up to this level so the map never goes blank when zooming in close to a GeoTIFF.
    const MAP_MAX_ZOOM = 22;
    const tileLayerOpts = {
      updateWhenZooming: true,
      updateWhenIdle: false,
      keepBuffer: 3,
      maxZoom: MAP_MAX_ZOOM,
    };
    // Viewing height for mangrove identification. Change this value to adjust later.
    const MANGROVE_VIEW_HEIGHT_FT = 400;
    const FEET_TO_METERS = 0.3048;
    const EARTH_CIRCUMFERENCE_M = 40075016.686;

    function zoomForViewHeightFt(heightFt, lat) {
      const heightM = Math.max(Number(heightFt) * FEET_TO_METERS, 1);
      const latRad = (Number(lat) || 0) * Math.PI / 180;
      return Math.log2((EARTH_CIRCUMFERENCE_M * Math.cos(latRad)) / heightM);
    }

    // On phones with a fractional devicePixelRatio, Leaflet tiles render with hairline seams between them.
    // Grow each tile by 1px so neighbours overlap. Patched once on the prototype so every map on the page gets it.
    // leaflet.css sets `mix-blend-mode: plus-lighter` on tiles, which would add the overlapping rows together
    // and draw brighter lines, so tiles are switched back to normal blending.
    if (!L.GridLayer.prototype._seamFixApplied) {
      const tileSeamStyle = document.createElement('style');
      tileSeamStyle.textContent = '.leaflet-container img.leaflet-tile { mix-blend-mode: normal !important; }';
      document.head.appendChild(tileSeamStyle);

      const originalInitTile = L.GridLayer.prototype._initTile;
      L.GridLayer.include({
        _seamFixApplied: true,
        _initTile(tile) {
          originalInitTile.call(this, tile);
          const tileSize = this.getTileSize();
          tile.style.width = `${tileSize.x + 1}px`;
          tile.style.height = `${tileSize.y + 1}px`;
        },
      });
    }

    // Esri imagery returns "Map data not yet available" placeholder tiles at z19 in many rural/coastal
    // areas, so cap its native zoom at 18 and let Leaflet upscale beyond that instead.
    const satL = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
      ...tileLayerOpts,
      maxNativeZoom: 18,
    });
    const osmL = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      ...tileLayerOpts,
      maxNativeZoom: 19,
    });
    const topoL = L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
      ...tileLayerOpts,
      maxNativeZoom: 17,
    });
    const mangroveL = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
      ...tileLayerOpts,
      maxNativeZoom: 18,
    });
    const baseLayers = {
      sat: satL,
      osm: osmL,
      topo: topoL,
      mangrove: mangroveL,
    };
    let curBase = satL;
    let mainMap = L.map('mainMap', {
      zoomControl: true,
      preferCanvas: true,
      maxZoom: MAP_MAX_ZOOM,
      layers: [satL],
    }).setView([10.358, 124.973], 13);

    // "Loading map…" over the map until the first imagery tiles arrive (they come from Esri and can be slow
    // on a weak connection). Removed once they load, and after a while regardless, so it never stays.
    (function showMapLoading() {
      const container = mainMap.getContainer();
      const style = document.createElement('style');
      style.textContent = `
        .map-loading { position: absolute; inset: 0; z-index: 900; display: flex; align-items: center; justify-content: center;
          background: var(--bg-eef3ef, #eef3ef); transition: opacity .35s ease; pointer-events: none; }
        .map-loading.is-done { opacity: 0; }
        .map-loading-card { display: flex; align-items: center; gap: 10px; padding: 10px 16px; border-radius: 999px;
          background: var(--bg-ffffff, #ffffff); color: var(--fg-2f4a3a, #2f4a3a); font: 700 13px 'Manrope', sans-serif;
          box-shadow: 0 6px 18px rgba(15, 40, 25, .15); }
        .map-loading-spinner { width: 16px; height: 16px; border-radius: 50%; border: 2px solid rgba(30, 158, 98, .25);
          border-top-color: #1e9e62; animation: map-loading-spin .8s linear infinite; }
        @keyframes map-loading-spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .map-loading-spinner { animation-duration: 2.4s; } }`;
      document.head.appendChild(style);

      const overlay = document.createElement('div');
      overlay.className = 'map-loading';
      overlay.setAttribute('role', 'status');
      overlay.innerHTML = '<div class="map-loading-card"><span class="map-loading-spinner" aria-hidden="true"></span>Loading map…</div>';
      container.appendChild(overlay);

      let finished = false;
      function finish() {
        if (finished) return;
        finished = true;
        overlay.classList.add('is-done');
        setTimeout(() => overlay.remove(), 400);
      }
      satL.once('load', finish);
      mainMap.once('baselayerchange', finish);
      setTimeout(finish, 12000);
    })();

    @include('partials.map-place-labels')
    attachPlaceLabels(mainMap, [satL, mangroveL]);

    const droneImageryLayersElement = document.getElementById('droneImageryLayers');
    const droneImageryMessageElement = document.getElementById('droneImageryMessage');
    const droneImageryTileLayers = new Map();

    function showDroneImageryMessage(message, isError = false) {
      if (!droneImageryMessageElement) return;
      droneImageryMessageElement.textContent = message;
      droneImageryMessageElement.style.color = isError ? '#b42318' : '#4c6b5d';
    }

    function addDroneImageryTileLayer(layer) {
      if (!layer.tile_url || !layer.bounds) return null;
      // Re-confirming edits rebuilds the tiles (and may crop or move the extent), so key on the build time.
      const version = layer.processed_at || '';
      const opacity = Number(layer.display_opacity) || 0.78;
      const existing = droneImageryTileLayers.get(layer.id);
      if (existing && existing.options.droneVersion === version) {
        existing.setOpacity(opacity);
        return existing;
      }
      const wasShown = existing ? mainMap.hasLayer(existing) : false;
      if (existing && wasShown) mainMap.removeLayer(existing);

      const bounds = L.latLngBounds(
        [layer.bounds.south, layer.bounds.west],
        [layer.bounds.north, layer.bounds.east]
      );
      // Drone tiles come through Laravel (auth-checked), so avoid the request burst of loading
      // every intermediate zoom level during the zoom animation; load once the zoom settles.
      const tileLayer = L.tileLayer(`${layer.tile_url}${layer.tile_url.includes('?') ? '&' : '?'}v=${encodeURIComponent(version)}`, {
        droneVersion: version,
        opacity,
        bounds,
        minNativeZoom: layer.zoom_min,
        maxNativeZoom: layer.zoom_max,
        maxZoom: MAP_MAX_ZOOM,
        updateWhenZooming: false,
        updateWhenIdle: true,
        keepBuffer: 2,
        zIndex: 5,
      });
      droneImageryTileLayers.set(layer.id, tileLayer);
      if (wasShown) tileLayer.addTo(mainMap);
      return tileLayer;
    }

    let droneSegmentationPollTimer = null;

    // layer.auto_show: published imagery (an expert's, or a resident's whose delineation an expert approved;
    // the delineation itself is drawn with the other delineations), and for experts, resident imagery under
    // review. Turned on once per page load, so unticking it is not undone by the status poll.
    const droneAutoShownTiles = new Set();

    function isDroneSegmenting(layer) {
      return ['queued', 'processing'].includes(layer.segmentation_status);
    }

    // Genus classification (ClassifyDroneImagery): runs after the mangrove areas are ready.
    function isDroneClassifying(layer) {
      return ['queued', 'processing'].includes(layer.classification_status);
    }

    // Upload → prepare preview (ProcessDroneImagery) → AI detection (SegmentDroneImagery) → owner review
    // in the editor → apply edits & tile (FinalizeDroneImagery; AI re-runs on the edited raster) → ready.
    const DRONE_PIPELINE_STEPS = ['Upload', 'Prepare', 'AI detection', 'Review', 'Tile', 'Ready'];
    const droneProgressChip = document.getElementById('droneImageryProgressChip');
    let droneOwnedLayers = [];
    let pendingDroneActivationId = null; // freshly uploaded or confirmed layer to show once it is ready

    // Deleting imagery also deletes the delineation submitted from it; the confirmation says so.
    function droneDelineationNote(layer) {
      const state = { approved: 'approved', pending: 'pending', rejected: 'rejected' }[layer.review_state];
      return state ? `, plus its ${state} delineation on the map,` : '';
    }

    // Server-side work in progress (polled). awaiting_review is not here: it waits for the owner.
    function dronePipelineStage(layer) {
      if (layer.status === 'queued') return { step: 1, label: 'Waiting to prepare the preview…' };
      if (layer.status === 'processing') return { step: 1, label: 'Stitching imagery and preparing the preview…' };
      if (layer.status === 'awaiting_review' && layer.segmentation_status === 'queued') return { step: 2, label: 'Waiting for AI mangrove detection…' };
      if (layer.status === 'awaiting_review' && layer.segmentation_status === 'processing') return { step: 2, label: 'Detecting mangroves with AI for your review…' };
      if (layer.status === 'finalizing') return { step: 4, label: 'Applying your edits & tiling…' };
      if (layer.status === 'ready' && layer.segmentation_status === 'queued') return { step: 5, label: 'Waiting for AI mangrove detection…' };
      if (layer.status === 'ready' && layer.segmentation_status === 'processing') return { step: 5, label: 'Detecting mangroves with AI…' };
      if (layer.status === 'ready' && isDroneClassifying(layer)) return { step: 5, label: 'Detecting the genus with AI…' };
      return null;
    }

    // The panel offers only View and Delete; reviewing and editing happen on the Drone Upload page.
    function buildDroneViewButton(layer) {
      const view = document.createElement('button');
      view.type = 'button';
      view.className = 'drone-imagery-ai-button';
      view.textContent = 'View';
      view.title = 'Show this imagery on the map and zoom to it';
      view.addEventListener('click', () => {
        const tileLayer = droneImageryTileLayers.get(layer.id);
        if (!tileLayer) return;
        if (!mainMap.hasLayer(tileLayer)) tileLayer.addTo(mainMap);
        const checkbox = view.closest('.drone-imagery-layer')?.querySelector('input[type="checkbox"]');
        if (checkbox) checkbox.checked = true;
        zoomToDroneImagery(layer, tileLayer);
        document.getElementById('droneImageryMenu')?.classList.remove('show');
      });
      return view;
    }

    function buildDronePipelineTracker(stage) {
      const tracker = document.createElement('span');
      tracker.className = 'drone-pipeline';
      const steps = document.createElement('span');
      steps.className = 'drone-pipeline-steps';
      DRONE_PIPELINE_STEPS.forEach((title, index) => {
        const step = document.createElement('span');
        step.className = `drone-pipeline-step${index < stage.step ? ' done' : ''}${index === stage.step ? ' active' : ''}`;
        step.textContent = title;
        steps.appendChild(step);
      });
      const track = document.createElement('span');
      track.className = 'drone-progress-chip-track is-indeterminate';
      track.setAttribute('role', 'progressbar');
      track.setAttribute('aria-label', stage.label);
      const fill = document.createElement('span');
      fill.className = 'drone-progress-chip-fill';
      track.appendChild(fill);
      const label = document.createElement('span');
      label.className = 'drone-imagery-layer-state';
      label.textContent = stage.label;
      tracker.append(steps, track, label);
      return tracker;
    }

    function updateDroneProgressChip() {
      if (!droneProgressChip) return;
      const label = droneProgressChip.querySelector('.drone-progress-chip-label');
      const track = droneProgressChip.querySelector('.drone-progress-chip-track');
      const fill = droneProgressChip.querySelector('.drone-progress-chip-fill');

      const pending = droneOwnedLayers
        .map(layer => ({ layer, stage: dronePipelineStage(layer) }))
        .filter(item => item.stage);
      if (!pending.length) {
        droneProgressChip.hidden = true;
        return;
      }

      const [first] = pending;
      label.textContent = `${first.layer.name}: ${first.stage.label}${pending.length > 1 ? ` (+${pending.length - 1} more)` : ''}`;
      track.classList.add('is-indeterminate');
      track.removeAttribute('aria-valuenow');
      fill.style.width = '';
      droneProgressChip.hidden = false;
    }

    if (droneProgressChip) {
      const openDronePanel = event => {
        event.stopPropagation();
        if (!document.getElementById('droneImageryMenu')?.classList.contains('show')) {
          window.toggleDroneImageryMenu?.();
        }
      };
      droneProgressChip.addEventListener('click', openDronePanel);
      droneProgressChip.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          openDronePanel(event);
        }
      });
    }

    function droneSegmentationSummary(layer) {
      switch (layer.segmentation_status) {
        case 'failed': return `AI segmentation failed: ${layer.segmentation_error || 'unknown error'}`;
        case 'ready': {
          const stats = layer.segmentation_stats || {};
          const area = Number(stats.mangrove_area_ha || 0).toFixed(2);
          const coverage = Number(stats.mangrove_coverage_percent || 0).toFixed(1);
          return stats.edited
            ? `Mangrove areas (corrected by the uploader): ${area} ha`
            : `AI extent: ${area} ha mangrove (${coverage}% of surveyed area)`;
        }
        default: return 'AI segmentation not run yet';
      }
    }

    // Status line under a ready layer: the pipeline step while the AI runs, else the mangrove area found.
    function buildDroneAiStatus(layer) {
      const stage = dronePipelineStage(layer);
      if (stage) return buildDronePipelineTracker(stage);
      const summary = document.createElement('span');
      summary.className = 'drone-imagery-layer-state';
      summary.textContent = droneSegmentationSummary(layer);
      return summary;
    }

    // Move the map onto the imagery at a zoom the GeoTIFF actually has tiles for.
    function zoomToDroneImagery(layer, tileLayer) {
      const bounds = tileLayer.options.bounds;
      if (!bounds || !bounds.isValid()) return;
      const fitZoom = mainMap.getBoundsZoom(bounds, false, L.point(40, 40));
      const targetZoom = Math.min(
        Math.max(fitZoom, Number(layer.zoom_min) || 0),
        Number(layer.zoom_max) || MAP_MAX_ZOOM,
        MAP_MAX_ZOOM
      );
      mainMap.flyTo(bounds.getCenter(), targetZoom, { duration: 0.8 });
    }

    function renderDroneImageryLayers(layers, activateLayerId = null) {
      if (!droneImageryLayersElement) return;
      droneImageryLayersElement.replaceChildren();

      layers.forEach(layer => {
        const row = document.createElement('div');
        row.className = 'drone-imagery-layer';
        row.dataset.layerId = layer.id;
        const checkbox = document.createElement('input');
        checkbox.setAttribute('aria-label', `Show ${layer.name}`);
        checkbox.type = 'checkbox';
        checkbox.disabled = layer.status !== 'ready';

        const info = document.createElement('span');
        info.className = 'drone-imagery-layer-info';
        const name = document.createElement('span');
        name.className = 'drone-imagery-layer-name';
        name.textContent = layer.name;
        const state = document.createElement('span');
        state.className = 'drone-imagery-layer-state';
        const kind = layer.source_type === 'batch' ? 'Mosaic' : 'GeoTIFF';
        if (layer.status === 'ready') {
          state.textContent = `${kind} · zoom ${layer.zoom_min}–${layer.zoom_max}${layer.has_pending_edits ? ' · saved edits not applied yet' : ''}`;
        } else if (layer.status === 'failed') {
          state.textContent = `Processing failed: ${layer.error_message || 'unknown error'}`;
        } else if (layer.status === 'awaiting_review') {
          state.textContent = isDroneSegmenting(layer)
            ? `${kind} · the AI is detecting mangroves so you can review the result.`
            : `${kind} · ready for review on the Drone Upload page.`;
        } else {
          state.textContent = `${kind} · processing on the server`;
        }
        const uploader = document.createElement('span');
        uploader.className = 'drone-imagery-layer-state';
        uploader.textContent = `Uploaded by ${layer.uploaded_by || 'Unknown user'}`;
        info.append(name, state, uploader);
        if (layer.status === 'ready') {
          info.appendChild(buildDroneAiStatus(layer));
          const actions = document.createElement('span');
          actions.className = 'drone-imagery-ai-actions';
          actions.appendChild(buildDroneViewButton(layer));
          info.appendChild(actions);
        } else {
          const stage = dronePipelineStage(layer);
          if (stage) info.appendChild(buildDronePipelineTracker(stage));
        }
        const removeButton = document.createElement('button');
        removeButton.type = 'button';
        removeButton.className = 'drone-imagery-layer-remove';
        removeButton.textContent = layer.is_owner ? 'Delete' : 'Remove';
        removeButton.setAttribute(
          'aria-label',
          layer.is_owner ? `Delete ${layer.name}` : `Remove ${layer.name} from your map`
        );
        removeButton.disabled = layer.is_owner && (['queued', 'processing', 'finalizing'].includes(layer.status) || isDroneSegmenting(layer) || isDroneClassifying(layer));
        removeButton.title = removeButton.disabled
          ? 'Wait until processing finishes before deleting this layer.'
          : (layer.is_owner ? 'Delete this TIFF layer and its files' : 'Hide this shared layer from your map');
        removeButton.addEventListener('click', async () => {
          // Confirmation → Processing → Success or Error (partials.action-feedback); messages use the panel's line.
          const outcome = await window.AppActions.run({
            confirm: layer.is_owner
              ? { title: 'Delete this record?', message: `"${layer.name}" and its TIFF files${droneDelineationNote(layer)} are permanently deleted. This cannot be undone.`, confirmLabel: 'Delete', tone: 'danger' }
              : { title: 'Remove this item?', message: `"${layer.name}" is hidden from your map. The owner keeps it.`, confirmLabel: 'Remove', tone: 'danger' },
            button: removeButton,
            busyLabel: layer.is_owner ? 'Deleting...' : 'Removing...',
            errorMessage: false,
            task: async () => {
              const response = await fetch(`${droneImageryStatusUrl}/${encodeURIComponent(layer.id)}`, {
                method: 'DELETE',
                headers: {
                  Accept: 'application/json',
                  'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
              });
              const payload = await response.json().catch(() => ({}));
              if (!response.ok) {
                throw new Error(payload.message || 'Unable to remove this TIFF layer.');
              }

              const activeTileLayer = droneImageryTileLayers.get(layer.id);
              if (activeTileLayer && mainMap.hasLayer(activeTileLayer)) mainMap.removeLayer(activeTileLayer);
              droneImageryTileLayers.delete(layer.id);
              await loadDroneImageryLayers();
              // Its delineation was deleted with it: redraw the map's delineations (workspace pages only).
              if (payload.deleted_delineations && typeof refreshMapKeepingView === 'function') refreshMapKeepingView();
            },
          });
          if (outcome.status === 'done') {
            showDroneImageryMessage(layer.is_owner
              ? (layer.review_state ? 'TIFF layer and its delineation deleted.' : 'TIFF layer deleted.')
              : 'Shared TIFF layer removed from your map.');
          } else if (outcome.status === 'failed') {
            showDroneImageryMessage(outcome.error.message || 'Unable to remove this TIFF layer.', true);
          }
        });
        row.append(checkbox, info, removeButton);
        droneImageryLayersElement.appendChild(row);

        if (layer.status !== 'ready') return;

        const tileLayer = addDroneImageryTileLayer(layer);
        if (!tileLayer) return;

        if (layer.auto_show && !droneAutoShownTiles.has(layer.id)) {
          droneAutoShownTiles.add(layer.id);
          if (!mainMap.hasLayer(tileLayer)) tileLayer.addTo(mainMap);
        }

        checkbox.checked = mainMap.hasLayer(tileLayer) || Number(activateLayerId) === Number(layer.id);
        checkbox.addEventListener('change', () => {
          if (checkbox.checked) {
            tileLayer.addTo(mainMap);
            zoomToDroneImagery(layer, tileLayer);
          } else {
            mainMap.removeLayer(tileLayer);
          }
        });

        if (Number(activateLayerId) === Number(layer.id)) {
          tileLayer.addTo(mainMap);
          zoomToDroneImagery(layer, tileLayer);
        }
      });
    }

    async function loadDroneImageryLayers(activateLayerId = null) {
      if (!droneImageryLayersElement) return [];
      const response = await fetch(droneImageryIndexUrl, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const payload = await response.json();
      if (!response.ok || !Array.isArray(payload.layers)) {
        throw new Error(payload.message || 'Unable to load your drone imagery layers.');
      }

      // Show a freshly uploaded layer on the map as soon as its tiles are ready.
      let activateId = activateLayerId;
      if (pendingDroneActivationId !== null) {
        const target = payload.layers.find(layer => Number(layer.id) === Number(pendingDroneActivationId));
        if (!target) {
          pendingDroneActivationId = null;
        } else if (target.status === 'ready') {
          pendingDroneActivationId = null;
          activateId = target.id;
          showDroneImageryMessage(`"${target.name}" is ready and displayed on the map.${isDroneSegmenting(target) ? ' AI mangrove segmentation is running in the background.' : ''}`);
        } else if (target.status === 'awaiting_review' && !isDroneSegmenting(target)) {
          pendingDroneActivationId = null;
          showDroneImageryMessage(`"${target.name}" is ready for review. Open it on the Drone Upload page to remove non-mangrove areas before it is placed on the map.`);
        } else if (target.status === 'failed') {
          pendingDroneActivationId = null;
          showDroneImageryMessage(target.error_message || 'Raster processing failed.', true);
        }
      }

      renderDroneImageryLayers(payload.layers, activateId);
      // The map's year slider (map-timeline-scripts) counts these and hides the ones uploaded after its year.
      window.onDroneImageryLayers?.(payload.layers);
      droneOwnedLayers = payload.layers.filter(layer => layer.is_owner);
      updateDroneProgressChip();
      scheduleDroneImageryPoll(payload.layers);
      return payload.layers;
    }

    // Refresh the layer list while any imagery processing or AI segmentation is still queued or running.
    function scheduleDroneImageryPoll(layers) {
      clearTimeout(droneSegmentationPollTimer);
      droneSegmentationPollTimer = null;
      // Also while the genus is detected for imagery under review (it has no pipeline stage: the owner can edit).
      if (!layers.some(layer => dronePipelineStage(layer) || isDroneClassifying(layer))) return;
      const tiling = layers.some(layer => ['queued', 'processing', 'finalizing'].includes(layer.status));
      droneSegmentationPollTimer = setTimeout(() => {
        loadDroneImageryLayers().catch(error => console.error('Unable to refresh drone imagery status.', error));
      }, tiling ? 4000 : 8000);
    }

    loadDroneImageryLayers().catch(error => {
      showDroneImageryMessage(error.message || 'Unable to load drone imagery layers.', true);
      console.error('Unable to load drone imagery layers.', error);
    });

    let mainMapResizeTimer = null;
    let mainMapLastSize = { w: 0, h: 0 };
    let mainMapIsDragging = false;
    mainMap.on('movestart', () => { mainMapIsDragging = true; });
    mainMap.on('moveend', () => { mainMapIsDragging = false; });

    if (typeof ResizeObserver !== 'undefined') {
      const mapContainer = document.getElementById('mainMap');
      if (mapContainer) {
        new ResizeObserver((entries) => {
          const entry = entries[0];
          if (!entry) return;
          const { width, height } = entry.contentRect;
          if (Math.abs(width - mainMapLastSize.w) < 1 && Math.abs(height - mainMapLastSize.h) < 1) {
            return;
          }
          mainMapLastSize = { w: width, h: height };
          if (mainMapIsDragging) return;
          // Debounce to prevent layout thrashing and stutter during CSS panel transitions
          clearTimeout(mainMapResizeTimer);
          mainMapResizeTimer = setTimeout(() => {
            if (!mainMapIsDragging) {
              mainMap.invalidateSize({ pan: false });
            }
          }, 200);
        }).observe(mapContainer);
      }
    }

    let locationMarker = null;
    let locationCircle = null;

    function showMyLocation() {
      mainMap.locate({
        setView: true,
        maxZoom: 15,
        watch: false
      });
    }

    mainMap.on('locationfound', (e) => {
      if (locationMarker) mainMap.removeLayer(locationMarker);
      if (locationCircle) mainMap.removeLayer(locationCircle);
      locationMarker = L.marker(e.latlng).addTo(mainMap).bindPopup('You are here').openPopup();
      locationCircle = L.circle(e.latlng, {
        radius: e.accuracy || 50,
        color: '#1e9e62',
        fillColor: '#1e9e62',
        fillOpacity: 0.15
      }).addTo(mainMap);
    });

    mainMap.on('locationerror', () => {
      alert('Unable to determine your location.');
    });

    const zoomControlContainer = mainMap.zoomControl.getContainer();
    if (zoomControlContainer) {
      const locateBtn = L.DomUtil.create('a', 'leaflet-control-locate-button', zoomControlContainer);
      locateBtn.href = '#';
      locateBtn.title = 'Show my location';
      locateBtn.setAttribute('role', 'button');
      locateBtn.setAttribute('aria-label', 'Show my location');
      locateBtn.innerHTML = '<i class="bi bi-geo-alt-fill" aria-hidden="true"></i>';
      L.DomEvent.on(locateBtn, 'click', L.DomEvent.stopPropagation)
        .on(locateBtn, 'click', L.DomEvent.preventDefault)
        .on(locateBtn, 'click', showMyLocation);
    }

    // Mangrove View = satellite imagery + where the satellite record (Global Mangrove Watch, ~30 m) saw
    // mangroves in its latest year, in lime (apart from the approved areas' green and the pending amber), at the
    // zoom a drone sees from 400 ft. Same file as the year card's "Compare with previous data"
    // (map.mangrove-history), loaded on first use; shown only while this basemap is chosen, with a small legend.
    const mangroveExtent = (() => {
      const EXTENT_URL = @json(route('map.mangrove-history'));
      const EXTENT_COLOR = '#a3e635';
      let data = null;
      let loading = null;
      let layer = null;
      let legend = null;

      function decode(payload) {
        const bytes = Uint8Array.from(atob(payload.runs), ch => ch.charCodeAt(0));
        const view = new DataView(bytes.buffer);
        const bit = payload.years.length - 1; // latest year
        const rows = new Map(); // row → [[col, len], ...] of runs that were mangrove that year
        for (let at = 0; at + 16 <= bytes.length; at += 16) {
          const set = bit < 32 ? (view.getUint32(at + 8, true) >>> bit) & 1 : (view.getUint32(at + 12, true) >>> (bit - 32)) & 1;
          if (!set) continue;
          const row = view.getUint16(at, true);
          if (!rows.has(row)) rows.set(row, []);
          rows.get(row).push([view.getUint16(at + 2, true), view.getUint16(at + 4, true)]);
        }
        return { grid: payload.grid, rows, year: payload.years[bit], hectares: payload.total_ha[bit], source: payload.source };
      }

      // Centre of the satellite mangrove pixel nearest to a point (null when none within maxKm), so the 400-ft zoom
      // lands on mangroves instead of a town or a hillside.
      function nearestMangrove(latlng, maxKm = 40) {
        const { grid, rows } = data;
        const kmPerDegLat = 110.574;
        const kmPerDegLng = 111.320 * Math.cos(latlng.lat * Math.PI / 180);
        let best = null;
        let bestKm2 = maxKm * maxKm;
        for (const [row, runs] of rows) {
          const lat = grid.north - (row + 0.5) * grid.pixel;
          const dy = (lat - latlng.lat) * kmPerDegLat;
          if (dy * dy >= bestKm2) continue;
          const col = (latlng.lng - grid.west) / grid.pixel - 0.5; // column under the point
          for (const [start, len] of runs) {
            const nearestCol = Math.max(start, Math.min(start + len - 1, Math.round(col)));
            const lng = grid.west + (nearestCol + 0.5) * grid.pixel;
            const dx = (lng - latlng.lng) * kmPerDegLng;
            const km2 = dx * dx + dy * dy;
            if (km2 < bestKm2) {
              bestKm2 = km2;
              best = L.latLng(lat, lng);
            }
          }
        }
        return best;
      }

      // The drone's 400-ft view, over the nearest mangroves when there are any nearby (else where the map is).
      function flyTo400Ft() {
        const center = mainMap.getCenter();
        const target = (data && nearestMangrove(center)) || center;
        mainMap.flyTo(target, zoomForViewHeightFt(MANGROVE_VIEW_HEIGHT_FT, target.lat), { duration: 0.9 });
      }

      function makeLayer() {
        if (!mainMap.getPane('mangroveViewExtent')) {
          const pane = mainMap.createPane('mangroveViewExtent');
          pane.style.zIndex = 385; // above the basemap and drone imagery, below the drawn areas
          pane.style.pointerEvents = 'none';
        }
        const ExtentLayer = L.GridLayer.extend({
          createTile(coords) {
            const tile = document.createElement('canvas');
            const size = this.getTileSize();
            tile.width = size.x;
            tile.height = size.y;
            const { grid, rows } = data;
            const ctx = tile.getContext('2d');
            ctx.fillStyle = EXTENT_COLOR;
            const z = coords.z;
            const origin = coords.scaleBy(size);
            const nw = mainMap.unproject(origin, z);
            const se = mainMap.unproject(origin.add(size), z);
            const rowMin = Math.max(0, Math.floor((grid.north - nw.lat) / grid.pixel) - 1);
            const rowMax = Math.min(grid.height - 1, Math.ceil((grid.north - se.lat) / grid.pixel) + 1);
            const colMin = Math.floor((nw.lng - grid.west) / grid.pixel) - 1;
            const colMax = Math.ceil((se.lng - grid.west) / grid.pixel) + 1;
            const xOf = lng => mainMap.project([0, lng], z).x - origin.x;
            const yOf = lat => mainMap.project([lat, 0], z).y - origin.y;
            for (let row = rowMin; row <= rowMax; row++) {
              const runs = rows.get(row);
              if (!runs) continue;
              const top = yOf(grid.north - row * grid.pixel);
              const height = Math.max(1, yOf(grid.north - (row + 1) * grid.pixel) - top);
              for (const [col, len] of runs) {
                if (col > colMax || col + len < colMin) continue;
                const left = xOf(grid.west + col * grid.pixel);
                ctx.fillRect(left, top, Math.max(1, xOf(grid.west + (col + len) * grid.pixel) - left), height);
              }
            }
            return tile;
          },
        });
        return new ExtentLayer({ pane: 'mangroveViewExtent', opacity: 0.55, maxZoom: MAP_MAX_ZOOM });
      }

      function makeLegend() {
        const style = document.createElement('style');
        style.textContent = `
          .mangrove-view-legend { display: flex; align-items: flex-start; gap: 8px; max-width: 250px; padding: 8px 11px;
            border-radius: 10px; background: var(--bg-ffffff, #ffffff); color: var(--fg-1a2e1a, #1a2e1a);
            font: 600 11.5px/1.4 'Manrope', sans-serif; box-shadow: 0 4px 14px rgba(15, 40, 25, .18); }
          .mangrove-view-legend .swatch { flex: none; width: 14px; height: 14px; margin-top: 1px; border-radius: 3px;
            background: ${EXTENT_COLOR}; opacity: .85; border: 1px solid rgba(0, 0, 0, .25); }
          .mangrove-view-legend strong { display: block; font-weight: 800; }
          .mangrove-view-legend small { display: block; font-weight: 500; opacity: .75; }
          @media (max-width: 720px) { .mangrove-view-legend { max-width: 190px; font-size: 11px; } }`;
        document.head.appendChild(style);
        const control = L.control({ position: 'bottomright' });
        control.onAdd = () => {
          const box = L.DomUtil.create('div', 'mangrove-view-legend');
          box.setAttribute('role', 'note');
          L.DomEvent.disableClickPropagation(box);
          return box;
        };
        return control;
      }

      function fillLegend() {
        const box = legend?.getContainer();
        if (!box) return;
        box.innerHTML = data
          ? `<span class="swatch" aria-hidden="true"></span><span><strong>Mangroves seen by satellite (${data.year})</strong>`
            + `${Number(data.hectares).toLocaleString('en-US', { maximumFractionDigits: 0 })} ha in Southern Leyte`
            + `<small>Global Mangrove Watch, ~30 m pixels</small></span>`
          : `<span class="swatch" aria-hidden="true"></span><span><strong>Loading mangrove extent…</strong></span>`;
      }

      function show() {
        legend ??= makeLegend();
        if (!legend.getContainer()?.isConnected) legend.addTo(mainMap);
        fillLegend();
        loading ??= fetch(EXTENT_URL, { headers: { Accept: 'application/json' } })
          .then(response => response.ok ? response.json() : Promise.reject(new Error(String(response.status))))
          .then(payload => { data = decode(payload); });
        loading.then(() => {
          if (curBase !== mangroveL) return; // switched away while it loaded
          fillLegend();
          layer ??= makeLayer();
          if (!mainMap.hasLayer(layer)) layer.addTo(mainMap);
          flyTo400Ft();
        }).catch(error => {
          loading = null; // try again next time
          console.error('Unable to load the mangrove extent.', error);
          const box = legend?.getContainer();
          if (box && curBase === mangroveL) box.innerHTML = '<span><strong>Mangrove extent unavailable right now.</strong></span>';
          if (curBase === mangroveL) flyTo400Ft(); // still the 400-ft view, where the map is
        });
      }

      function hide() {
        if (layer && mainMap.hasLayer(layer)) mainMap.removeLayer(layer);
        legend?.remove();
      }

      return { show, hide };
    })();

    window.setBase = (t, btn) => {
      document.querySelectorAll('.layer-btn, .layer-option').forEach(b => b.classList.remove('active'));
      if (btn) btn.classList.add('active');
      document.getElementById('layerMenu')?.classList.remove('show');
      document.getElementById('layerToggle')?.setAttribute('aria-expanded', 'false');
      mainMap.removeLayer(curBase);
      curBase = baseLayers[t] || satL;
      mainMap.addLayer(curBase);
      // The Mangrove View flies to the nearest mangroves once their extent is loaded (mangroveExtent.show).
      if (curBase === mangroveL) mangroveExtent.show();
      else mangroveExtent.hide();
    };

    window.toggleLayerMenu = () => {
      const menu = document.getElementById('layerMenu');
      const toggle = document.getElementById('layerToggle');
      if (!menu || !toggle) return;
      const isOpen = menu.classList.toggle('show');
      if (isOpen) {
        document.getElementById('droneImageryMenu')?.classList.remove('show');
      }
      toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    };

    // The drone panel has no map button (the sidebar's Drone Upload tab replaced it); it is opened by
    // the progress chip and by "View on map" (?drone=upload) from the Drone Upload page.
    window.toggleDroneImageryMenu = () => {
      const menu = document.getElementById('droneImageryMenu');
      if (!menu) return;
      const isOpen = menu.classList.toggle('show');
      if (isOpen) {
        document.getElementById('layerMenu')?.classList.remove('show');
        document.getElementById('layerToggle')?.setAttribute('aria-expanded', 'false');
      }
    };

    // "View on map" on the Drone Upload page links here with ?drone=upload to open the drone imagery panel
    // straight away (&drone_layer=<id> also shows that layer once it is ready). The params are dropped
    // afterwards so a reload doesn't reopen the panel.
    {
      const pageUrl = new URL(window.location.href);
      if (pageUrl.searchParams.get('drone') === 'upload') {
        const layerId = Number(pageUrl.searchParams.get('drone_layer'));
        if (layerId > 0) pendingDroneActivationId = layerId;
        pageUrl.searchParams.delete('drone');
        pageUrl.searchParams.delete('drone_layer');
        window.history.replaceState(window.history.state, '', pageUrl);
        if (!document.getElementById('droneImageryMenu')?.classList.contains('show')) {
          window.toggleDroneImageryMenu();
        }
      }
    }

    document.addEventListener('click', (event) => {
      const layerMenu = document.getElementById('layerMenu');
      const layerToggle = document.getElementById('layerToggle');
      if (layerMenu && layerToggle && !layerMenu.contains(event.target) && !layerToggle.contains(event.target)) {
        layerMenu.classList.remove('show');
        layerToggle.setAttribute('aria-expanded', 'false');
      }
      // The progress chip stops propagation when it opens the panel, so it never reaches this.
      const droneMenu = document.getElementById('droneImageryMenu');
      if (droneMenu && !droneMenu.contains(event.target)) {
        droneMenu.classList.remove('show');
      }
    });

<script>
    const APP_PAGE = @json($page ?? 'map');

    // DATA & MAP INITIALIZATION (same as before)
    // The map's delineations as JSON: refreshMapData redraws from it after every save, edit, review or removal.
    const mapDelineationsUrl = "{{ route('map.delineations') }}";
    const saveDelineationUrl = "{{ Auth::user()->isExpert() ? route('expert.delineations.store') : route('delineations.store') }}";
    const delineatePageUrl = @json(Auth::user()->isExpert() ? route('expert.delineate') : route('delineate'));
    const reviseDelineationUrlTemplate = @json(route('delineations.revise', ['delineation' => '__DELINEATION_ID__']));
    const updateBoundaryUrlTemplate = @json(route('delineations.boundary.update', ['delineation' => '__DELINEATION_ID__']));
    const resolveDelineationLocationUrl = @json(route('delineations.location-preview'));
    const deleteDelineationBaseUrl = "{{ url('/delineations') }}";
    const expertDeleteDelineationBaseUrl = @json(url('/expert/delineations'));
    const annualObservationBaseUrl = @json(url('/delineations'));
    const isExpertUser = {{ Auth::check() && Auth::user()->isExpert() ? 'true' : 'false' }};
    // Replaced by refreshMapData after every change, so the map shows the saved state without a page reload.
    let savedDelineations = @json($delineations);
    let approvedDelineations = @json($approvedDelineationsForMap);
    let residentDelineations = @json($residentDelineationsForMap ?? []);
    const focusDelineationId = @json($focusDelineationId ?? null);
    const focusDelineationRecord = @json($focusDelineationRecord ?? null);
    const authUserId = @json(Auth::id());
    const authUserName = @json(Auth::user()?->name ?? '');
    const expertDelineationReviewBaseUrl = @json(url('/expert/delineations'));
    const plantingRecommendationsForMap = @json($plantingRecommendationsForMap ?? []);
    const plantingRecommendationsPageUrl = @json(Auth::user()?->isExpert() ? route('expert.recommendations.index') : null);

    // Year chosen on the map's "Mangroves mapped by year" slider (map-timeline-scripts). Delineations, pins and
    // drone layers added after it are left off the map; null (slider closed, or not on this page) shows everything.
    let mapTimelineYear = null;
    const mapRecordYear = value => {
      const year = Number(String(value || '').slice(0, 4));
      return year > 1900 ? year : null;
    };
    const mapTimelineHides = year => mapTimelineYear !== null && year !== null && year > mapTimelineYear;

    function showProcessingModal(title, subtitle) {
      const modal = document.getElementById('processingModal');
      if (!modal) return;
      const titleEl = modal.querySelector('.processing-modal-title');
      const subEl = modal.querySelector('.processing-modal-subtitle');
      if (titleEl) titleEl.textContent = title || 'Processing...';
      if (subEl) subEl.textContent = subtitle || 'Saving your delineation, please wait.';
      modal.classList.add('active');
    }

    function hideProcessingModal() {
      const modal = document.getElementById('processingModal');
      if (!modal) return;
      modal.classList.remove('active');
    }

    // Resolves the promise of the success modal that is open (see showSuccessModal).
    let successModalClosed = null;

    /** Shows the success modal; the returned promise resolves when the user clicks "Got it". */
    function showSuccessModal(message, title = 'Success!') {
      const modal = document.getElementById('successModal');
      if (!modal) return Promise.resolve();
      const titleEl = document.getElementById('successModalTitle');
      const msgEl = document.getElementById('successModalMessage');
      if (titleEl) titleEl.textContent = title;
      if (msgEl) msgEl.textContent = message || 'Delineation saved and submitted for expert review.';
      successModalClosed?.(); // a modal replaced by another counts as closed
      modal.classList.add('active');
      modal.querySelector('.success-modal-btn')?.focus();
      return new Promise(resolve => { successModalClosed = resolve; });
    }

    function hideSuccessModal() {
      const modal = document.getElementById('successModal');
      if (modal) modal.classList.remove('active');
      const resolve = successModalClosed;
      successModalClosed = null;
      resolve?.();
    }
    function mergeDelineationsById(...lists) {
      const byId = new Map();
      lists.flat().forEach(record => {
        if (record?.id != null) {
          byId.set(record.id, record);
        }
      });
      return [...byId.values()];
    }

    // Experts also get every approved delineation (e.g. another expert's drone/AI delineation, approved on
    // submit), so it is on the map next to its GeoTIFF, which the drone panel shows for everyone once approved.
    const mergeMapDelineations = () => (isExpertUser
      ? mergeDelineationsById(savedDelineations, residentDelineations, approvedDelineations)
      : mergeDelineationsById(savedDelineations, approvedDelineations));
    let allDelineations = mergeMapDelineations();
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';


    function extractPoints(coords) {
      if (!coords) return [];
      if (typeof coords[0] === 'number') return [coords];
      if (Array.isArray(coords[0]) && typeof coords[0][0] === 'number') return coords;
      if (Array.isArray(coords[0]) && Array.isArray(coords[0][0])) return coords.flat();
      return [];
    }

    const MAX_FEATURES_PER_DELINEATION = 20;
    const loadedGeometryKeys = new Set();

    function featureGeometryKey(feature) {
      if (!feature?.type || !feature?.coords) return '';
      return `${feature.type}:${JSON.stringify(feature.coords)}`;
    }

    function isValidMapFeature(feature) {
      if (!feature || typeof feature !== 'object') return false;
      if (!['point', 'line', 'area'].includes(feature.type)) return false;
      const coords = feature.coords;
      if (!Array.isArray(coords) || coords.length === 0) return false;
      if (feature.type === 'point') {
        return coords.length >= 2 && typeof coords[0] === 'number';
      }
      return Array.isArray(coords[0]) && typeof coords[0][0] === 'number';
    }

    function featureForPersistence(feature) {
      return {
        type: feature.type,
        coords: feature.coords,
        genera: Array.isArray(feature.genera) ? feature.genera : (currentSelectedGenera || []),
      };
    }

    function getFeatureCenter(feature) {
      const points = extractPoints(feature?.coords);
      if (!points.length) return [10.358, 124.973];
      const total = points.reduce((acc, pt) => {
        acc[0] += Number(pt[0]) || 0;
        acc[1] += Number(pt[1]) || 0;
        return acc;
      }, [0, 0]);
      return [total[0] / points.length, total[1] / points.length];
    }

    let activeLocationPreviewToken = 0;

    async function updateFeatureLocationDisplay(feature, featureIndex = selectedDrawnIndex) {
      const locationEl = document.getElementById('delineationFeatureLocation') || document.getElementById('delineationFeatureLabel');
      if (!locationEl) return;

      const token = ++activeLocationPreviewToken;
      if (feature.location_status === 'matched' && feature.location) {
        locationEl.textContent = feature.location;
        return;
      }

      locationEl.textContent = 'Locating barangay...';

      try {
        const response = await fetch(resolveDelineationLocationUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
          },
          body: JSON.stringify({
            feature: {
              type: feature.type,
              coords: feature.coords,
            },
          }),
        });
        const payload = await response.json();
        if (!response.ok || !payload.feature) {
          throw new Error(payload.message || 'Unable to preview location.');
        }

        feature.location = payload.feature.location || null;
        feature.location_status = payload.feature.location_status || 'outside_boundaries';
        feature.location_details = payload.feature.location_details || null;

        if (token !== activeLocationPreviewToken || drawnFeatures[featureIndex] !== feature) return;

        if (feature.location_status === 'matched' && feature.location) {
          locationEl.textContent = feature.location;
          if (!feature.delineation_id) {
            feature.label = feature.location;
          }
        } else if (feature.location_status === 'pending') {
          locationEl.textContent = 'Location pending boundary import';
        } else {
          locationEl.textContent = 'Outside loaded barangay boundaries';
        }
      } catch (error) {
        if (token === activeLocationPreviewToken) {
          locationEl.textContent = 'Location preview unavailable';
        }
      }
    }

    let currentSelectedGenera = [];
    let isSavingDelineation = false; // true while the Save delineation request is in flight

    // Inline loading state for action buttons (used instead of the processing modal).
    function setButtonLoading(button, isLoading, loadingText) {
      if (!button) return;
      if (isLoading) {
        if (button.dataset.loading === 'true') return;
        button.dataset.loading = 'true';
        button.dataset.idleHtml = button.innerHTML;
        button.dataset.idleDisabled = button.disabled ? 'true' : 'false';
        button.innerHTML = `<span class="save-btn-spinner" aria-hidden="true"></span> ${escapeHtml(loadingText)}`;
        button.disabled = true;
        button.classList.add('is-saving');
        button.setAttribute('aria-busy', 'true');
        return;
      }
      if (button.dataset.loading !== 'true') return;
      button.innerHTML = button.dataset.idleHtml || button.innerHTML;
      button.disabled = button.dataset.idleDisabled === 'true';
      button.classList.remove('is-saving');
      button.setAttribute('aria-busy', 'false');
      delete button.dataset.loading;
      delete button.dataset.idleHtml;
      delete button.dataset.idleDisabled;
    }

    function escapeHtml(str) {
      if (!str) return '';
      return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    // Local/common names for Philippine mangrove genera
    const genusLocalNames = @json(\App\Support\MangroveGenera::localNames()); // MangroveGenera::INFO

    function getGenusDisplayLabel(genus) {
      const local = genusLocalNames[genus];
      return local ? `${genus} <span class="genus-local-name">(${local})</span>` : escapeHtml(genus);
    }

    function getGenusPlainLabel(genus) {
      const local = genusLocalNames[genus];
      return local ? `${genus} (${local})` : genus;
    }

    // Areas drawn from a drone survey: the AI genus model's canopy share per genus (genus_canopy in the map
    // payload, DroneImageryLayer::genusCanopyShares). Set when a feature is selected; renderDelineationGenera puts
    // each share inside its genus chip and a one-line note under them.
    let currentGenusCanopy = null;

    function genusCanopyShares() {
      const shares = {};
      (Array.isArray(currentGenusCanopy?.genera) ? currentGenusCanopy.genera : [])
        .filter(item => item?.genus && Number(item.percent) > 0)
        .forEach(item => { shares[item.genus] = Number(item.percent); });
      return shares;
    }

    function renderGenusCanopyNote(shares) {
      const note = document.getElementById('delineationGenusCanopy');
      if (!note) return;
      const pct = value => `${Number(value).toLocaleString(undefined, { maximumFractionDigits: 1 })}%`;
      const recognised = Number(currentGenusCanopy?.recognised_percent);
      note.hidden = Object.keys(shares).length === 0;
      note.textContent = note.hidden ? '' : `% = share of the canopy, by AI from the drone survey${recognised > 0 ? ` (it named the genus on ${pct(recognised)} of this area)` : ''}.`;
    }

    function renderDelineationGenera(genera) {
      currentSelectedGenera = Array.isArray(genera) ? [...genera] : [];
      const displayEl = document.getElementById('delineationFeatureGenera');
      const shares = genusCanopyShares();
      if (displayEl) {
        // The recorded genera plus any the AI found in the drone survey, largest canopy share first; the share sits
        // inside each chip. Only the recorded ones stay in currentSelectedGenera (what is saved).
        const same = (a, b) => String(a).toLowerCase() === String(b).toLowerCase();
        const shown = [...currentSelectedGenera];
        Object.keys(shares).forEach(genus => { if (!shown.some(name => same(name, genus))) shown.push(genus); });
        const shareOf = name => Object.entries(shares).find(([genus]) => same(genus, name))?.[1] ?? -1;
        shown.sort((a, b) => shareOf(b) - shareOf(a));
        if (!shown.length) {
          displayEl.innerHTML = '<span style="color:#9ab0a0;font-weight:400;font-style:italic;">None recorded</span>';
        } else {
          // Clicking a genus shows its sample photo and description (partials/genus-info).
          displayEl.replaceChildren(...GenusInfo.chips(shown, { shares }));
        }
      }
      renderGenusCanopyNote(shares);

      // Update quick selection buttons
      document.querySelectorAll('#genusQuickSelector .genus-pill-btn').forEach(btn => {
        const genus = btn.dataset.genus;
        const isActive = currentSelectedGenera.includes(genus);
        btn.classList.toggle('active', isActive);
        btn.innerHTML = `<i class="bi ${isActive ? 'bi-check2' : 'bi-plus'}"></i> ${getGenusDisplayLabel(genus)}`;
      });

      // Tags with a remove button, only for genera typed in by hand: the listed ones are already shown by their
      // ticked pill above, and listing them twice was confusing.
      const container = document.getElementById('delineationSelectedGeneraContainer');
      if (container) {
        const listedGenera = new Set([...document.querySelectorAll('#genusQuickSelector .genus-pill-btn')]
          .map(btn => String(btn.dataset.genus).toLowerCase()));
        container.innerHTML = currentSelectedGenera.filter(genus => !listedGenera.has(String(genus).toLowerCase())).map(genus => `
          <span class="genus-tag">
            ${getGenusDisplayLabel(genus)}
            <span class="genus-tag-remove" onclick="removeGenusSelection('${escapeHtml(genus)}')" title="Remove">&times;</span>
          </span>
        `).join('');
      }

      // Genus Present is required to save, so refresh the Save button.
      if (currentSelectedGenera.length) {
        document.getElementById('genusQuickSelector')?.classList.remove('input-error');
      }
      updateSaveButtonState();
    }

    window.toggleGenusSelection = function (genus) {
      if (!genus) return;
      const idx = currentSelectedGenera.indexOf(genus);
      if (idx >= 0) {
        currentSelectedGenera.splice(idx, 1);
      } else {
        currentSelectedGenera.push(genus);
      }
      if (selectedDrawnIndex >= 0 && drawnFeatures[selectedDrawnIndex]) {
        drawnFeatures[selectedDrawnIndex].genera = [...currentSelectedGenera];
      }
      renderDelineationGenera(currentSelectedGenera);
    };

    window.removeGenusSelection = function (genus) {
      window.toggleGenusSelection(genus);
    };

    window.addCustomGenusFromInput = function () {
      const input = document.getElementById('delineationCustomGenusInput');
      if (!input) return;
      const raw = input.value.trim();
      if (!raw) return;
      const formatted = raw.charAt(0).toUpperCase() + raw.slice(1);
      if (!currentSelectedGenera.includes(formatted)) {
        currentSelectedGenera.push(formatted);
        if (selectedDrawnIndex >= 0 && drawnFeatures[selectedDrawnIndex]) {
          drawnFeatures[selectedDrawnIndex].genera = [...currentSelectedGenera];
        }
        renderDelineationGenera(currentSelectedGenera);
      }
      input.value = '';
    };

    document.getElementById('delineationCustomGenusInput')?.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        window.addCustomGenusFromInput();
      }
    });

    function formatFeatureArea(feature) {
      const points = [...extractPoints(feature?.coords)];
      if (!points.length) return 'N/A';
      if (feature?.type === 'point') return '1 pt';
      if (feature?.type === 'area' && points.length > 1) {
        const [firstLat, firstLng] = points[0];
        const [lastLat, lastLng] = points[points.length - 1];
        if (Number(firstLat) === Number(lastLat) && Number(firstLng) === Number(lastLng)) {
          points.pop();
        }
      }
      return `${points.length} pts`;
    }

    function calculateFeatureAreaHectares(feature) {
      if (feature?.type !== 'area' || !Array.isArray(feature.coords) || feature.coords.length < 3) {
        return null;
      }

      const earthRadiusMeters = 6371008.8;
      const points = feature.coords.map(([lat, lng]) => [
        Number(lat) * Math.PI / 180,
        Number(lng) * Math.PI / 180,
      ]);
      let area = 0;

      for (let i = 0; i < points.length; i++) {
        const [lat1, lng1] = points[i];
        const [lat2, lng2] = points[(i + 1) % points.length];
        area += (lng2 - lng1) * (2 + Math.sin(lat1) + Math.sin(lat2));
      }

      return Math.abs(area * earthRadiusMeters ** 2 / 2) / 10000;
    }

    function formatFeatureAreaHectares(feature) {
      const areaHectares = calculateFeatureAreaHectares(feature);
      return areaHectares === null ? 'N/A' : `${areaHectares.toFixed(2)} ha`;
    }

    function formatDelineationScan(record) {
      if (!record?.created_at) return 'Saved';
      const d = new Date(record.created_at);
      return isNaN(d.getTime()) ? 'Saved' : d.toLocaleDateString();
    }

    function getDelineationStatus(record) {
      if (record.is_rejected) return {
        label: 'Rejected',
        chip: 'cr',
        color: '#d04030',
        sc: 'r'
      };
      if (record.is_approved) return {
        label: 'Approved',
        chip: 'cg',
        color: '#1e9e62',
        sc: 'g'
      };
      return {
        label: 'Pending',
        chip: 'cp',
        color: '#c07818',
        sc: 'p'
      };
    }


    // Residents: sidebar lists approved community zones. Experts: all resident submissions (incl. pending).
    const zoneRecordsFrom = records => (Array.isArray(records)
      ? records.filter(r => isExpertUser ? !r?.is_rejected : (!!r?.is_approved && !r?.is_rejected))
      : []);
    let zoneRecords = zoneRecordsFrom(allDelineations);

    function zoneFromRecord(record) {
      const features = Array.isArray(record.features) ? record.features : [];
      const feature = features[0] || null;
      // The record's single pin sits on its largest area (AI delineations can start with a tiny patch).
      const featureSize = f => Number(f?.area_ha) || extractPoints(f?.coords).length * 1e-9;
      const pinFeature = features.reduce((best, f) => (!best || featureSize(f) > featureSize(best) ? f : best), null) || feature;
      const [lat, lng] = getFeatureCenter(pinFeature);
      // One more pin per other barangay the record covers (a big drone survey can span two, e.g. Ingan and
      // Calag-itan), each on that barangay's largest area; the record's main pin stays first.
      const largestByPlace = new Map();
      features.forEach(f => {
        const place = f?.location || '';
        const best = largestByPlace.get(place);
        if (!best || featureSize(f) > featureSize(best)) largestByPlace.set(place, f);
      });
      const pins = [pinFeature, ...[...largestByPlace.values()].filter(f => f && f !== pinFeature)]
        .filter(Boolean)
        .map(f => {
          const [pinLat, pinLng] = getFeatureCenter(f);
          return { feature: f, lat: pinLat, lng: pinLng, location: f.location || null };
        });
      const review = getDelineationStatus(record);
      return {
        id: record.id,
        name: record.name || `Delineation ${record.id}`,
        created_year: mapRecordYear(record.created_at),
        feature,
        lat,
        lng,
        pins: pins.length ? pins : [{ feature: pinFeature, lat, lng, location: null }],
        area: formatFeatureArea(feature),
        status: review.label,
        genus: (isExpertUser && record.user?.name)
          ? record.user.name
          : (feature?.label || 'User delineation'),
        scan: formatDelineationScan(record),
        sc: review.sc,
        color: review.color,
        chip: review.chip
      };
    }
    let zones = zoneRecords.map(zoneFromRecord);

    const plantSites = [];

    const zoneContainer = document.getElementById('zoneListContainer');
    function renderZoneList() {
      if (!zoneContainer) return;
      zoneContainer.replaceChildren();
      zones.forEach((z, i) => {
        const div = document.createElement('div');
        div.className = `zone-row`;
        div.setAttribute('onclick', `flyTo(${i})`);
        div.innerHTML = `<div class="z-pip" style="background:${z.color}"></div><div class="z-name">${escapeHtml(z.name)}</div><div class="z-ha">${z.area.replace(/[^0-9k]/g, '')}</div><span class="z-chip ${z.chip || 'ca'}">${z.status}</span>`;
        zoneContainer.appendChild(div);
      });
    }
    renderZoneList();

    const quickJumpInput = document.getElementById('quickJumpInput');
    const quickJumpResults = document.getElementById('quickJumpResults');

    function renderQuickJumpResults(query = '') {
      if (!quickJumpResults) return;
      const normalizedQuery = query.trim().toLocaleLowerCase();
      const matches = zones
        .map((zone, index) => ({ zone, index }))
        .filter(({ zone }) => !normalizedQuery || `${zone.name} ${zone.genus} ${zone.status}`.toLocaleLowerCase().includes(normalizedQuery));

      quickJumpResults.replaceChildren();
      if (matches.length === 0) {
        const emptyMessage = document.createElement('div');
        emptyMessage.className = 'quick-jump-empty';
        emptyMessage.textContent = zones.length ? 'No matching saved areas' : 'No saved areas available';
        quickJumpResults.appendChild(emptyMessage);
      } else {
        matches.slice(0, 8).forEach(({ zone, index }) => {
          const result = document.createElement('button');
          result.type = 'button';
          result.className = 'quick-jump-result';

          const heading = document.createElement('span');
          heading.className = 'quick-jump-result-heading';
          const locationIcon = document.createElement('i');
          locationIcon.className = 'bi bi-geo-alt-fill';
          locationIcon.setAttribute('aria-hidden', 'true');
          const name = document.createElement('span');
          name.className = 'quick-jump-result-name';
          name.textContent = zone.name;
          heading.append(locationIcon, name);
          const meta = document.createElement('span');
          meta.className = 'quick-jump-result-meta';
          meta.textContent = `Mangrove Area: ${formatFeatureAreaHectares(zone.feature)}`;

          result.append(heading, meta);
          result.addEventListener('click', () => {
            selectZone(index);
            quickJumpInput.value = zone.name;
            quickJumpResults.hidden = true;
            quickJumpInput.setAttribute('aria-expanded', 'false');
          });
          quickJumpResults.appendChild(result);
        });
      }
      quickJumpResults.hidden = false;
      quickJumpInput?.setAttribute('aria-expanded', 'true');
    }

    function updateQuickJumpState() {
      if (!quickJumpInput) return;
      quickJumpInput.placeholder = zones.length
        ? 'Search Mangrove areas'
        : 'No saved areas available';
      quickJumpInput.disabled = zones.length === 0;
    }

    if (quickJumpInput && quickJumpResults) {
      updateQuickJumpState();
      quickJumpInput.addEventListener('focus', () => renderQuickJumpResults(quickJumpInput.value));
      quickJumpInput.addEventListener('input', () => renderQuickJumpResults(quickJumpInput.value));
      quickJumpInput.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
          quickJumpResults.hidden = true;
          quickJumpInput.setAttribute('aria-expanded', 'false');
        }
      });
      document.addEventListener('click', event => {
        if (!event.target.closest('#mapQuickJump')) {
          quickJumpResults.hidden = true;
          quickJumpInput.setAttribute('aria-expanded', 'false');
        }
      });
    }

    @include('users.partials.map-base-scripts')
    @include('users.partials.field-photos-scripts')
    @if (config('map.mangrove_history.enabled'))
      @include('users.partials.mangrove-history-scripts')
    @endif
    const snapPixelThreshold = 15; // pixels
    let snapMarker = L.circleMarker([0, 0], {
      radius: 8,
      color: '#1e9e62',
      weight: 2,
      fillColor: '#1e9e62',
      fillOpacity: 0.35,
      opacity: 0
    }).addTo(mainMap);

    // Vertex that follows the cursor while drawing (like the drone imagery editor's draw hint).
    // Own pane so it stays above the shapes and never takes the click.
    mainMap.createPane('drawCursorPane');
    mainMap.getPane('drawCursorPane').style.zIndex = 650;
    mainMap.getPane('drawCursorPane').style.pointerEvents = 'none';
    const cursorVertexMarker = L.circleMarker([0, 0], {
      pane: 'drawCursorPane',
      radius: 5,
      color: '#1e9e62',
      weight: 2,
      fillColor: '#ffffff',
      fillOpacity: 1,
      opacity: 1,
      interactive: false,
    });

    function hideCursorVertex() {
      cursorVertexMarker.remove();
    }

    function showCursorVertex(latlng) {
      cursorVertexMarker.setLatLng(latlng);
      if (!mainMap.hasLayer(cursorVertexMarker)) cursorVertexMarker.addTo(mainMap);
    }

    // Keep overlay layers in dedicated groups so redraws are cheap.
    // This avoids expensive mainMap.eachLayer() scans/removals which can get laggy fast.
    const zoneMarkerLayer = L.layerGroup().addTo(mainMap);
    const delineationLayer = L.layerGroup().addTo(mainMap);
    const vertexLayer = L.layerGroup().addTo(mainMap);

    // Same palette as the expert Recommender tab.
    const PLANTING_SUITABILITY_COLORS = {
      highly_suitable: '#1e9e62',
      moderately_suitable: '#7cb342',
      marginally_suitable: '#c07818',
      not_suitable: '#d04030',
    };

    // ---- Expert planting recommendation areas (Map page only) ----
    // Drawn in a pane below the delineations so clicking a delineation still opens its details panel.
    mainMap.createPane('plantingRecommendationPane');
    mainMap.getPane('plantingRecommendationPane').style.zIndex = 390;
    const plantingRecommendationLayer = L.layerGroup();

    // Each recommended genus with its own suitability (genus_ratings, best first), e.g. Rhizophora · Highly
    // suitable, Nypa · Moderately suitable. Plain genus tags when there are no ratings.
    function ratedGeneraHtml(rec, emptyText) {
      const ratings = Array.isArray(rec.genus_ratings) && rec.genus_ratings.length
        ? rec.genus_ratings
        : (Array.isArray(rec.recommended_genera) ? rec.recommended_genera : []).map(genus => ({ genus }));
      if (!ratings.length) return `<span style="color:#9ab0a0;font-style:italic;">${emptyText}</span>`;
      return ratings.map(({ genus, suitability, suitability_label }) => {
        const color = PLANTING_SUITABILITY_COLORS[suitability];
        const level = color
          ? ` <span class="planting-genus-level" style="color:${color};"><span style="display:inline-block;width:6px;height:6px;border-radius:50%;background:${color};margin:0 3px 1px 0;"></span>${escapeHtml(suitability_label || suitability)}</span>`
          : '';
        return `<span style="display:inline-block;margin:2px 6px 2px 0;"><span class="genus-tag">${getGenusDisplayLabel(genus)}</span>${level}</span>`;
      }).join('');
    }

    function plantingRecommendationPopupHtml(rec) {
      const color = PLANTING_SUITABILITY_COLORS[rec.suitability] || '#7a9a7a';
      const generaHtml = ratedGeneraHtml(rec, 'None (not suitable for planting)');
      const source = rec.delineation_id
        ? `Approved delineation: ${escapeHtml(rec.delineation_name || `#${rec.delineation_id}`)}`
        : 'Area drawn by expert';
      const note = rec.recommendation?.trim()
        ? `<div style="margin-top:6px;color:#4a6a4a;white-space:pre-line;">${escapeHtml(rec.recommendation.trim())}</div>`
        : '';
      const link = isExpertUser
        ? `<a href="${plantingRecommendationsPageUrl}?recommendation=${encodeURIComponent(rec.id)}" style="display:inline-block;margin-top:8px;color:#1e9e62;font-weight:700;text-decoration:none;">Open in Recommender &rarr;</a>`
        : '';
      return `<div class="planting-rec-popup">`
        + `<div style="font-weight:800;color:var(--fg-1a2e1a, #1a2e1a);margin-bottom:2px;">${escapeHtml(rec.name)}</div>`
        + `<div style="font-weight:700;color:${color};"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${color};margin-right:5px;"></span>${escapeHtml(rec.suitability_label || rec.suitability)}</div>`
        + `<div style="margin-top:6px;"><div style="color:#7a9a7a;margin-bottom:3px;">Recommended genus</div>${generaHtml}</div>`
        + note
        + `<div style="margin-top:6px;color:#7a9a7a;font-size:11px;">${source}${rec.expert_name ? ` · by ${escapeHtml(rec.expert_name)}` : ''}</div>`
        + link
        + `</div>`;
    }

    function renderPlantingRecommendations() {
      plantingRecommendationLayer.clearLayers();
      plantingRecommendationsForMap.forEach(rec => {
        const color = PLANTING_SUITABILITY_COLORS[rec.suitability] || '#7a9a7a';
        const popupHtml = plantingRecommendationPopupHtml(rec);
        const tooltip = `${rec.name} · ${rec.suitability_label || rec.suitability}`;
        (rec.features || []).forEach(feature => {
          if (!Array.isArray(feature.coords) || feature.coords.length < 3) return;
          const polygon = L.polygon(feature.coords, {
            pane: 'plantingRecommendationPane',
            color,
            weight: 2,
            dashArray: '6 4',
            fillColor: color,
            fillOpacity: 0.18,
          }).addTo(plantingRecommendationLayer);
          polygon.bindTooltip(tooltip, { sticky: true });
          polygon.bindPopup(popupHtml, { maxWidth: 280 });
          const marker = L.marker(polygon.getCenter(), {
            icon: L.divIcon({
              className: '',
              html: `<span class="planting-rec-marker" style="--planting-rec-color:${color}"><i class="bi bi-flower1" aria-hidden="true"></i></span>`,
              iconSize: [26, 26],
              iconAnchor: [13, 13],
            }),
            title: tooltip,
          }).addTo(plantingRecommendationLayer);
          marker.bindPopup(popupHtml, { maxWidth: 280 });
        });
      });
    }

    function togglePlantingRecommendationLayer(forceVisible) {
      const button = document.getElementById('plantingRecommendationToggle');
      const visible = typeof forceVisible === 'boolean' ? forceVisible : !mainMap.hasLayer(plantingRecommendationLayer);
      visible ? plantingRecommendationLayer.addTo(mainMap) : plantingRecommendationLayer.remove();
      if (button) {
        button.classList.toggle('active-toggle', visible);
        button.setAttribute('aria-pressed', visible ? 'true' : 'false');
        button.title = visible ? 'Hide planting recommendations' : 'Show planting recommendations';
      }
    }

    if (APP_PAGE === 'map') {
      // Leaflet's polygon.getCenter() throws unless the layer is already on the map, so show it first.
      togglePlantingRecommendationLayer(true);
      try {
        renderPlantingRecommendations();
      } catch (error) {
        // Never let a bad recommendation shape stop the delineations from loading.
        console.error('Planting recommendation layer failed:', error);
      }
    }

    let polys = [];
    function renderZoneMarkers() {
    zoneMarkerLayer.clearLayers();
    polys = [];
    zones.forEach((z, i) => {
      // Same pin as the landing page (.map-pin), colored by review status.
      const locationIcon = L.divIcon({
        className: '',
        html: `<span class="map-pin" style="--map-pin-color:${z.color}"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i></span>`,
        iconSize: [30, 30],
        iconAnchor: [15, 29],
        popupAnchor: [0, -26],
        tooltipAnchor: [0, -24],
      });
      // One pin per barangay the record covers (zoneFromRecord); `polys` keeps the main (first) one, indexed
      // like `zones`. Clicking a pin opens the area it stands on.
      const markers = z.pins.map(pin => {
        const p = L.marker([pin.lat, pin.lng], { icon: locationIcon, title: z.name, riseOnHover: true });
        // Not on the map yet in the year chosen on the slider.
        if (!mapTimelineHides(z.created_year)) p.addTo(zoneMarkerLayer);
        const place = z.pins.length > 1 && pin.location ? pin.location : 'Mangrove location';
        p.bindTooltip(`${escapeHtml(z.name)} · ${escapeHtml(place)}`, { direction: 'top' });
        p.on('click', (e) => {
          if (drawingMode) return;
          if (e && e.originalEvent) L.DomEvent.stopPropagation(e);
          selectZone(i, pin.feature);
        });
        return p;
      });
      polys.push(markers[0]);
    });
    }
    renderZoneMarkers();

    let plantMap = null;
    let pMarkers = [];

    function ensurePlantMap() {
      if (plantMap) return plantMap;
      const plantImagery = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', tileLayerOpts);
      plantMap = L.map('plantMap', {
        zoomControl: true,
        preferCanvas: true,
        layers: [plantImagery],
      }).setView([10.358, 124.973], 13);
      attachPlaceLabels(plantMap, [plantImagery]);
      zones.forEach(z => {
        L.circleMarker([z.lat, z.lng], {
          radius: 4,
          color: '#1e9e62',
          fillOpacity: 0.3,
          interactive: false,
        }).addTo(plantMap);
      });
      plantSites.forEach((s, i) => {
        const ic = L.divIcon({
          html: `<div style="width:30px;height:30px;border-radius:50%;background:${s.color};border:2px solid white;display:flex;align-items:center;justify-content:center;font-weight:700;color:white;">${i + 1}</div>`,
          iconSize: [30, 30],
          iconAnchor: [15, 15],
        });
        const m = L.marker([s.lat, s.lng], { icon: ic }).addTo(plantMap);
        m.bindPopup(`<b>${s.name}</b><br>Suitability: ${s.score}%<br>Priority: ${s.priority}`);
        pMarkers.push(m);
      });
      return plantMap;
    }

    window.flyTo = (i) => selectZone(i);
    window.showSuitability = () => {
      show('planting');
    };
    window.flyPlant = (i) => {
      const map = ensurePlantMap();
      map.flyTo([plantSites[i].lat, plantSites[i].lng], 11);
      pMarkers[i]?.openPopup();
    };

    function collectVertexCoords() {
      const coords = [];
      const add = (item) => {
        if (!item) return;
        if (Array.isArray(item[0])) {
          item.forEach(add);
        } else {
          coords.push(item);
        }
      };
      drawnFeatures.forEach(f => { if (!f.removed_in_boundary_edit) add(f.coords); });
      add(currentFeature?.coords);
      return coords;
    }

    function getSnappedLatLng(latlng) {
      const vertices = collectVertexCoords();
      let best = null;
      let bestDist = snapPixelThreshold;

      const mousePixel = mainMap.latLngToContainerPoint(latlng);

      vertices.forEach(pt => {
        const candidate = L.latLng(pt[0], pt[1]);
        const vertexPixel = mainMap.latLngToContainerPoint(candidate);
        const pixelDist = mousePixel.distanceTo(vertexPixel);

        if (pixelDist < bestDist) {
          bestDist = pixelDist;
          best = candidate;
        }
      });
      return best;
    }

    let drawingMode = null;
    const lineOnlyDelineation = document.body.dataset.page === 'delineate';
    let isDrawing = false;
    let currentFeature = null;
    let drawnFeatures = [];
    let featureHistory = [];
    let historyIndex = -1;
    let currentSelectedZoneIndex = -1;
    let selectedDrawnIndex = -1;
    let rejectedRevisionIndex = -1;
    let rejectedRevisionFeatureIndexes = [];
    let rejectedRevisionOriginalFeatures = [];
    let isEditingRejectedRevision = false;
    let rejectedRevisionControlStates = new Map();
    // Editing the boundary of an existing saved delineation (updates the same record in place).
    let boundaryEdit = null; // { delineationId, featureIndexes, originalFeatures }
    let selectedEditVertex = null; // { featureIndex, vertexIndex }
    // Drawing a new area into the delineation being edited (boundary edit or rejected revision).
    let addingAreaToEdit = false;
    let editVertexHandles = []; // [{ featureIndex, vertexIndex, handle }] for the vertices currently rendered
    // Handle budget for large shapes (AI-detected areas): see renderEditableVertices.
    const MAX_MIDPOINT_HANDLES = 120;
    // Shapes with more points than this skip the decorative per-vertex dots when not selected.
    const MAX_PASSIVE_VERTEX_DOTS = 60;
    let editHandlesFollowViewport = false;

    function isGeometryEditLocked() {
      return isEditingRejectedRevision || boundaryEdit !== null;
    }

    // Map clicks draw nothing during a revision or boundary edit, except while a new area is being drawn into
    // the delineation being edited ("Draw a new area", addingAreaToEdit).
    function isDrawingLocked() {
      return (isEditingRejectedRevision || boundaryEdit !== null) && !addingAreaToEdit;
    }

    function updateDrawingCursor() {
      mainMap.getContainer().style.cursor = drawingMode ? 'crosshair' : '';
      const drawHint = document.getElementById('delineationDrawHint');
      if (drawHint) drawHint.hidden = !drawingMode;
      if (!drawingMode) hideCursorVertex();
    }

    function loadSavedDelineations() {
      if (!Array.isArray(savedDelineations) || savedDelineations.length === 0) {
        return;
      }

      savedDelineations.forEach(record => {
        if (Array.isArray(record.features)) {
          record.features.forEach(feature => {
            drawnFeatures.push({
              ...feature,
              location: feature.location || null,
              location_status: feature.location_status || null,
              location_details: feature.location_details || null,
              genera: Array.isArray(feature.genera) ? feature.genera : [],
              label: record.name,
              notes: record.notes,
              planting_recommendation: record.planting_recommendation || null,
              planting_recommendations: Array.isArray(record.planting_recommendations) ? record.planting_recommendations : [],
              approved_by_name: record.approved_by_name || null,
              delineation_id: record.id,
              drone_imagery_layer_id: record.drone_imagery_layer_id || null,
              genus_canopy: record.genus_canopy || null,
              reassesses: record.reassesses || null,
              overlaps: Array.isArray(record.overlaps) ? record.overlaps : [],
              is_approved: !!record.is_approved,
              is_rejected: !!record.is_rejected,
              is_own: true,
            });
          });
        }
      });

      redrawFeatures();
    }

    function pushDelineationFeatures(record, options = {}) {
      if (!Array.isArray(record.features)) return;
      let features = record.features.filter(isValidMapFeature);
      if (features.length > MAX_FEATURES_PER_DELINEATION) {
        console.warn(
          `Delineation #${record.id} has ${features.length} features; using the last ${MAX_FEATURES_PER_DELINEATION}.`
        );
        features = features.slice(-MAX_FEATURES_PER_DELINEATION);
      }
      // The record's municipality, worked out on the server (ApprovedCoverageStats::municipalityName).
      const municipality = record.municipality || null;
      features.forEach(feature => {
        const key = `${record.id}:${featureGeometryKey(feature)}`;
        if (key && loadedGeometryKeys.has(key)) return;
        if (key) loadedGeometryKeys.add(key);
        drawnFeatures.push({
          type: feature.type,
          coords: feature.coords,
          location: feature.location || null,
          location_status: feature.location_status || null,
          location_details: feature.location_details || null,
          genera: Array.isArray(feature.genera) ? feature.genera : [],
          label: record.name,
          notes: record.notes,
          planting_recommendation: record.planting_recommendation || null,
          planting_recommendations: Array.isArray(record.planting_recommendations) ? record.planting_recommendations : [],
          approved_by_name: record.approved_by_name || null,
          delineation_id: record.id,
          created_year: mapRecordYear(record.created_at),
          municipality,
          drone_imagery_layer_id: record.drone_imagery_layer_id || null,
          genus_canopy: record.genus_canopy || null,
          reassesses: record.reassesses || null,
          overlaps: Array.isArray(record.overlaps) ? record.overlaps : [],
          is_approved: !!record.is_approved,
          is_rejected: !!record.is_rejected,
          rejection_notes: record.rejection_notes || null,
          removable_after: record.removable_after || null,
          last_revised_by_name: record.last_revised_by_name || null,
          last_revised_at: record.last_revised_at || null,
          is_own: !!options.is_own,
          created_by: options.created_by || record.user?.name || authUserName || 'Unknown user',
        });
      });
    }

    function loadDelineationsOnMap() {
      drawnFeatures = [];
      loadedGeometryKeys.clear();
      if (Array.isArray(savedDelineations)) {
        savedDelineations.forEach(record => pushDelineationFeatures(record, {
          is_own: true
        }));
      }
      if (isExpertUser && Array.isArray(residentDelineations)) {
        residentDelineations.forEach(record => {
          pushDelineationFeatures(record, {
            is_own: false,
            created_by: record.user?.name || 'Resident',
          });
        });
      }
      // Approved delineations for everyone (experts too); records already loaded above are skipped by key.
      if (Array.isArray(approvedDelineations)) {
        approvedDelineations.forEach(record => {
          pushDelineationFeatures(record, {
            is_own: false,
            created_by: record.user ? record.user.name : 'Community',
          });
        });
      }
      redrawFeatures();
      // The year slider's range and counts follow the records now on the map.
      window.refreshMapTimeline?.();
    }

    loadDelineationsOnMap();

    @unless (config('map.mangrove_history.enabled'))
      @include('users.partials.map-timeline-scripts')
    @endunless

    /**
     * Reloads every delineation from the server and redraws the map, the zone list, the search and the pins,
     * like a page refresh but without leaving the page. Called right after a save, revision, boundary edit,
     * review or removal. Unsaved shapes are kept. selectDelineationId reopens that delineation in the panel;
     * null closes the panel (e.g. it was removed). Returns false when the reload failed.
     */
    // keepPanel: when nothing is reselected, leave the right panel as it is (used by the refresh button and
    // live updates, so a refresh never closes what the user is looking at).
    async function refreshMapData({ selectDelineationId = null, fly = false, keepPanel = false } = {}) {
      let body;
      try {
        const response = await fetch(mapDelineationsUrl, {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
          cache: 'no-store',
        });
        body = await response.json();
        if (!response.ok) throw new Error(body?.message || `HTTP ${response.status}`);
      } catch (error) {
        console.error('Unable to refresh the map delineations.', error);
        return false;
      }

      savedDelineations = Array.isArray(body.delineations) ? body.delineations : [];
      approvedDelineations = Array.isArray(body.approvedDelineationsForMap) ? body.approvedDelineationsForMap : [];
      residentDelineations = Array.isArray(body.residentDelineationsForMap) ? body.residentDelineationsForMap : [];

      // Zone list, search and pins.
      allDelineations = mergeMapDelineations();
      zoneRecords = zoneRecordsFrom(allDelineations);
      zones = zoneRecords.map(zoneFromRecord);
      renderZoneList();
      updateQuickJumpState();
      if (quickJumpResults && !quickJumpResults.hidden) renderQuickJumpResults(quickJumpInput?.value || '');
      renderZoneMarkers();

      // Shapes: the saved ones from the server, plus any unsaved drawing still in progress.
      const unsaved = drawnFeatures.filter(feature => !feature.delineation_id);
      loadDelineationsOnMap();
      if (unsaved.length) {
        drawnFeatures.push(...unsaved);
        redrawFeatures();
      }
      // Undo/redo snapshots held the old records: start again from what is on the server now.
      featureHistory = [];
      historyIndex = -1;
      saveDrawingStateToHistory();

      const index = selectDelineationId == null ? -1
        : drawnFeatures.findIndex(feature => Number(feature.delineation_id) === Number(selectDelineationId));
      if (index >= 0) {
        selectDrawnFeature(index, { fly });
        redrawFeatures();
      } else if (keepPanel && selectDelineationId == null) {
        selectedDrawnIndex = -1;
      } else {
        selectedDrawnIndex = -1;
        const infoCard = document.getElementById('delineationInfoCard');
        if (infoCard) infoCard.style.display = 'none';
        window.closeRightPanel?.();
      }
      updateSaveButtonState?.();
      return true;
    }

    function openRightPanel() {
      const panel = document.getElementById('mapRightPanel');
      const backdrop = document.getElementById('panelBackdrop');
      const headerSub = document.getElementById('panelHeaderSub');

      if (window.innerWidth <= 780) {
        // Mobile: Open in PEEK state by default — map is NOT covered automatically
        panel.classList.remove('expanded');
        panel.classList.add('open', 'peek');
        if (backdrop) backdrop.classList.remove('show');
        if (headerSub) {
          headerSub.innerHTML = '<span>Adjust upwards for details</span> <i class="bi bi-chevron-up"></i>';
        }
      } else {
        // Desktop: Open side drawer normally
        panel.classList.remove('peek', 'expanded');
        panel.classList.add('open');
      }

      setTimeout(() => {
        if (typeof mainMap !== 'undefined' && mainMap) {
          mainMap.invalidateSize({ pan: false });
        }
      }, 330);
    }

    function expandRightPanel() {
      const panel = document.getElementById('mapRightPanel');
      const backdrop = document.getElementById('panelBackdrop');
      const headerSub = document.getElementById('panelHeaderSub');

      if (!panel || !panel.classList.contains('open')) return;

      panel.classList.remove('peek');
      panel.classList.add('expanded');
      if (backdrop) backdrop.classList.add('show');
      if (headerSub) {
        headerSub.innerHTML = '<span>Swipe down to collapse</span> <i class="bi bi-chevron-down"></i>';
      }

      setTimeout(() => {
        if (typeof mainMap !== 'undefined' && mainMap) {
          mainMap.invalidateSize({ pan: false });
        }
      }, 330);
    }

    function collapseRightPanel() {
      const panel = document.getElementById('mapRightPanel');
      const backdrop = document.getElementById('panelBackdrop');
      const headerSub = document.getElementById('panelHeaderSub');

      if (!panel || !panel.classList.contains('open')) return;

      panel.classList.remove('expanded');
      panel.classList.add('peek');
      if (backdrop) backdrop.classList.remove('show');
      if (headerSub) {
        headerSub.innerHTML = '<span>Adjust upwards for details</span> <i class="bi bi-chevron-up"></i>';
      }

      setTimeout(() => {
        if (typeof mainMap !== 'undefined' && mainMap) {
          mainMap.invalidateSize({ pan: false });
        }
      }, 330);
    }

    window.closeRightPanel = function (event) {
      if (event && typeof event.stopPropagation === 'function') {
        event.stopPropagation();
      }
      if (rejectedRevisionIndex >= 0) {
        cancelRejectedDelineationRevision(false);
      }
      if (boundaryEdit) {
        if (!confirmDiscardBoundaryEdit(() => window.closeRightPanel())) return;
        cancelBoundaryEdit(false);
      }
      const panel = document.getElementById('mapRightPanel');
      const backdrop = document.getElementById('panelBackdrop');
      if (panel) {
        panel.classList.remove('open', 'peek', 'expanded');
      }
      if (backdrop) backdrop.classList.remove('show');

      const infoCard = document.getElementById('delineationInfoCard');
      if (infoCard) infoCard.style.display = 'none';
      selectedDrawnIndex = -1;
      hideFieldPhotos();

      setTimeout(() => {
        if (typeof mainMap !== 'undefined' && mainMap) {
          mainMap.invalidateSize({ pan: false });
        }
      }, 330);
    };

    window.collapseOrClosePanel = function () {
      const panel = document.getElementById('mapRightPanel');
      if (panel && panel.classList.contains('expanded')) {
        collapseRightPanel();
      } else {
        closeRightPanel();
      }
    };

    function initBottomSheetGestures() {
      const panel = document.getElementById('mapRightPanel');
      const header = document.getElementById('panelHeader');
      if (!panel || !header) return;

      let startY = 0;
      let currentY = 0;
      let isTouching = false;
      let startTime = 0;

      // Handle swipe anywhere on the panel during peek state, or on header during expanded state
      panel.addEventListener('touchstart', (e) => {
        if (e.target.closest('.panel-close-btn') || e.target.closest('input') || e.target.closest('textarea')) return;
        // In expanded mode, touches on scroll content should do normal scrolling unless on header
        if (panel.classList.contains('expanded') && !e.target.closest('.panel-header')) return;
        startY = e.touches[0].clientY;
        currentY = startY;
        isTouching = true;
        startTime = Date.now();
      }, { passive: true });

      panel.addEventListener('touchmove', (e) => {
        if (!isTouching) return;
        currentY = e.touches[0].clientY;
      }, { passive: true });

      panel.addEventListener('touchend', (e) => {
        if (!isTouching) return;
        isTouching = false;
        const deltaY = currentY - startY;
        const elapsed = Date.now() - startTime;

        // Swiped UP (adjust upwards)
        if (deltaY < -20 || (deltaY < -8 && elapsed < 250)) {
          expandRightPanel();
        }
        // Swiped DOWN (adjust downwards)
        else if (deltaY > 20 || (deltaY > 8 && elapsed < 250)) {
          if (panel.classList.contains('expanded')) {
            collapseRightPanel();
          } else {
            closeRightPanel();
          }
        }
      }, { passive: true });

      // Tap on header toggles peek <-> expanded
      header.addEventListener('click', (e) => {
        if (e.target.closest('.panel-close-btn')) return;
        if (window.innerWidth <= 780) {
          if (panel.classList.contains('expanded')) {
            collapseRightPanel();
          } else {
            expandRightPanel();
          }
        }
      });

      // Also allow pulling down on the top of scroll container when expanded
      const scrollEl = panel.querySelector('.scroll');
      if (scrollEl) {
        let scrollStartY = 0;
        scrollEl.addEventListener('touchstart', (e) => {
          scrollStartY = e.touches[0].clientY;
        }, { passive: true });

        scrollEl.addEventListener('touchend', (e) => {
          const deltaY = e.changedTouches[0].clientY - scrollStartY;
          if (scrollEl.scrollTop <= 2 && deltaY > 45 && panel.classList.contains('expanded')) {
            collapseRightPanel();
          }
        }, { passive: true });
      }
    }

    initBottomSheetGestures();

    // pinFeature: the area under the clicked pin (a record can have a pin per barangay), opened instead of
    // the record's first area.
    function selectZone(i, pinFeature = null) {
      if (rejectedRevisionIndex >= 0) {
        cancelRejectedDelineationRevision(false);
      }
      if (boundaryEdit) {
        if (!confirmDiscardBoundaryEdit(() => selectZone(i, pinFeature))) return;
        cancelBoundaryEdit(false);
      }
      document.getElementById('boundaryEditActions')?.style.setProperty('display', 'none');
      currentSelectedZoneIndex = i;
      let z = zones[i];
      if (quickJumpInput && z) quickJumpInput.value = z.name;
      document.querySelectorAll('.zone-row').forEach((r, j) => r.classList.toggle('sel', j === i));

      if (z?.id) {
        const pinKey = pinFeature?.coords ? featureGeometryKey(pinFeature) : null;
        const pinIndex = pinKey
          ? drawnFeatures.findIndex(f => f.delineation_id === z.id && featureGeometryKey(f) === pinKey)
          : -1;
        const featureIndex = pinIndex >= 0 ? pinIndex : drawnFeatures.findIndex(f => f.delineation_id === z.id);
        if (featureIndex >= 0) {
          selectDrawnFeature(featureIndex);
          return;
        }
      }
      document.getElementById('dName').textContent = z.name;
      document.getElementById('dArea').textContent = z.area;
      document.getElementById('dStatus').textContent = z.status;
      document.getElementById('dStatus').className = `d-val ${z.sc}`;
      document.getElementById('dGenus').textContent = z.genus;
      document.getElementById('dScan').textContent = z.scan;
      loadAnnualObservationCharts(z.id);

      const removeBtn = document.getElementById('removeDelineationBtn');
      if (removeBtn) {
        setRemoveDelineationVisible(false);
      }

      openRightPanel();
      selectedDrawnIndex = -1;
      document.getElementById('delineationInfoCard').style.display = 'none';
      document.getElementById('zoneDetailsContent').style.display = 'block';
      document.getElementById('expertReviewActions')?.style.setProperty('display', 'none');
      resetExpertRejectionPrompt();
      const feature = z.feature;
      if (feature?.type === 'point' && Array.isArray(feature.coords)) {
        mainMap.flyTo([z.lat, z.lng], Math.max(mainMap.getZoom(), 16), { duration: 0.8 });
      } else {
        const points = extractPoints(feature?.coords)
          .filter(point => Number.isFinite(point[0]) && Number.isFinite(point[1]));
        if (points.length > 0) {
          const bounds = L.latLngBounds(points.map(point => L.latLng(point[0], point[1])));
          mainMap.flyToBounds(bounds, { padding: [50, 50], maxZoom: 17, duration: 0.8 });
        } else {
          mainMap.flyTo([z.lat, z.lng], Math.max(mainMap.getZoom(), 14), { duration: 0.8 });
        }
      }
      polys[i].openPopup();
    }

    // Expert Recommender-tab entries for this delineation, plus the review-time free text.
    function renderDelineationPlantingRecommendation(feature) {
      const recommendationEl = document.getElementById('delineationPlantingRecommendation');
      if (!recommendationEl) return;

      const entries = Array.isArray(feature?.planting_recommendations) ? feature.planting_recommendations : [];
      const reviewText = feature?.planting_recommendation?.trim() || '';
      if (!entries.length) {
        recommendationEl.textContent = reviewText || 'No recommendation provided';
        return;
      }

      const blocks = entries.map(entry => {
        const color = PLANTING_SUITABILITY_COLORS[entry.suitability] || '#7a9a7a';
        const generaHtml = ratedGeneraHtml(entry, 'No genus (not suitable for planting)');
        const byline = entry.expert_name ? ` · by ${escapeHtml(entry.expert_name)}` : '';
        const note = entry.recommendation?.trim()
          ? `<div style="margin-top:4px;color:#4a6a4a;">${escapeHtml(entry.recommendation.trim())}</div>`
          : '';
        return `<div class="planting-rec-entry">`
          + `<div style="font-weight:700;color:${color};"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${color};margin-right:5px;"></span>${escapeHtml(entry.suitability_label || entry.suitability)}<span style="color:#7a9a7a;font-weight:500;">${byline}</span></div>`
          + `<div style="margin-top:4px;"><span style="color:#7a9a7a;">Recommended genus:</span> ${generaHtml}</div>`
          + note
          + `</div>`;
      });
      if (reviewText) {
        blocks.push(`<div class="planting-rec-entry"><div style="color:#7a9a7a;">Review note:</div><div style="color:var(--fg-4a6a4a, #4a6a4a);">${escapeHtml(reviewText)}</div></div>`);
      }
      recommendationEl.innerHTML = blocks.join('');
    }

    function updateDelineationRecommendationVisibility(feature = drawnFeatures[selectedDrawnIndex]) {
      const recommendationRow = document.getElementById('delineationPlantingRecommendation')?.closest('.d-row');
      if (!recommendationRow) return;
      const canViewRecommendation = isExpertUser || !!feature?.is_approved;
      recommendationRow.style.display = canViewRecommendation ? '' : 'none';
    }

    function selectDrawnFeature(i, options = {}) {
      if (rejectedRevisionIndex >= 0 && i !== rejectedRevisionIndex) {
        const revisionFeature = drawnFeatures[rejectedRevisionIndex];
        const nextFeature = drawnFeatures[i];
        if (!nextFeature || Number(nextFeature.delineation_id) !== Number(revisionFeature?.delineation_id)) {
          cancelRejectedDelineationRevision(false);
        }
      }
      if (boundaryEdit && Number(drawnFeatures[i]?.delineation_id) !== Number(boundaryEdit.delineationId)) {
        if (!confirmDiscardBoundaryEdit(() => selectDrawnFeature(i, options))) return;
        cancelBoundaryEdit(false);
      }
      const feature = drawnFeatures[i];
      if (!feature) return;
      updateDelineationRecommendationVisibility(feature);
      selectedDrawnIndex = i;
      resetExpertRejectionPrompt();

      openRightPanel();
      loadAnnualObservationCharts(feature.delineation_id);

      document.getElementById('delineationInfoCard').style.display = 'block';
      document.getElementById('zoneDetailsContent').style.display = 'none';

      // View first, edit on demand: the genus and notes form is only for a new drawing (to save it) and while
      // the area is being edited (Edit Delineation, or a resident's revision). A saved area that is only being
      // looked at shows its genus and notes as text, and Edit Delineation saves any change to them.
      const editingDetails = !feature.delineation_id || !!feature.is_editing_boundary || !!feature.is_editing_revision;
      const genusEditor = document.getElementById('delineationGenusEditor');
      const generaRow = document.querySelector('.d-row-genera');
      const notesEditor = document.getElementById('delineationNotesEditor');
      if (genusEditor) genusEditor.style.display = editingDetails ? '' : 'none';
      if (generaRow) generaRow.style.display = feature.delineation_id && !editingDetails ? '' : 'none';
      if (notesEditor) notesEditor.style.display = editingDetails ? '' : 'none';
      // The "Details" heading belongs to the genus and notes fields.
      const detailsTitle = document.getElementById('delineationDetailsTitle');
      if (detailsTitle) detailsTitle.style.display = editingDetails ? '' : 'none';
      const notesRow = document.getElementById('delineationNotesRow');
      if (notesRow) {
        const notesText = String(feature.notes || '').trim();
        notesRow.style.display = feature.delineation_id && !editingDetails && notesText ? '' : 'none';
        document.getElementById('delineationNotesView').textContent = notesText || '-';
      }
      // The panel is titled with the area itself, not a generic "Selected Zone".
      const panelTitle = document.getElementById('panelHeaderTitle');
      if (panelTitle) {
        panelTitle.textContent = feature.delineation_id
          ? (String(feature.label || feature.name || feature.location || '').trim() || 'Saved delineation')
          : 'New area';
        panelTitle.title = panelTitle.textContent;
      }

      const removeBtn = document.getElementById('removeDelineationBtn');
      if (removeBtn) {
        const isUnsaved = !feature.delineation_id;
        // Unsaved shapes (hand-drawn or AI draft areas) can be dropped one by one before saving.
        // Experts can remove any saved delineation (approved ones included); a resident's rejected one only
        // once the resident's week to revise it is over. Hidden while editing, like Delete on the
        // Planting Recommendation panel.
        const canExpertRemove = expertCanRemoveDelineation(feature);
        const canOwnerRemove = feature.is_own && !feature.is_approved;
        setRemoveDelineationVisible((isUnsaved || canOwnerRemove || canExpertRemove) && !feature.is_editing_revision && !feature.is_editing_boundary);
        const removeLabel = removeBtn.querySelector('span'); // absent while the button shows its busy spinner
        if (removeLabel) removeLabel.textContent = isUnsaved
          ? 'Remove this area'
          : (canExpertRemove && !feature.is_own && feature.is_rejected && !feature.is_approved ? 'Remove rejected delineation' : 'Remove delineation');
      }
      updateBoundaryEditActions(feature);
      const lastEditedRow = document.getElementById('delineationLastEditedRow');
      if (lastEditedRow) {
        const editedBy = feature.last_revised_by_name;
        lastEditedRow.style.display = feature.delineation_id && editedBy ? '' : 'none';
        const editedAt = feature.last_revised_at ? new Date(feature.last_revised_at) : null;
        document.getElementById('delineationLastEditedBy').textContent = editedBy
          ? (editedAt && !isNaN(editedAt) ? `${editedBy} (${editedAt.toLocaleDateString()})` : editedBy)
          : '-';
      }
      const revisionActions = document.getElementById('rejectedRevisionActions');
      if (revisionActions) {
        const canRevise = feature.is_own && feature.is_rejected && !feature.is_approved;
        // '' (not 'block') when shown: on mobile the CSS makes the wrapper display:contents so Resubmit floats.
        revisionActions.style.display = canRevise ? '' : 'none';
        document.getElementById('startRejectedRevisionBtn').style.display = canRevise && !feature.is_editing_revision ? 'block' : 'none';
        document.getElementById('revisionEditingNote').style.display = feature.is_editing_revision ? 'flex' : 'none';
        document.getElementById('revisionActionRow').style.display = feature.is_editing_revision ? '' : 'none';
      }

      // "Source": where the boundary came from. Delineations are only drawn as areas, so the shape says nothing.
      // A drone re-survey of an area already on the map: approving it updates that area's boundary.
      document.getElementById('delineationFeatureType').textContent = feature.reassesses
        ? `Drone re-survey of "${feature.reassesses.name}" (approving it updates that area)`
        : feature.drone_imagery_layer_id
          ? 'Drone imagery (AI-assisted)'
          : (feature.source === 'ai' ? 'Drone imagery AI (draft)'
            : feature.source === 'shapefile' ? 'Imported from a shapefile'
              : feature.source === 'gps' ? 'Walked with GPS' : 'Drawn on the map');
      document.getElementById('delineationFeatureArea').textContent = formatFeatureAreaHectares(feature);
      renderDelineationOverlaps(feature);
      const locationEl = document.getElementById('delineationFeatureLocation');
      if (locationEl) {
        updateFeatureLocationDisplay(feature, i);
      }
      document.getElementById('delineationNotes').value = feature.notes || '';
      updateSaveButtonState();

      // Mangrove Genus Present
      currentSelectedGenera = Array.isArray(feature.genera) ? [...feature.genera] : [];
      currentGenusCanopy = feature.genus_canopy || null;
      renderDelineationGenera(currentSelectedGenera);

      const createdByEl = document.getElementById('delineationCreatedBy');
      const statusEl = document.getElementById('delineationReviewStatus');
      const rejectionBox = document.getElementById('delineationRejectionBox');
      const rejectionNotes = document.getElementById('delineationRejectionNotes');

      const delineatedBy = feature.created_by || feature.submitted_by || feature.user?.name || authUserName || 'Unknown user';
      if (createdByEl) {
        createdByEl.textContent = delineatedBy;
      }

      let statusLabel = 'Pending review';
      let statusClass = 'ca';
      if (feature.is_rejected) {
        statusLabel = 'Rejected';
        statusClass = 'cr';
      } else if (feature.is_approved) {
        const approverName = feature.approved_by_name || feature.approved_by || feature.created_by || feature.submitted_by;
        statusLabel = feature.is_own ? 'Approved' : (approverName ? `Approved (${approverName})` : 'Approved');
        statusClass = 'cg';
      }
      statusEl.textContent = statusLabel;
      statusEl.className = `d-val ${statusClass}`;

      renderDelineationPlantingRecommendation(feature);

      if (feature.is_rejected && feature.rejection_notes) {
        rejectionBox.style.display = 'block';
        rejectionNotes.textContent = feature.rejection_notes;
      } else {
        rejectionBox.style.display = 'none';
        rejectionNotes.textContent = '';
      }
      renderRejectionHint(feature);

      const expertReview = document.getElementById('expertReviewActions');
      if (expertReview) {
        const canReview = isExpertUser && feature.delineation_id && !feature.is_own
          && !feature.is_approved && !feature.is_rejected;
        expertReview.style.display = canReview ? 'block' : 'none';
        expertReview.dataset.delineationId = canReview ? String(feature.delineation_id) : '';
      }

      // "Save delineation" only saves new drawings. On a saved record (e.g. opened from a notification) it
      // would just float, disabled, over Approve / Reject and the other record buttons.
      const newDrawingSaveBtn = document.getElementById('saveBtn');
      if (newDrawingSaveBtn) {
        newDrawingSaveBtn.style.display = feature.delineation_id ? 'none' : '';
      }
      // The draft warning goes with it (unsaved shapes are only kept in the login session).
      const draftNote = document.getElementById('delineationDraftNote');
      if (draftNote) draftNote.hidden = !!feature.delineation_id;
      // Field photos of a saved area (field-photos-scripts).
      showFieldPhotos(feature);

      // Fly/fit to the clicked delineated feature (skipped when restoring undo/redo history)
      if (options.fly !== false && typeof mainMap !== 'undefined' && mainMap && Array.isArray(feature.coords) && feature.coords.length > 0) {
        if (feature.type === 'point') {
          mainMap.flyTo([feature.coords[0], feature.coords[1]], Math.max(mainMap.getZoom(), 14), { duration: 0.8 });
        } else {
          // For lines and polygons, fit the map to the bounding box of all coordinates
          try {
            const latLngs = feature.coords.map(c => Array.isArray(c) ? L.latLng(c[0], c[1]) : null).filter(Boolean);
            if (latLngs.length > 0) {
              const bounds = L.latLngBounds(latLngs);
              mainMap.flyToBounds(bounds, { padding: [50, 50], maxZoom: 17, duration: 0.8 });
            }
          } catch (err) {
            console.warn('flyToBounds error:', err);
          }
        }
      }
    }

    // Tells the owner of a rejected delineation it can still be fixed and resubmitted (the revise buttons only exist
    // on the Delineate page, so the Map page links there), and tells experts they may remove it.
    // Rejected delineations get REJECTED_REMOVAL_GRACE_DAYS (server side, 7) for the resident to revise them;
    // `removable_after` is when that ends. Without it (older payloads) the server decides when Remove is pressed.
    function rejectedRemovalDate(feature) {
      const date = feature?.removable_after ? new Date(feature.removable_after) : null;
      return date && !isNaN(date) ? date : null;
    }

    function rejectedRemovalOpen(feature) {
      const date = rejectedRemovalDate(feature);
      return !date || date.getTime() <= Date.now();
    }

    // Mirrors ExpertController::destroyDelineation: any saved record, except a resident's rejected one
    // still inside its revision week.
    function expertCanRemoveDelineation(feature) {
      if (!isExpertUser || !feature?.delineation_id) return false;
      const residentRejected = !feature.is_own && feature.is_rejected && !feature.is_approved;
      return !residentRejected || rejectedRemovalOpen(feature);
    }

    function formatRemovalDate(date) {
      return date.toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
    }

    function renderRejectionHint(feature) {
      const hint = document.getElementById('delineationRejectionHint');
      if (!hint) return;
      hint.replaceChildren();
      const rejected = feature.delineation_id && feature.is_rejected && !feature.is_approved;
      const ownRejected = rejected && feature.is_own && !isExpertUser;
      const expertView = rejected && isExpertUser && !feature.is_own;
      hint.style.display = ownRejected || expertView ? 'block' : 'none';
      const removalDate = rejectedRemovalDate(feature);

      if (expertView) {
        hint.textContent = rejectedRemovalOpen(feature)
          ? 'The resident\'s week to revise this delineation is over. If it is no longer needed, use "Remove rejected delineation" below to delete it.'
          : `The resident has until ${formatRemovalDate(removalDate)} to revise and resubmit this delineation. After that you can remove it.`;
        return;
      }
      if (!ownRejected) return;

      const deadline = document.createElement('strong');
      deadline.textContent = removalDate
        ? (rejectedRemovalOpen(feature)
          ? 'Your week to revise it has passed, and an expert may remove it at any time.'
          : `Revise it by ${formatRemovalDate(removalDate)}, or an expert may remove it.`)
        : 'If it is not revised within a week, an expert may remove it.';

      if (APP_PAGE === 'delineate') {
        hint.append('This delineation can still be edited. Use "Revise rejected delineation" below to fix it and resubmit it for review. ', deadline);
      } else {
        hint.append('This delineation can still be edited and resubmitted. ');
        const link = document.createElement('a');
        link.href = `${delineatePageUrl}?delineation=${encodeURIComponent(feature.delineation_id)}`;
        link.textContent = 'Revise it on the Delineate page';
        hint.append(link, '. ', deadline);
      }
    }

    function finishRejectedDelineationRevision() {
      resetAreaDrawingOnExit(); // left while drawing a new area: drop the unfinished shape
      rejectedRevisionIndex = -1;
      rejectedRevisionFeatureIndexes = [];
      rejectedRevisionOriginalFeatures = [];
      isEditingRejectedRevision = false;
      rejectedRevisionControlStates.forEach((wasDisabled, control) => {
        control.disabled = wasDisabled;
      });
      rejectedRevisionControlStates.clear();
      document.getElementById('rejectedRevisionActions')?.style.setProperty('display', 'none');
      updateAreaEditButtons();
    }

    function setRejectedRevisionControlsLocked(locked, includeHistoryControls = true) {
      const historyControls = includeHistoryControls ? ', #undoBtn, #redoBtn' : '';
      const controls = document.querySelectorAll(`#drawTypeSelect, .draw-btn${historyControls}, #saveBtn, #editModeBtn`);
      if (locked) {
        rejectedRevisionControlStates = new Map();
        controls.forEach(control => {
          rejectedRevisionControlStates.set(control, control.disabled);
          control.disabled = true;
        });
        return;
      }

      rejectedRevisionControlStates.forEach((wasDisabled, control) => {
        control.disabled = wasDisabled;
      });
      rejectedRevisionControlStates.clear();
    }

    function cancelRejectedDelineationRevision(restoreSelection = true) {
      if (rejectedRevisionIndex < 0 || !rejectedRevisionOriginalFeatures.length) return;
      rejectedRevisionFeatureIndexes.forEach((featureIndex, snapshotIndex) => {
        drawnFeatures[featureIndex] = rejectedRevisionOriginalFeatures[snapshotIndex];
      });
      // Areas drawn during the revision go too (appended after the original shapes); removed ones came back above.
      drawnFeatures = drawnFeatures.filter(item => !item?.added_in_boundary_edit);
      if (selectedDrawnIndex >= drawnFeatures.length) selectedDrawnIndex = rejectedRevisionFeatureIndexes[0] ?? -1;
      const selectedIndex = selectedDrawnIndex;
      finishRejectedDelineationRevision();
      redrawFeatures();
      if (restoreSelection && selectedDrawnIndex === selectedIndex && selectedIndex >= 0) {
        selectDrawnFeature(selectedIndex);
      }
    }

    function beginRejectedDelineationRevision() {
      const feature = drawnFeatures[selectedDrawnIndex];
      if (!feature?.is_own || !feature.is_rejected || feature.is_approved) return;

      rejectedRevisionIndex = selectedDrawnIndex;
      rejectedRevisionFeatureIndexes = drawnFeatures
        .map((item, index) => Number(item.delineation_id) === Number(feature.delineation_id) ? index : -1)
        .filter(index => index >= 0);
      rejectedRevisionOriginalFeatures = rejectedRevisionFeatureIndexes
        .map(index => JSON.parse(JSON.stringify(drawnFeatures[index])));
      isEditingRejectedRevision = true;
      rejectedRevisionFeatureIndexes.forEach(index => {
        drawnFeatures[index].is_editing_revision = true;
      });
      setRejectedRevisionControlsLocked(true);
      const drawTypeSelect = document.getElementById('drawTypeSelect');
      if (drawTypeSelect) drawTypeSelect.value = '';
      drawingMode = null;
      updateDrawingCursor();
      document.querySelectorAll('.draw-btn').forEach(button => button.classList.remove('active'));
      redrawFeatures();
      selectDrawnFeature(selectedDrawnIndex);
      zoomToSmallBoundaryEdit();
    }

    async function submitRejectedDelineationRevision() {
      const feature = drawnFeatures[rejectedRevisionIndex];
      const selectedFeature = drawnFeatures[selectedDrawnIndex];
      if (!feature || !isEditingRejectedRevision) return;

      const notes = document.getElementById('delineationNotes')?.value.trim() || ''; // optional

      if (addingAreaToEdit && currentFeature) {
        window.AppActions.notify('Finish the new area first (click its first point), or stop drawing it.', 'error');
        return;
      }
      stopBoundaryAreaDrawing();
      // The original shapes plus any area drawn during the revision, without the removed ones.
      const revisedShapes = shapeEditFeatures();
      const delineationFeatures = revisedShapes
        .map(item => ({
          type: item.type,
          coords: item.coords,
          genera: item === selectedFeature ? currentSelectedGenera : (Array.isArray(item.genera) ? item.genera : []),
        }));

      const submitRevisionBtn = document.getElementById('saveRejectedRevisionBtn');
      if (submitRevisionBtn?.dataset.loading === 'true') return;
      const confirmed = await window.AppActions.confirm({
        title: 'Submit revision?',
        message: 'The revised delineation is sent back to the experts for review.',
        confirmLabel: 'Submit',
      });
      if (!confirmed || submitRevisionBtn?.dataset.loading === 'true') return;
      setButtonLoading(submitRevisionBtn, true, 'Submitting revision...');
      const cancelRevisionBtn = document.getElementById('cancelRejectedRevisionBtn');
      if (cancelRevisionBtn) cancelRevisionBtn.disabled = true;
      try {
        const response = await fetch(reviseDelineationUrlTemplate.replace('__DELINEATION_ID__', encodeURIComponent(feature.delineation_id)), {
          method: 'PUT',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
          },
          body: JSON.stringify({
            features: delineationFeatures,
            name: feature.location?.trim() || feature.label?.trim() || 'Saved delineation',
            notes,
          }),
        });
        const payload = await response.json().catch(() => ({}));
        // Restore the buttons before the panel re-renders its revision controls.
        setButtonLoading(submitRevisionBtn, false);
        if (cancelRevisionBtn) cancelRevisionBtn.disabled = false;
        if (!response.ok || !payload.delineation) {
          throw new Error(payload.message || 'Unable to submit the revised delineation.');
        }

        const relatedFeatures = revisedShapes;
        (payload.delineation.features || []).forEach((savedFeature, index) => {
          const target = relatedFeatures[index];
          if (!target) return;
          Object.assign(target, savedFeature, {
            label: payload.delineation.name,
            notes: payload.delineation.notes,
            is_approved: false,
            is_rejected: false,
            rejection_notes: null,
          });
          delete target.is_editing_revision;
          delete target.added_in_boundary_edit;
        });

        // Areas removed during the revision are gone from the record now; keep the same shape selected.
        const activeFeature = drawnFeatures[selectedDrawnIndex];
        drawnFeatures = drawnFeatures.filter(item => !item?.removed_in_boundary_edit);
        const activeIndex = drawnFeatures.indexOf(activeFeature);
        const selectedIndex = drawnFeatures.indexOf(revisedShapes[0]);
        selectedDrawnIndex = activeIndex;
        finishRejectedDelineationRevision();
        redrawFeatures();
        selectDrawnFeature(activeIndex >= 0 ? activeIndex : selectedIndex);
        // After "Got it", reload from the server so the list, pins and panel show the resubmitted record.
        await showSuccessModal(payload.message || 'Revised delineation submitted for expert review.');
        await refreshMapData({ selectDelineationId: feature.delineation_id });
      } catch (error) {
        setButtonLoading(submitRevisionBtn, false);
        if (cancelRevisionBtn) cancelRevisionBtn.disabled = false;
        window.AppActions.notify(error.message || 'Unable to submit the revised delineation. Please try again.', 'error');
      }
    }

    document.getElementById('startRejectedRevisionBtn')?.addEventListener('click', beginRejectedDelineationRevision);
    document.getElementById('saveRejectedRevisionBtn')?.addEventListener('click', submitRejectedDelineationRevision);
    document.getElementById('cancelRejectedRevisionBtn')?.addEventListener('click', cancelRejectedDelineationRevision);

    // ---- Edit an existing saved delineation's boundary (OSM-style vertex editing) ----
    function canEditDelineationBoundary(feature) {
      if (!feature?.delineation_id) return false;
      if (isExpertUser) return true; // server also enforces: own records + resident records
      return !!feature.is_own && !feature.is_approved && !feature.is_rejected;
    }

    // The Remove button sits in its own zone at the bottom of the panel (dashed line above it).
    function setRemoveDelineationVisible(visible) {
      const zone = document.getElementById('removeDelineationZone');
      if (zone) zone.style.display = visible ? 'block' : 'none';
    }

    function updateBoundaryEditActions(feature) {
      const actions = document.getElementById('boundaryEditActions');
      if (!actions) return;
      const editing = !!(boundaryEdit && feature && Number(feature.delineation_id) === Number(boundaryEdit.delineationId));
      const canEdit = editing || (!isEditingRejectedRevision && !boundaryEdit && canEditDelineationBoundary(feature));
      // '' (not 'block') when shown: on mobile the CSS makes the wrapper display:contents so Save floats.
      actions.style.display = canEdit ? '' : 'none';
      document.getElementById('startBoundaryEditBtn').style.display = canEdit && !editing ? 'block' : 'none';
      document.getElementById('boundaryEditingNote').style.display = editing ? 'flex' : 'none';
      document.getElementById('boundaryEditHint').style.display = editing ? 'block' : 'none';
      document.getElementById('boundaryEditActionRow').style.display = editing ? '' : 'none';
      const recordAs = document.getElementById('boundaryRecordAs');
      if (recordAs) recordAs.style.display = editing ? 'block' : 'none';
      const deleteVertexBtn = document.getElementById('deleteBoundaryVertexBtn');
      deleteVertexBtn.style.display = editing ? 'block' : 'none';
      deleteVertexBtn.disabled = !(editing && selectedEditVertex);
      updateAreaEditButtons();
    }

    // ---- Draw / remove whole areas while editing a delineation ----
    // Works in both edit modes on a saved delineation: "Edit Delineation" (boundaryEdit) and a resident's
    // "Revise rejected delineation" (isEditingRejectedRevision). Each panel has its own pair of buttons
    // (data-area-edit="boundary" | "revision"); only the active mode's pair is shown.
    function areaEditMode() {
      if (boundaryEdit) return 'boundary';
      if (isEditingRejectedRevision) return 'revision';
      return null;
    }

    function editedDelineationId() {
      if (boundaryEdit) return boundaryEdit.delineationId;
      if (isEditingRejectedRevision) return drawnFeatures[rejectedRevisionIndex]?.delineation_id ?? null;
      return null;
    }

    function updateAreaEditButtons() {
      const mode = areaEditMode();
      const shapes = shapeEditFeatures();
      const remaining = shapes.length;
      const selectedIsPart = shapes.includes(drawnFeatures[selectedDrawnIndex]);
      // A delineation holds at most MAX_FEATURES_PER_DELINEATION shapes (the server's limit too); AI drone
      // delineations can already have that many.
      const full = !addingAreaToEdit && remaining >= MAX_FEATURES_PER_DELINEATION;

      document.querySelectorAll('.area-edit-add').forEach(button => {
        const shown = button.dataset.areaEdit === mode;
        button.style.display = shown ? 'block' : 'none';
        button.disabled = shown && full;
        button.title = shown && full
          ? `This delineation already has ${MAX_FEATURES_PER_DELINEATION} areas, the most it can hold. Remove one to draw another.`
          : '';
        button.classList.toggle('active', shown && addingAreaToEdit);
        button.setAttribute('aria-pressed', shown && addingAreaToEdit ? 'true' : 'false');
        button.innerHTML = shown && addingAreaToEdit
          ? '<i class="bi bi-x-circle"></i> <span>Stop drawing the new area</span>'
          : '<i class="bi bi-plus-square-dotted"></i> <span>Draw a new area</span>';
      });
      document.querySelectorAll('.area-edit-remove').forEach(button => {
        const shown = button.dataset.areaEdit === mode;
        button.style.display = shown ? 'block' : 'none';
        button.disabled = !shown || !selectedIsPart || remaining < 2 || addingAreaToEdit;
        button.title = remaining < 2
          ? 'A delineation needs at least one area. To delete the whole record, use Remove delineation.'
          : 'Takes the selected area out of this delineation when you save.';
      });
      // A disabled button shows no tooltip, so say why on the panel when there is only one area.
      document.querySelectorAll('.area-edit-note').forEach(note => {
        note.textContent = 'This delineation has only one area, so it cannot be removed. To delete the whole record, cancel and use Remove delineation.';
        note.style.display = note.dataset.areaEdit === mode && remaining < 2 ? 'block' : 'none';
      });
    }

    // The shapes of the delineation being edited, in map order: the original ones and any drawn during the
    // edit, without those removed during it.
    function shapeEditFeatures() {
      const delineationId = editedDelineationId();
      if (delineationId === null || delineationId === undefined) return [];
      return drawnFeatures.filter(item => item && !item.removed_in_boundary_edit
        && Number(item.delineation_id) === Number(delineationId));
    }

    // Take the selected shape out of the delineation being edited. It is only flagged (hidden), so
    // Cancel restores it with the original shapes (and Undo, where it is available); Save leaves it out.
    function removeSelectedBoundaryArea() {
      if (!areaEditMode() || addingAreaToEdit) return;
      const shapes = shapeEditFeatures();
      const feature = drawnFeatures[selectedDrawnIndex];
      if (!shapes.includes(feature)) return;
      if (shapes.length < 2) {
        window.AppActions.notify('A delineation needs at least one area. To delete the whole record, use Remove delineation.', 'error');
        return;
      }
      feature.removed_in_boundary_edit = true;
      selectedEditVertex = null;
      saveDrawingStateToHistory();
      // Select one of the areas that stay, so the panel keeps showing this delineation.
      const next = shapeEditFeatures()[0];
      redrawFeatures();
      selectDrawnFeature(drawnFeatures.indexOf(next));
      redrawFeatures();
      window.AppActions.notify(areaEditMode() === 'revision'
        ? 'Area removed. Resubmit to keep it this way, or Cancel to undo.'
        : 'Area removed. Save changes to keep it this way, or Cancel to undo.');
    }

    // Draw another area into the delineation being edited. Clicking again stops (an unfinished shape is dropped).
    function toggleBoundaryAreaDrawing() {
      if (!areaEditMode()) return;
      if (addingAreaToEdit) {
        stopBoundaryAreaDrawing();
        return;
      }
      if (shapeEditFeatures().length >= MAX_FEATURES_PER_DELINEATION) {
        window.AppActions.notify(`This delineation already has ${MAX_FEATURES_PER_DELINEATION} areas, the most it can hold. Remove one to draw another.`, 'error');
        return;
      }
      addingAreaToEdit = true;
      selectedEditVertex = null;
      currentFeature = null;
      // Drawn like on the Delineate page: an open line of clicked points that only becomes an area when it
      // is closed (first point clicked again, or a double-click), never a polygon as soon as it has 3 points.
      drawingMode = 'line';
      updateDrawingCursor();
      mainMap.doubleClickZoom.disable();
      redrawFeatures();
      updateAreaEditButtons();
      window.AppActions.notify('Click around the new area on the map, then click its first point or double-click to close it.');
    }

    function stopBoundaryAreaDrawing() {
      if (!addingAreaToEdit) return;
      addingAreaToEdit = false;
      currentFeature = null;
      drawingMode = null;
      updateDrawingCursor();
      mainMap.doubleClickZoom.enable();
      snapMarker.setStyle({ opacity: 0, fillOpacity: 0 });
      redrawFeatures();
      updateAreaEditButtons();
    }

    // Leaving an edit (save, submit or cancel) while drawing a new area: drop the unfinished shape and the mode.
    function resetAreaDrawingOnExit() {
      if (!addingAreaToEdit) return;
      addingAreaToEdit = false;
      currentFeature = null;
      drawingMode = null;
      updateDrawingCursor();
      mainMap.doubleClickZoom.enable();
    }

    // A new shape started while drawing into the edited delineation: it belongs to that record (status, name,
    // genera as a starting point) and is editable like its other shapes. Its location is worked out on save.
    function newBoundaryEditArea() {
      const template = shapeEditFeatures().find(item => !item.added_in_boundary_edit) || {};
      return {
        ...template,
        type: 'line', // finishAreaDrawing() turns it into an area when it is closed
        coords: [],
        location: null,
        location_status: null,
        location_details: null,
        genera: Array.isArray(template.genera) ? [...template.genera] : [],
        is_editing_boundary: areaEditMode() === 'boundary',
        is_editing_revision: areaEditMode() === 'revision',
        added_in_boundary_edit: true,
      };
    }

    // Called right after a drawn area is added to drawnFeatures.
    function finishBoundaryAreaIfAdding() {
      if (!addingAreaToEdit) return;
      addingAreaToEdit = false;
      mainMap.doubleClickZoom.enable();
      updateAreaEditButtons();
    }

    // The notes typed while editing, compared with what the delineation had when the edit began.
    function boundaryEditNotes() {
      return document.getElementById('delineationNotes')?.value.trim() ?? '';
    }

    function boundaryEditNotesChanged() {
      return !!boundaryEdit && boundaryEditNotes() !== boundaryEdit.originalNotes;
    }

    // Shapes, genera (per shape) or notes: any of them counts as a change to save.
    function boundaryEditHasChanges() {
      if (!boundaryEdit) return false;
      if (shapeEditFeatures().some(item => item.added_in_boundary_edit)) return true;
      if (drawnFeatures.some(item => item?.removed_in_boundary_edit
        && Number(item.delineation_id) === Number(boundaryEdit.delineationId))) return true;
      if (boundaryEditNotesChanged()) return true;
      return boundaryEdit.featureIndexes.some((featureIndex, snapshotIndex) => {
        const now = drawnFeatures[featureIndex];
        const before = boundaryEdit.originalFeatures[snapshotIndex];
        return JSON.stringify(now?.coords) !== JSON.stringify(before?.coords)
          || JSON.stringify(now?.genera || []) !== JSON.stringify(before?.genera || []);
      });
    }

    // true = nothing to lose, go on now. Otherwise asks with the shared dialog (partials.action-feedback);
    // if the user agrees, the edit is cancelled and proceed() repeats what they were doing.
    function confirmDiscardBoundaryEdit(proceed) {
      if (!boundaryEditHasChanges()) return true;
      window.AppActions.confirm({
        title: 'Discard changes?',
        message: 'Your unsaved boundary changes are lost.',
        confirmLabel: 'Discard',
        tone: 'danger',
      }).then(ok => {
        if (!ok || !boundaryEdit) return;
        cancelBoundaryEdit(false);
        proceed();
      });
      return false;
    }

    // Expert-only: whether a boundary edit is a correction or an observed change for the timeline.
    function boundaryObservationChoice() {
      const selected = document.querySelector('input[name="boundaryRecordAs"]:checked');
      if (!selected || selected.value !== 'observation') return { record_as: 'correction' };
      return {
        record_as: 'observation',
        observation_date: document.getElementById('boundaryObservationDate')?.value || '',
        observation_source: document.getElementById('boundaryObservationSource')?.value || '',
      };
    }

    function resetBoundaryObservationChoice() {
      const correction = document.querySelector('input[name="boundaryRecordAs"][value="correction"]');
      if (correction) correction.checked = true;
      const fields = document.getElementById('boundaryObservationFields');
      if (fields) fields.hidden = true;
    }

    document.querySelectorAll('input[name="boundaryRecordAs"]').forEach(input => {
      input.addEventListener('change', () => {
        const fields = document.getElementById('boundaryObservationFields');
        if (fields) fields.hidden = boundaryObservationChoice().record_as !== 'observation';
      });
    });

    function finishBoundaryEdit() {
      const previousDrawingMode = boundaryEdit?.previousDrawingMode || null;
      resetAreaDrawingOnExit(); // left while drawing a new area: drop the unfinished shape
      boundaryEdit = null;
      selectedEditVertex = null;
      setBoundaryEditFocus(false);
      resetBoundaryObservationChoice();
      setRejectedRevisionControlsLocked(false);
      // Restore the drawing mode that was active before editing (e.g. line mode on the Delineate page).
      if (document.getElementById('delineationToolbar')?.classList.contains('active')) {
        drawingMode = previousDrawingMode;
        const drawTypeSelect = document.getElementById('drawTypeSelect');
        if (drawTypeSelect) drawTypeSelect.value = previousDrawingMode || '';
        document.querySelectorAll('.draw-btn[data-mode]').forEach(button =>
          button.classList.toggle('active', button.dataset.mode === previousDrawingMode));
      }
      featureHistory = [{
        drawnFeatures: JSON.parse(JSON.stringify(drawnFeatures)),
        currentFeature: currentFeature ? JSON.parse(JSON.stringify(currentFeature)) : null,
      }];
      historyIndex = 0;
      updateHistoryButtons();
    }

    function beginBoundaryEdit() {
      const feature = drawnFeatures[selectedDrawnIndex];
      if (boundaryEdit || isEditingRejectedRevision || !canEditDelineationBoundary(feature)) return;

      const featureIndexes = drawnFeatures
        .map((item, index) => Number(item.delineation_id) === Number(feature.delineation_id) ? index : -1)
        .filter(index => index >= 0);
      boundaryEdit = {
        delineationId: feature.delineation_id,
        featureIndexes,
        originalFeatures: featureIndexes.map(index => JSON.parse(JSON.stringify(drawnFeatures[index]))),
        originalNotes: String(feature.notes || '').trim(),
        previousDrawingMode: drawingMode,
      };
      selectedEditVertex = null;
      featureIndexes.forEach(index => { drawnFeatures[index].is_editing_boundary = true; });
      featureHistory = [{
        drawnFeatures: JSON.parse(JSON.stringify(drawnFeatures)),
        currentFeature: null,
      }];
      historyIndex = 0;

      // Stop any drawing in progress so map clicks don't add new features while editing.
      currentFeature = null;
      drawingMode = null;
      updateDrawingCursor();
      const drawTypeSelect = document.getElementById('drawTypeSelect');
      if (drawTypeSelect) drawTypeSelect.value = '';
      document.querySelectorAll('.draw-btn[data-mode]').forEach(button => button.classList.remove('active'));
      setRejectedRevisionControlsLocked(true, false);
      setBoundaryEditFocus(true);

      redrawFeatures();
      updateHistoryButtons();
      selectDrawnFeature(selectedDrawnIndex);
      zoomToSmallBoundaryEdit();
    }

    // A shape only a few pixels wide turns into a pile of overlapping handles: zoom in so its points can be
    // grabbed. Bigger shapes keep the current view.
    function zoomToSmallBoundaryEdit() {
      const coords = shapeEditFeatures().flatMap(item =>
        item.type === 'point' ? [item.coords] : (Array.isArray(item.coords) ? item.coords : []));
      if (!coords.length) return;
      const bounds = L.latLngBounds(coords);
      if (!bounds.isValid()) return;
      const topLeft = mainMap.latLngToContainerPoint(bounds.getNorthWest());
      const bottomRight = mainMap.latLngToContainerPoint(bounds.getSouthEast());
      const size = Math.max(Math.abs(bottomRight.x - topLeft.x), Math.abs(bottomRight.y - topLeft.y));
      if (size >= 160) return;
      mainMap.fitBounds(bounds, { padding: [80, 80], maxZoom: Math.min(mainMap.getMaxZoom(), 21) });
    }

    // While a boundary is edited, the panel shows only the edit controls and the map toolbar only Undo / Redo
    // (CSS in workspace-styles), so the other info and buttons don't get in the way.
    function setBoundaryEditFocus(on) {
      document.body.classList.toggle('is-boundary-editing', on);
      document.getElementById('mapRightPanel')?.scrollTo?.({ top: 0 });
      document.querySelector('#mapRightPanel .scroll')?.scrollTo?.({ top: 0 });
    }

    function cancelBoundaryEdit(restoreSelection = true) {
      if (!boundaryEdit) return;
      boundaryEdit.featureIndexes.forEach((featureIndex, snapshotIndex) => {
        drawnFeatures[featureIndex] = boundaryEdit.originalFeatures[snapshotIndex];
      });
      // Areas drawn during the edit go too (they were appended after the original shapes).
      drawnFeatures = drawnFeatures.filter(item => !item?.added_in_boundary_edit);
      let selectedIndex = selectedDrawnIndex;
      if (selectedIndex >= drawnFeatures.length) selectedIndex = boundaryEdit.featureIndexes[0] ?? -1;
      finishBoundaryEdit();
      redrawFeatures();
      if (restoreSelection && selectedIndex >= 0) {
        selectDrawnFeature(selectedIndex);
      }
    }

    async function saveBoundaryEdit() {
      if (!boundaryEdit) return;
      if (addingAreaToEdit && currentFeature) {
        window.AppActions.notify('Finish the new area first (click its first point), or stop drawing it.', 'error');
        return;
      }
      stopBoundaryAreaDrawing();
      const { delineationId } = boundaryEdit;
      const selectedFeature = drawnFeatures[selectedDrawnIndex];
      // The original shapes plus any area drawn during the edit.
      const editedFeatures = shapeEditFeatures();

      if (!boundaryEditHasChanges()) {
        cancelBoundaryEdit();
        return;
      }

      const saveBtn = document.getElementById('saveBoundaryEditBtn');
      if (saveBtn?.dataset.loading === 'true') return;
      // Field observations are sent only when they changed (empty clears them); the genus can't be left blank.
      const notesChanged = boundaryEditNotesChanged();
      if (!currentSelectedGenera.length) {
        window.AppActions.notify('Choose at least one Mangrove Genus Present.', 'error');
        document.getElementById('genusQuickSelector')?.classList.add('input-error');
        return;
      }
      const observationChoice = isExpertUser ? boundaryObservationChoice() : { record_as: 'correction' };
      const recordsObservation = observationChoice.record_as === 'observation';
      if (recordsObservation) {
        // Local date, not toISOString() (UTC), so "today" is accepted before 8 AM in the Philippines.
        const now = new Date();
        const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        if (!observationChoice.observation_date) {
          window.AppActions.notify('Enter the date the change was observed.', 'error');
          return;
        }
        if (observationChoice.observation_date > today) {
          window.AppActions.notify('The observation date cannot be in the future.', 'error');
          return;
        }
      }
      const observationYear = recordsObservation ? observationChoice.observation_date.slice(0, 4) : null;
      const confirmed = await window.AppActions.confirm({
        title: recordsObservation ? `Record as the ${observationYear} observation?` : 'Save changes?',
        message: recordsObservation
          ? `The delineation is updated and its area is saved as the ${observationYear} entry in "Changes over time". The previous version is kept as a revision.`
          : 'The delineation is updated; the previous version is kept as a revision. This correction is not added to the timeline.',
        confirmLabel: 'Save',
      });
      if (!confirmed || !boundaryEdit || saveBtn?.dataset.loading === 'true') return;
      setButtonLoading(saveBtn, true, 'Saving changes...');
      const cancelBtn = document.getElementById('cancelBoundaryEditBtn');
      if (cancelBtn) cancelBtn.disabled = true;
      try {
        const response = await fetch(updateBoundaryUrlTemplate.replace('__DELINEATION_ID__', encodeURIComponent(delineationId)), {
          method: 'PUT',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
          },
          body: JSON.stringify({
            features: editedFeatures.map(item => ({
              type: item.type,
              coords: item.coords,
              genera: item === selectedFeature ? currentSelectedGenera : (Array.isArray(item.genera) ? item.genera : []),
            })),
            ...(notesChanged ? { notes: boundaryEditNotes() } : {}),
            ...observationChoice,
          }),
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || !payload.delineation) {
          throw new Error(payload.message || 'Unable to save the boundary changes.');
        }

        (payload.delineation.features || []).forEach((savedFeature, index) => {
          const target = editedFeatures[index];
          if (!target) return;
          Object.assign(target, savedFeature, {
            location_status: savedFeature.location_status || (savedFeature.location ? 'matched' : null),
            last_revised_by_name: payload.delineation.last_revised_by_name || authUserName,
            last_revised_at: payload.delineation.last_revised_at || new Date().toISOString(),
          });
        });
        editedFeatures.forEach(target => {
          target.notes = payload.delineation.notes ?? target.notes;
          delete target.is_editing_boundary;
          delete target.added_in_boundary_edit;
        });

        // Areas removed during the edit are gone from the record now; keep the same shape selected.
        const activeFeature = drawnFeatures[selectedDrawnIndex];
        drawnFeatures = drawnFeatures.filter(item => !item?.removed_in_boundary_edit);
        const activeIndex = drawnFeatures.indexOf(activeFeature);
        selectedDrawnIndex = activeIndex;
        finishBoundaryEdit();
        redrawFeatures();
        if (activeIndex >= 0) selectDrawnFeature(activeIndex);
        // After "Got it", reload from the server so the new area, location and "last edited by" show everywhere.
        await showSuccessModal(payload.message || 'Delineation updated.', 'Changes saved');
        await refreshMapData({ selectDelineationId: delineationId });
        // Show the new year in "Changes over time" and the coverage trend.
        if (payload.observation_year) loadAnnualObservationCharts(delineationId);
      } catch (error) {
        window.AppActions.notify(error.message || 'Unable to save the boundary changes. Please try again.', 'error');
      } finally {
        setButtonLoading(saveBtn, false);
        if (saveBtn) saveBtn.disabled = false;
        if (cancelBtn) cancelBtn.disabled = false;
      }
    }

    function deleteSelectedEditVertex() {
      if (!selectedEditVertex) return;
      const { featureIndex, vertexIndex } = selectedEditVertex;
      const feature = drawnFeatures[featureIndex];
      if (feature) deleteEditableVertex(feature, featureIndex, vertexIndex);
    }

    document.getElementById('startBoundaryEditBtn')?.addEventListener('click', beginBoundaryEdit);
    document.getElementById('saveBoundaryEditBtn')?.addEventListener('click', saveBoundaryEdit);
    document.getElementById('cancelBoundaryEditBtn')?.addEventListener('click', () => cancelBoundaryEdit());
    document.getElementById('deleteBoundaryVertexBtn')?.addEventListener('click', deleteSelectedEditVertex);
    // Both panels' area buttons (Edit Delineation and Revise rejected delineation).
    document.querySelectorAll('.area-edit-add').forEach(button => button.addEventListener('click', toggleBoundaryAreaDrawing));
    document.querySelectorAll('.area-edit-remove').forEach(button => button.addEventListener('click', removeSelectedBoundaryArea));
    document.addEventListener('keydown', (event) => {
      if (!selectedEditVertex || !isGeometryEditLocked()) return;
      if (event.key !== 'Delete' && event.key !== 'Backspace') return;
      const tag = (event.target?.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || event.target?.isContentEditable) return;
      event.preventDefault();
      deleteSelectedEditVertex();
    });

    // Vertex helpers shared by all editable line/area geometry.
    function editableRingInfo(feature) {
      const coords = Array.isArray(feature.coords) ? feature.coords : [];
      const first = coords[0];
      const last = coords[coords.length - 1];
      const closed = feature.type === 'area' && coords.length > 3 && first && last
        && Number(first[0]) === Number(last[0]) && Number(first[1]) === Number(last[1]);
      return { ring: closed ? coords.slice(0, -1) : coords.slice(), closed };
    }

    function commitEditableRing(feature, ring, closed) {
      feature.coords = closed && ring.length ? [...ring, [ring[0][0], ring[0][1]]] : ring;
    }

    function afterEditableGeometryChange(feature, featureIndex) {
      delete feature.location;
      delete feature.location_status;
      delete feature.location_details;
      saveDrawingStateToHistory();
      redrawFeatures();
      if (featureIndex === selectedDrawnIndex) {
        document.getElementById('delineationFeatureArea').textContent = formatFeatureAreaHectares(feature);
        updateFeatureLocationDisplay(feature, featureIndex);
      }
      updateBoundaryEditActions(drawnFeatures[selectedDrawnIndex]);
    }

    function refreshSelectedVertexStyles() {
      editVertexHandles.forEach(({ featureIndex, vertexIndex, handle }) => {
        const selected = !!selectedEditVertex
          && selectedEditVertex.featureIndex === featureIndex && selectedEditVertex.vertexIndex === vertexIndex;
        handle.getElement()?.classList.toggle('is-selected', selected);
      });
      updateBoundaryEditActions(drawnFeatures[selectedDrawnIndex]);
    }

    function deleteEditableVertex(feature, featureIndex, vertexIndex) {
      const { ring, closed } = editableRingInfo(feature);
      const minPoints = feature.type === 'area' ? 3 : 2;
      if (ring.length <= minPoints) {
        alert(feature.type === 'area'
          ? 'A polygon needs at least 3 points. Move this point instead of deleting it.'
          : 'A line needs at least 2 points.');
        return;
      }
      ring.splice(vertexIndex, 1);
      commitEditableRing(feature, ring, closed);
      selectedEditVertex = null;
      afterEditableGeometryChange(feature, featureIndex);
    }

    function renderEditableVertices(feature, featureIndex, shape) {
      const isArea = feature.type === 'area';
      const { ring, closed } = editableRingInfo(feature);
      const vertexIcon = (selected) => L.divIcon({
        className: 'delineation-vertex-handle' + (selected ? ' is-selected' : ''),
        html: '<div style="width:12px;height:12px;background:#1a73e8;border:2px solid #ffffff;border-radius:50%;box-shadow:0 1px 4px rgba(0,0,0,0.4);cursor:grab;"></div>',
        iconSize: [12, 12],
        iconAnchor: [6, 6]
      });
      const midpointIcon = L.divIcon({
        className: 'delineation-midpoint-handle',
        html: '<div style="width:10px;height:10px;background:rgba(255,255,255,0.75);border:2px solid #1a73e8;border-radius:50%;opacity:0.8;"></div>',
        iconSize: [10, 10],
        iconAnchor: [5, 5]
      });
      const refreshShape = () => {
        shape.setLatLngs(feature.coords);
        if (featureIndex === selectedDrawnIndex) {
          document.getElementById('delineationFeatureArea').textContent = formatFeatureAreaHectares(feature);
        }
      };

      // Large shapes (e.g. AI-detected areas) would need hundreds of DOM handles, so only points
      // near the current view get handles; panning/zooming re-renders them (see moveend below).
      const view = mainMap.getBounds().pad(0.25);
      const inView = (coord) => view.contains(L.latLng(Number(coord[0]), Number(coord[1])));
      const visibleCount = ring.reduce((count, coord) => count + (inView(coord) ? 1 : 0), 0);
      if (visibleCount < ring.length) editHandlesFollowViewport = true;
      // Midpoint handles double the handle count; when many points are visible, zoom in to add points.
      const showMidpoints = visibleCount <= MAX_MIDPOINT_HANDLES;
      if (!showMidpoints) editHandlesFollowViewport = true;

      // Existing points: drag to move, click to select, double-click / right-click to delete.
      ring.forEach((coord, vIdx) => {
        if (!inView(coord)) return;
        const isSelectedVertex = selectedEditVertex
          && selectedEditVertex.featureIndex === featureIndex && selectedEditVertex.vertexIndex === vIdx;
        const handle = L.marker(coord, {
          draggable: true,
          icon: vertexIcon(isSelectedVertex),
          zIndexOffset: 1000,
          title: 'Drag to move. Double-click or right-click to delete.',
        }).addTo(vertexLayer);
        editVertexHandles.push({ featureIndex, vertexIndex: vIdx, handle });
        handle.on('drag', (e) => {
          ring[vIdx] = [e.latlng.lat, e.latlng.lng];
          commitEditableRing(feature, ring, closed);
          refreshShape();
        });
        handle.on('dragend', () => {
          selectedEditVertex = { featureIndex, vertexIndex: vIdx };
          afterEditableGeometryChange(feature, featureIndex);
        });
        handle.on('click', (e) => {
          if (e?.originalEvent) L.DomEvent.stop(e.originalEvent);
          // Toggle selection without re-rendering so a following double-click still hits this handle.
          const alreadySelected = selectedEditVertex
            && selectedEditVertex.featureIndex === featureIndex && selectedEditVertex.vertexIndex === vIdx;
          selectedEditVertex = alreadySelected ? null : { featureIndex, vertexIndex: vIdx };
          refreshSelectedVertexStyles();
        });
        const removeHandler = (e) => {
          if (e?.originalEvent) L.DomEvent.stop(e.originalEvent);
          deleteEditableVertex(feature, featureIndex, vIdx);
        };
        handle.on('dblclick', removeHandler);
        handle.on('contextmenu', removeHandler);
      });

      // Midpoints between points: drag (or click) to insert a new point on that edge.
      const segmentCount = showMidpoints ? (isArea ? ring.length : ring.length - 1) : 0;
      for (let sIdx = 0; sIdx < segmentCount; sIdx++) {
        const a = ring[sIdx];
        const b = ring[(sIdx + 1) % ring.length];
        if (!a || !b) continue;
        if (!inView(a) && !inView(b)) continue;
        const mid = [(Number(a[0]) + Number(b[0])) / 2, (Number(a[1]) + Number(b[1])) / 2];
        const insertAt = sIdx + 1;
        let inserted = false;
        const midHandle = L.marker(mid, {
          draggable: true,
          icon: midpointIcon,
          title: 'Drag or click to add a point here.',
        }).addTo(vertexLayer);
        midHandle.on('dragstart', () => {
          ring.splice(insertAt, 0, mid);
          inserted = true;
          commitEditableRing(feature, ring, closed);
        });
        midHandle.on('drag', (e) => {
          if (!inserted) return;
          ring[insertAt] = [e.latlng.lat, e.latlng.lng];
          commitEditableRing(feature, ring, closed);
          refreshShape();
        });
        midHandle.on('dragend', () => {
          selectedEditVertex = { featureIndex, vertexIndex: insertAt };
          afterEditableGeometryChange(feature, featureIndex);
        });
        midHandle.on('click', (e) => {
          if (e?.originalEvent) L.DomEvent.stop(e.originalEvent);
          if (inserted) return;
          ring.splice(insertAt, 0, mid);
          commitEditableRing(feature, ring, closed);
          selectedEditVertex = { featureIndex, vertexIndex: insertAt };
          afterEditableGeometryChange(feature, featureIndex);
        });
      }
    }

    function validateDelineationMeta() {
      const genusSelector = document.getElementById('genusQuickSelector');
      const generaValid = Array.isArray(currentSelectedGenera) && currentSelectedGenera.length > 0;
      genusSelector?.classList.toggle('input-error', !generaValid);
      if (!generaValid) {
        alert('Please select at least one Mangrove Genus Present before saving.');
        genusSelector?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        return null;
      }

      // Field observations (notes) are optional.
      const notes = document.getElementById('delineationNotes')?.value.trim() || '';

      const selectedFeature = drawnFeatures[selectedDrawnIndex];
      return {
        name: selectedFeature?.location?.trim() || selectedFeature?.label?.trim() || 'Saved delineation',
        notes,
        genera: [...currentSelectedGenera]
      };
    }

    function saveDelineationMeta() {
      if (selectedDrawnIndex < 0) return;
      const meta = validateDelineationMeta();
      if (!meta) return;

      const feature = drawnFeatures[selectedDrawnIndex];
      feature.label = meta.name;
      feature.notes = meta.notes;
      feature.genera = meta.genera;
      renderDelineationGenera(meta.genera);
      window.AppActions.notify('Delineation details saved.');
    }

    window.removeCurrentDelineation = async function () {
      if (selectedDrawnIndex < 0) return;

      const feature = drawnFeatures[selectedDrawnIndex];
      const delineationId = feature?.delineation_id;

      // If this feature came from a saved delineation record, deleting it must happen server-side.
      // Otherwise it will reappear on refresh (because it is loaded again from the DB).
      const expertRemoves = expertCanRemoveDelineation(feature);
      if (delineationId && ((feature?.is_own && !feature?.is_approved) || expertRemoves)) {
        const name = feature.label || 'This delineation';
        let title = 'Remove this delineation?';
        let message = `"${name}" is permanently deleted. This cannot be undone.`;
        if (expertRemoves && !feature.is_own) {
          if (feature.is_approved) {
            title = 'Remove this approved delineation?';
            message = `"${name}" is approved. Removing it permanently deletes it from the map, along with its yearly observations and revision history. The owner is notified. This cannot be undone.`;
          } else if (feature.is_rejected) {
            title = 'Remove this rejected delineation?';
            message = `"${name}" is permanently deleted and the resident can no longer revise it. They are notified. This cannot be undone.`;
          } else {
            message = `"${name}" is still pending review. It is permanently deleted and the resident is notified. This cannot be undone.`;
          }
        } else if (feature.is_approved) {
          title = 'Remove this approved delineation?';
          message = `"${name}" is approved. Removing it permanently deletes it from the map, along with its yearly observations and revision history. This cannot be undone.`;
        }
        // Confirmation → Processing → Success or Error (partials.action-feedback).
        const outcome = await window.AppActions.run({
          confirm: { title, message, confirmLabel: 'Remove', tone: 'danger' },
          button: document.getElementById('removeDelineationBtn'),
          busyLabel: 'Removing...',
          task: async () => {
            const baseUrl = expertRemoves ? expertDeleteDelineationBaseUrl : deleteDelineationBaseUrl;
            const response = await fetch(`${baseUrl}/${delineationId}`, {
              method: 'DELETE',
              headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
              },
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
              console.error('Delete delineation failed:', payload);
              throw new Error(payload.message || 'Unable to delete delineation. Please try again.');
            }
            return payload;
          },
        });
        // After "Got it", reload the map data so the record disappears everywhere it is listed, and close its panel.
        if (outcome.status === 'done') {
          await showSuccessModal(outcome.result?.message || 'Delineation deleted.', 'Removed');
          if (!(await refreshMapData({ selectDelineationId: null }))) window.location.reload(); // refresh failed
        }
        return;
      }

      // Unsaved shape (not on the server yet): still ask, then remove it locally.
      const confirmed = await window.AppActions.confirm({
        title: 'Remove this item?',
        message: 'The unsaved shape is removed from the map. You can bring it back with Undo.',
        confirmLabel: 'Remove',
        tone: 'danger',
      });
      if (!confirmed || drawnFeatures[selectedDrawnIndex] !== feature) return;

      // Unsaved / in-memory only: remove locally.
      drawnFeatures.splice(selectedDrawnIndex, 1);
      selectedDrawnIndex = -1;
      currentFeature = null;
      saveDrawingStateToHistory();
      redrawFeatures();
      document.getElementById('delineationInfoCard').style.display = 'none';
      closeRightPanel();
    };

    function saveDrawingStateToHistory() {
      if (isEditingRejectedRevision) return;
      // Save both completed features and current feature being drawn
      const state = {
        drawnFeatures: JSON.parse(JSON.stringify(drawnFeatures)),
        currentFeature: currentFeature ? JSON.parse(JSON.stringify(currentFeature)) : null
      };
      // Clear redo history and add new state
      featureHistory = featureHistory.slice(0, historyIndex + 1);
      featureHistory.push(state);
      historyIndex = featureHistory.length - 1;
      updateHistoryButtons();
    }

    function updateSaveButtonState() {
      const saveBtn = document.getElementById('saveBtn');
      if (!saveBtn) return;
      const hasUnsaved = Array.isArray(drawnFeatures) && drawnFeatures.some(f => !f.delineation_id);
      // Genus Present is required; field observations (notes) are optional.
      const generaSelected = Array.isArray(currentSelectedGenera) && currentSelectedGenera.length > 0;
      if (isSavingDelineation) {
        // While saving: keep it disabled but fully visible with the loading label.
        saveBtn.disabled = true;
        saveBtn.style.opacity = '0.85';
        saveBtn.style.cursor = 'wait';
        saveBtn.classList.remove('disabled');
        saveBtn.title = '';
        return;
      }
      const isDisabled = isGeometryEditLocked() || !hasUnsaved || !generaSelected;
      saveBtn.disabled = isDisabled;
      saveBtn.style.opacity = isDisabled ? '0.4' : '1';
      saveBtn.style.cursor = isDisabled ? 'not-allowed' : 'pointer';
      saveBtn.classList.toggle('disabled', isDisabled);

      const missing = [];
      if (!generaSelected) missing.push('select at least one Mangrove Genus Present');
      saveBtn.title = hasUnsaved && missing.length && !isGeometryEditLocked()
        ? `To save, ${missing.join(' and ')}.`
        : '';
    }

    document.querySelectorAll('[data-notes-prompt]').forEach(button => button.addEventListener('click', () => {
      const notesEl = document.getElementById('delineationNotes');
      if (!notesEl || notesEl.disabled) return;
      const label = `${button.dataset.notesPrompt}: `;
      const text = notesEl.value.replace(/\s+$/, '');
      notesEl.value = text ? `${text}\n${label}` : label;
      notesEl.focus();
      notesEl.setSelectionRange(notesEl.value.length, notesEl.value.length);
      notesEl.scrollTop = notesEl.scrollHeight;
      notesEl.dispatchEvent(new Event('input', { bubbles: true }));
    }));

    document.getElementById('delineationNotes')?.addEventListener('input', function () {
      if (this.value.trim()) this.classList.remove('input-error');
      // Kept on the unsaved shape, so it goes into the draft and comes back with it (delineation draft).
      const selected = drawnFeatures[selectedDrawnIndex];
      if (selected && !selected.delineation_id) selected.notes = this.value;
      updateSaveButtonState();
    });

    function updateHistoryButtons() {
      const undoBtn = document.getElementById('undoBtn');
      const redoBtn = document.getElementById('redoBtn');

      undoBtn.disabled = isEditingRejectedRevision || historyIndex <= 0;
      redoBtn.disabled = isEditingRejectedRevision || historyIndex >= featureHistory.length - 1;

      undoBtn.style.opacity = undoBtn.disabled ? '0.5' : '1';
      redoBtn.style.opacity = redoBtn.disabled ? '0.5' : '1';
      undoBtn.style.cursor = undoBtn.disabled ? 'not-allowed' : 'pointer';
      redoBtn.style.cursor = redoBtn.disabled ? 'not-allowed' : 'pointer';

      updateSaveButtonState();
    }
    //script for delenation
    window.showEditMode = () => {
      const toolbar = document.getElementById('delineationToolbar');
      const drawTypeSelect = document.getElementById('drawTypeSelect');
      const drawModeButtons = document.querySelectorAll('.draw-btn');
      const isOpening = !toolbar.classList.contains('active');

      toolbar.classList.toggle('active');
      updateDelineationRecommendationVisibility();

      if (isOpening) {
        const leftPanel = document.querySelector('.left-panel');
        if (leftPanel) leftPanel.classList.add('hide');
        if (drawTypeSelect) {
          drawTypeSelect.disabled = false;
          drawTypeSelect.value = '';
        }
        drawingMode = null;
        updateDrawingCursor();
        drawModeButtons.forEach(btn => btn.classList.remove('active'));
        // Initialize history with empty state including the current drawing context
        if (featureHistory.length === 0) {
          featureHistory = [{
            drawnFeatures: JSON.parse(JSON.stringify(drawnFeatures)),
            currentFeature: null
          }];
          historyIndex = 0;
        }

        // Ensure satellite layer is active
        if (curBase !== satL) {
          mainMap.removeLayer(curBase);
          curBase = satL;
          mainMap.addLayer(curBase);
          document.querySelectorAll('.layer-btn, .layer-option').forEach(b => b.classList.remove('active'));
        }

        updateHistoryButtons();
        updateSaveButtonState();
        // Hide "Changes over time" while delineating.
        loadAnnualObservationCharts(null);
        setTimeout(() => mainMap.invalidateSize(), 50);
        setTimeout(() => mainMap.invalidateSize(), 250);
      } else {
        // Leaving delineation mode: restore "Changes over time" for the selected area.
        const selectedFeature = selectedDrawnIndex >= 0 ? drawnFeatures[selectedDrawnIndex] : null;
        if (selectedFeature?.delineation_id) {
          loadAnnualObservationCharts(selectedFeature.delineation_id);
        }
        drawingMode = null;
        updateDrawingCursor();
        mainMap.doubleClickZoom.enable();
        const drawTypeSelect = document.getElementById('drawTypeSelect');
        if (drawTypeSelect) drawTypeSelect.disabled = true;
        const leftPanel = document.querySelector('.left-panel');
        if (leftPanel) leftPanel.classList.remove('hide');
        mainMap.dragging.enable();
        setTimeout(() => mainMap.invalidateSize(), 50);
        setTimeout(() => mainMap.invalidateSize(), 250);
      }
    };

    const drawTypeSelect = document.getElementById('drawTypeSelect');
    const drawModeButtons = document.querySelectorAll('.draw-btn');

    drawModeButtons.forEach(btn => {
      btn.addEventListener('click', function () {
        const mode = this.dataset.mode;
        if (!mode) return;
        const isAlreadyActive = this.classList.contains('active');

        if (isAlreadyActive) {
          drawingMode = null;
          updateDrawingCursor();
          mainMap.doubleClickZoom.enable();
          if (drawTypeSelect) drawTypeSelect.value = '';
          drawModeButtons.forEach(b => b.classList.remove('active'));
          return;
        }

        drawingMode = mode;
        updateDrawingCursor();
        if (lineOnlyDelineation || mode === 'area') {
          mainMap.doubleClickZoom.disable();
        } else {
          mainMap.doubleClickZoom.enable();
        }
        if (drawTypeSelect) drawTypeSelect.value = mode;
        drawModeButtons.forEach(b => b.classList.toggle('active', b === this));
      });
    });

    drawTypeSelect?.addEventListener('change', function () {
      drawingMode = this.value;
      updateDrawingCursor();
      if (lineOnlyDelineation || drawingMode === 'area') {
        mainMap.doubleClickZoom.disable();
      } else {
        mainMap.doubleClickZoom.enable();
      }
      drawModeButtons.forEach(btn => btn.classList.toggle('active', btn.dataset.mode === drawingMode));
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && addingAreaToEdit) {
        // Stops drawing the new area (the boundary edit itself stays open).
        event.preventDefault();
        stopBoundaryAreaDrawing();
        return;
      }
      if (event.key !== 'Escape' || !drawingMode || isGeometryEditLocked()) return;
      const tag = (event.target?.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || event.target?.isContentEditable) return;

      event.preventDefault();
      currentFeature = null;
      drawingMode = null;
      updateDrawingCursor();
      mainMap.doubleClickZoom.enable();
      mainMap.dragging.enable();
      snapMarker.setStyle({ opacity: 0, fillOpacity: 0 });
      if (drawTypeSelect) drawTypeSelect.value = '';
      drawModeButtons.forEach(button => button.classList.remove('active'));
      saveDrawingStateToHistory();
      redrawFeatures();
    });

    function restoreHistoryState(index) {
      historyIndex = index;
      const state = featureHistory[historyIndex];
      drawnFeatures = JSON.parse(JSON.stringify(state.drawnFeatures));
      currentFeature = state.currentFeature ? JSON.parse(JSON.stringify(state.currentFeature)) : null;
      redrawFeatures();
      updateHistoryButtons();
      if (selectedDrawnIndex < 0) return;
      if (selectedDrawnIndex < drawnFeatures.length) {
        // Refresh the panel for the same feature without moving the map.
        selectDrawnFeature(selectedDrawnIndex, { fly: false });
      } else {
        // The selected feature was undone away; clear the selection instead of
        // falling back to another (e.g. an approved) delineation.
        selectedDrawnIndex = -1;
        document.getElementById('delineationInfoCard').style.display = 'none';
        closeRightPanel();
      }
    }

    document.getElementById('undoBtn').addEventListener('click', () => {
      if (historyIndex > 0) restoreHistoryState(historyIndex - 1);
    });

    document.getElementById('redoBtn').addEventListener('click', () => {
      if (historyIndex < featureHistory.length - 1) restoreHistoryState(historyIndex + 1);
    });

    const saveBtnIdleHtml = '<i class="bi bi-save"></i> Save delineation';
    const saveBtnSavingHtml = '<span class="save-btn-spinner" aria-hidden="true"></span> Saving delineation...';

    function setSaveButtonSaving(isSaving) {
      isSavingDelineation = isSaving;
      const saveBtn = document.getElementById('saveBtn');
      if (saveBtn) {
        saveBtn.innerHTML = isSaving ? saveBtnSavingHtml : saveBtnIdleHtml;
        saveBtn.classList.toggle('is-saving', isSaving);
        saveBtn.setAttribute('aria-busy', isSaving ? 'true' : 'false');
      }
      updateSaveButtonState();
    }

    async function persistDelineation() {
      const hasUnsaved = Array.isArray(drawnFeatures) && drawnFeatures.some(f => !f.delineation_id);
      if (!drawnFeatures.length || !hasUnsaved) {
        alert('No new delineation made to save. Please draw a feature on the map first.');
        return;
      }

      const meta = validateDelineationMeta();
      if (!meta) return;

      const saveBtn = document.getElementById('saveBtn');
      if (saveBtn?.disabled || isSavingDelineation) return;

      const newFeatures = drawnFeatures.filter(f => !f.delineation_id && isValidMapFeature(f));
      if (!newFeatures.length) {
        alert('No new delineation made to save. Please draw a feature on the map first.');
        return;
      }

      // Confirmation → Processing → Success or Error (partials.action-feedback).
      const confirmed = await window.AppActions.confirm({
        title: 'Save delineation?',
        message: `"${meta.name}" (${newFeatures.length} ${newFeatures.length === 1 ? 'shape' : 'shapes'}) is saved with the genera and notes you entered.`,
        confirmLabel: 'Save',
      });
      if (!confirmed || isSavingDelineation) return;

      // Loading state on the button itself (no saving modal).
      setSaveButtonSaving(true);

      try {
        const response = await fetch(saveDelineationUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
          },
          body: JSON.stringify({
            features: newFeatures.map(featureForPersistence),
            name: meta.name,
            notes: meta.notes,
            genera: meta.genera,
          })
        });

        const payload = await response.json();
        if (!response.ok) {
          throw new Error(payload.message || 'Unable to save delineation.');
        }

        if (payload.delineation) {
          newFeatures.forEach((feature, index) => {
            const savedFeature = payload.delineation.features?.[index] || {};
            feature.delineation_id = payload.delineation.id;
            feature.is_approved = !!payload.delineation.is_approved;
            feature.is_rejected = !!payload.delineation.is_rejected;
            feature.label = payload.delineation.name;
            feature.notes = payload.delineation.notes;
            feature.genera = meta.genera;
            feature.location = savedFeature.location || null;
            feature.location_status = savedFeature.location_status || 'pending';
            feature.location_details = savedFeature.location_details || null;
          });
          const generaRow = document.querySelector('.d-row-genera');
          if (generaRow && drawnFeatures[selectedDrawnIndex]?.delineation_id) {
            generaRow.style.display = '';
          }
          redrawFeatures();
          if (selectedDrawnIndex >= 0 && drawnFeatures[selectedDrawnIndex]) {
            updateFeatureLocationDisplay(drawnFeatures[selectedDrawnIndex]);
          }
        }

        setSaveButtonSaving(false);
        // After "Got it", reload from the server so the new delineation shows with its saved status, location and genus.
        window.syncDelineationDraft?.(); // the saved shapes leave the draft
        // Photos taken while walking these areas (boundary-walk-scripts) go up while the success message shows.
        const walkPhotoUploads = payload.delineation?.id ? uploadWalkPhotos(newFeatures, payload.delineation.id) : null;
        await showSuccessModal(payload.message || 'Delineation saved and submitted for expert review.');
        await walkPhotoUploads;
        if (payload.delineation?.id) await refreshMapData({ selectDelineationId: payload.delineation.id });
      } catch (error) {
        setSaveButtonSaving(false);
        console.error('Delineation save failed:', error);
        window.AppActions.notify(error.message || 'Unable to save delineation. Please try again.', 'error');
      } finally {
        setSaveButtonSaving(false);
      }
    }

    document.getElementById('saveBtn')?.addEventListener('click', () => {
      persistDelineation();
    });

    // Drawing tools only exist on the Delineate page; elsewhere "Use as delineation" opens it
    // with ?ai_layer=<id> and the draft is loaded there (see the APP_PAGE === 'delineate' block).
    window.aiExtentDelineateUrl = function (layerId) {
      if (APP_PAGE === 'delineate') return null;
      return `${delineatePageUrl}?ai_layer=${encodeURIComponent(layerId)}`;
    };

    // Called from the drone imagery panel (map-base-scripts): loads AI-detected mangrove
    // polygons as unsaved areas so the user can patch them, pick genera and submit as usual.
    window.useAiExtentAsDelineation = function (segmentation, layer) {
      if (isGeometryEditLocked()) {
        alert('Finish or cancel the current boundary edit before loading the AI extent.');
        return 0;
      }

      const unsavedCount = drawnFeatures.filter(f => !f.delineation_id).length;
      const room = MAX_FEATURES_PER_DELINEATION - unsavedCount;
      if (room <= 0) {
        alert(`A delineation can hold up to ${MAX_FEATURES_PER_DELINEATION} areas. Save or remove your unsaved shapes first.`);
        return 0;
      }

      const notes = `AI-detected mangrove extent from drone survey "${layer.name}".`;
      const features = (segmentation.features || [])
        .filter(isValidMapFeature)
        .slice(0, room)
        .map(f => ({ type: 'area', coords: f.coords, label: `${layer.name} (AI extent)`, notes, source: 'ai' }));
      if (!features.length) return 0;

      if (!document.getElementById('delineationToolbar')?.classList.contains('active')) {
        window.showEditMode();
      }

      const firstIndex = drawnFeatures.length;
      drawnFeatures.push(...features);
      saveDrawingStateToHistory();
      // Select before redrawing so the selected area renders with draggable vertex handles.
      selectDrawnFeature(firstIndex, { fly: false });
      redrawFeatures();
      mainMap.flyToBounds(L.latLngBounds(features.flatMap(f => f.coords)), { padding: [50, 50], maxZoom: 19, duration: 0.8 });

      return features.length;
    };

    // ---- Shapefile import (Delineate page) ----
    // Read in the browser with shpjs (loaded on first use): a .zip, or the .shp with its .dbf/.shx/.prj picked
    // together. The .prj reprojects to WGS 84. Each polygon (each part of a multipolygon) becomes one unsaved
    // area, like a hand-drawn one, so the usual genus/details/save and expert review follow.
    const SHAPEFILE_LIB_URL = 'https://unpkg.com/shpjs@6.2.0/dist/shp.js';
    const SHAPEFILE_MAX_POINTS = 5000; // per area; the server accepts up to 10,000
    let shapefileLibPromise = null;

    function loadShapefileLib() {
      if (window.shp) return Promise.resolve(window.shp);
      shapefileLibPromise ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SHAPEFILE_LIB_URL;
        script.onload = () => window.shp ? resolve(window.shp) : reject(new Error('The shapefile reader did not load.'));
        script.onerror = () => {
          shapefileLibPromise = null;
          reject(new Error('Could not load the shapefile reader. Check your connection and try again.'));
        };
        document.head.appendChild(script);
      });
      return shapefileLibPromise;
    }

    async function readShapefileFiles(files) {
      const lib = await loadShapefileLib();
      const zip = files.find(file => /\.zip$/i.test(file.name));
      if (zip) return { geojson: await lib(await zip.arrayBuffer()), name: zip.name.replace(/\.zip$/i, ''), hasPrj: null };

      const byExt = ext => files.find(file => file.name.toLowerCase().endsWith(`.${ext}`));
      const shpFile = byExt('shp');
      if (!shpFile) throw new Error('Pick the .shp file (with its .dbf, .shx and .prj), or a .zip of them.');
      const prjFile = byExt('prj');
      const dbfFile = byExt('dbf');
      const cpgFile = byExt('cpg');
      const geojson = await lib({
        shp: await shpFile.arrayBuffer(),
        dbf: dbfFile ? await dbfFile.arrayBuffer() : undefined,
        prj: prjFile ? await prjFile.text() : undefined,
        cpg: cpgFile ? await cpgFile.text() : undefined,
      });
      return { geojson, name: shpFile.name.replace(/\.shp$/i, ''), hasPrj: Boolean(prjFile) };
    }

    // A feature's name from its attributes, else the file name.
    function shapefileFeatureLabel(properties, fallback) {
      const key = Object.keys(properties || {}).find(k => /^(name|nombre|label|title|brgy|barangay|site)$/i.test(k));
      const value = key ? String(properties[key] ?? '').trim() : '';
      return value || fallback;
    }

    // Outer ring of every polygon as a closed [lat, lng] ring. Holes are left out (areas have none).
    function shapefileAreas(geojson, fallbackName) {
      const collections = Array.isArray(geojson) ? geojson : [geojson];
      const areas = [];
      let holes = 0;
      let skipped = 0;
      collections.forEach(collection => {
        (collection?.features || []).forEach(feature => {
          const geometry = feature?.geometry;
          const polygons = geometry?.type === 'Polygon' ? [geometry.coordinates]
            : geometry?.type === 'MultiPolygon' ? geometry.coordinates : null;
          if (!polygons) { skipped++; return; }
          const label = shapefileFeatureLabel(feature.properties, collection.fileName || fallbackName);
          polygons.forEach(rings => {
            if (!Array.isArray(rings?.[0])) return;
            holes += Math.max(0, rings.length - 1);
            let ring = rings[0]
              .filter(point => Array.isArray(point) && Number.isFinite(point[0]) && Number.isFinite(point[1]))
              .map(([lng, lat]) => [lat, lng]);
            if (ring.length > SHAPEFILE_MAX_POINTS) {
              const step = ring.length / SHAPEFILE_MAX_POINTS;
              ring = Array.from({ length: SHAPEFILE_MAX_POINTS }, (_, i) => ring[Math.floor(i * step)]);
            }
            const [first, last] = [ring[0], ring[ring.length - 1]];
            if (first && (first[0] !== last[0] || first[1] !== last[1])) ring.push([...first]);
            if (ring.length >= 4) areas.push({ coords: ring, label });
          });
        });
      });
      return { areas, holes, skipped };
    }

    async function importShapefileFiles(files) {
      if (!files.length) return;
      if (isGeometryEditLocked() || currentFeature) {
        AppActions.notify('Finish or cancel what you are drawing or editing before importing a shapefile.', 'error');
        return;
      }
      const room = MAX_FEATURES_PER_DELINEATION - drawnFeatures.filter(f => !f.delineation_id).length;
      if (room <= 0) {
        AppActions.notify(`A delineation can hold up to ${MAX_FEATURES_PER_DELINEATION} areas. Save or remove your unsaved shapes first.`, 'error');
        return;
      }

      const button = document.getElementById('importShapefileBtn');
      AppActions.setBusy(button, 'Reading…');
      try {
        const { geojson, name, hasPrj } = await readShapefileFiles(files);
        const { areas, holes, skipped } = shapefileAreas(geojson, name);
        if (!areas.length) {
          throw new Error(skipped ? 'The shapefile has no polygons (only points or lines). Import a polygon shapefile.' : 'No areas found in the shapefile.');
        }
        // Coordinates outside latitude/longitude mean the shapefile is in another projection without its .prj.
        const outOfRange = areas.some(area => area.coords.some(([lat, lng]) => Math.abs(lat) > 90 || Math.abs(lng) > 180));
        if (outOfRange) {
          throw new Error(hasPrj === false
            ? 'Add the shapefile\'s .prj file too: its coordinates are not in latitude/longitude.'
            : 'The shapefile\'s coordinates could not be converted to latitude/longitude. Check its .prj file.');
        }

        // The largest areas first when the file has more than a delineation holds.
        const size = coords => { const b = L.latLngBounds(coords); return (b.getNorth() - b.getSouth()) * (b.getEast() - b.getWest()); };
        const kept = areas.length > room ? [...areas].sort((a, b) => size(b.coords) - size(a.coords)).slice(0, room) : areas;
        const notes = `Imported from shapefile "${name}".`;
        const features = kept.map(area => ({ type: 'area', coords: area.coords, label: area.label, notes, source: 'shapefile' }))
          .filter(isValidMapFeature);

        if (!document.getElementById('delineationToolbar')?.classList.contains('active')) window.showEditMode();
        drawingMode = null;
        updateDrawingCursor();
        document.querySelectorAll('.draw-btn').forEach(btn => btn.classList.remove('active'));

        const firstIndex = drawnFeatures.length;
        drawnFeatures.push(...features);
        saveDrawingStateToHistory();
        selectDrawnFeature(firstIndex, { fly: false });
        redrawFeatures();
        mainMap.flyToBounds(L.latLngBounds(features.flatMap(f => f.coords)), { padding: [50, 50], maxZoom: 19, duration: 0.8 });

        const extras = [
          areas.length > kept.length && `${areas.length - kept.length} smaller area(s) left out (up to ${MAX_FEATURES_PER_DELINEATION} per delineation)`,
          holes > 0 && `${holes} hole(s) inside areas ignored`,
          skipped > 0 && `${skipped} point/line feature(s) skipped`,
        ].filter(Boolean);
        AppActions.notify(`Imported ${features.length} area${features.length === 1 ? '' : 's'}. Check them, pick the genus, then save.`
          + (extras.length ? ` (${extras.join('; ')}.)` : ''), 'success');
      } catch (error) {
        console.error('Shapefile import failed', error);
        AppActions.notify(error?.message && !/^(no layers|invalid|forgot)/i.test(error.message)
          ? error.message : 'Could not read that shapefile. Use a .zip of the shapefile, or pick its .shp, .dbf, .shx and .prj together.', 'error');
      } finally {
        AppActions.clearBusy(button);
      }
    }

    const importShapefileBtn = document.getElementById('importShapefileBtn');
    const importShapefileInput = document.getElementById('importShapefileInput');
    if (importShapefileBtn && importShapefileInput) {
      importShapefileBtn.addEventListener('click', () => importShapefileInput.click());
      importShapefileInput.addEventListener('change', () => {
        const files = [...importShapefileInput.files];
        importShapefileInput.value = ''; // the same file can be picked again
        importShapefileFiles(files);
      });
    }

    @include('users.partials.boundary-walk-scripts')

    const saveDelineationMetaBtn = document.getElementById('saveDelineationMetaBtn');
    if (saveDelineationMetaBtn) {
      saveDelineationMetaBtn.addEventListener('click', () => {
        saveDelineationMeta();
      });
    }

    function applyReviewToDelineationFeatures(delineationId, patch) {
      drawnFeatures.forEach(f => {
        if (f.delineation_id === delineationId) {
          Object.assign(f, patch);
        }
      });
      redrawFeatures();
    }

    function resetExpertRejectionPrompt() {
      const section = document.getElementById('expertRejectionNotesSection');
      const notes = document.getElementById('expertRejectionNotes');
      const rejectButton = document.getElementById('expertRejectBtn');
      if (section) section.style.display = 'none';
      if (notes) notes.value = '';
      if (rejectButton) rejectButton.innerHTML = '<i class="bi bi-x-circle"></i> Reject';
      setApproveButtonAsCancel(false);
    }

    // Rejecting is two steps: Reject opens the notes box, then "Confirm reject" sends it. During that step
    // the Approve button becomes Cancel, which closes the notes box again.
    function isWritingRejection() {
      return document.getElementById('expertRejectionNotesSection')?.style.display === 'block';
    }

    function setApproveButtonAsCancel(asCancel) {
      const approveButton = document.getElementById('expertApproveBtn');
      if (!approveButton) return;
      approveButton.classList.toggle('is-cancel', asCancel);
      approveButton.classList.toggle('btn-g', !asCancel);
      approveButton.innerHTML = asCancel
        ? '<i class="bi bi-x-lg"></i> Cancel'
        : '<i class="bi bi-check-circle"></i> Approve';
    }

    async function submitExpertReview(action) {
      const expertReview = document.getElementById('expertReviewActions');
      const delineationId = Number(expertReview?.dataset.delineationId);
      if (!delineationId) return;

      let rejectionNotes = '';
      if (action === 'reject') {
        rejectionNotes = document.getElementById('expertRejectionNotes')?.value.trim() || '';
        if (rejectionNotes.length < 10) {
          window.AppActions.notify('Please enter at least 10 characters for rejection notes.', 'error');
          document.getElementById('expertRejectionNotes')?.focus();
          return;
        }
      }

      const url = `${expertDelineationReviewBaseUrl}/${delineationId}/${action}`;
      const approveBtn = document.getElementById('expertApproveBtn');
      const rejectBtn = document.getElementById('expertRejectBtn');
      if (approveBtn?.dataset.loading === 'true' || rejectBtn?.dataset.loading === 'true') return;
      const activeBtn = action === 'approve' ? approveBtn : rejectBtn;
      const otherBtn = action === 'approve' ? rejectBtn : approveBtn;
      const confirmed = await window.AppActions.confirm(action === 'approve'
        ? { title: 'Approve this delineation?', message: 'It is published on the map and the resident is notified.', confirmLabel: 'Approve' }
        : { title: 'Reject this delineation?', message: 'The resident is notified with your notes and can revise it.', confirmLabel: 'Reject', tone: 'danger' });
      if (!confirmed || approveBtn?.dataset.loading === 'true' || rejectBtn?.dataset.loading === 'true') return;
      setButtonLoading(activeBtn, true, action === 'approve' ? 'Approving...' : 'Rejecting...');
      if (otherBtn) otherBtn.disabled = true;
      const rejectionNotesEl = document.getElementById('expertRejectionNotes');
      if (rejectionNotesEl) rejectionNotesEl.disabled = true;
      const restoreReviewButtons = () => {
        setButtonLoading(activeBtn, false);
        if (otherBtn) otherBtn.disabled = false;
        if (rejectionNotesEl) rejectionNotesEl.disabled = false;
      };

      try {
        const response = await fetch(url, {
          method: 'POST',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify(action === 'reject'
            ? { rejection_notes: rejectionNotes }
            : {}),
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
          throw new Error(payload.message || 'Unable to complete review.');
        }

        if (action === 'approve') {
          applyReviewToDelineationFeatures(delineationId, {
            is_approved: true,
            is_rejected: false,
            rejection_notes: null,
          });
        } else {
          applyReviewToDelineationFeatures(delineationId, {
            is_approved: false,
            is_rejected: true,
            rejection_notes: rejectionNotes,
            removable_after: payload.removable_after || null,
          });
        }

        // Restore first so re-selecting the feature can reset the review controls.
        restoreReviewButtons();
        const reviewModalClosed = showSuccessModal(payload.message || 'Review saved.');
        if (selectedDrawnIndex >= 0) {
          selectDrawnFeature(selectedDrawnIndex);
        }
        // After "Got it", reload the map data so the reviewed delineation shows everywhere with its new status
        // (approved ones join the community layers and zone list), reopened on the same delineation.
        if (approveBtn) approveBtn.disabled = true;
        if (rejectBtn) rejectBtn.disabled = true;
        await reviewModalClosed;
        // An approved re-survey is no longer drawn on its own: open the area it updated instead.
        if (await refreshMapData({ selectDelineationId: payload.reassessed_delineation_id || delineationId })) {
          if (approveBtn) approveBtn.disabled = false;
          if (rejectBtn) rejectBtn.disabled = false;
        } else {
          if (approveBtn) approveBtn.disabled = true;
          if (rejectBtn) rejectBtn.disabled = true;
          setTimeout(() => { // the refresh failed: fall back to a page reload
            const reloadUrl = new URL(window.location.href);
            reloadUrl.searchParams.set('delineation', String(delineationId));
            reloadUrl.searchParams.delete('ai_layer');
            window.location.replace(reloadUrl.toString());
          }, 1200);
        }
      } catch (error) {
        restoreReviewButtons();
        window.AppActions.notify(error.message || 'Unable to complete review.', 'error');
      }
    }

    document.getElementById('expertApproveBtn')?.addEventListener('click', () => {
      if (isWritingRejection()) {
        resetExpertRejectionPrompt(); // the button is "Cancel" right now
        return;
      }
      submitExpertReview('approve');
    });
    document.getElementById('expertRejectBtn')?.addEventListener('click', () => {
      const section = document.getElementById('expertRejectionNotesSection');
      if (section && !isWritingRejection()) {
        section.style.display = 'block';
        document.getElementById('expertRejectBtn').innerHTML = '<i class="bi bi-x-circle"></i> Confirm reject';
        setApproveButtonAsCancel(true);
        document.getElementById('expertRejectionNotes')?.focus();
        return;
      }
      submitExpertReview('reject');
    });

    // ---- Refreshing the map without reloading the page ----------------------------------------------------
    // The refresh button in the map controls, and live updates: when a new delineation notification arrives
    // (submitted, approved, rejected, removed...), the delineations are downloaded again. Never while the user
    // is in the middle of something a refresh would disturb: then the update waits (a chip says so) and runs
    // as soon as they finish. The view, the selected delineation and the open panel are kept.
    let mapUpdatePending = false;
    let mapRefreshInFlight = false;
    let mapUpdateWaitTimer = null;

    function mapIsBusy() {
      return drawingMode !== null
        || isGeometryEditLocked()
        || isSavingDelineation
        || (Array.isArray(drawnFeatures) && drawnFeatures.some(feature => !feature.delineation_id))
        || (typeof isWritingRejection === 'function' && isWritingRejection());
    }

    function selectedDelineationIdForRefresh() {
      const panel = document.getElementById('mapRightPanel');
      if (!panel?.classList.contains('open')) return null;
      const feature = selectedDrawnIndex >= 0 ? drawnFeatures[selectedDrawnIndex] : null;
      return feature?.delineation_id ?? null;
    }

    function setMapUpdateChip(visible) {
      const chip = document.getElementById('mapUpdateChip');
      if (chip) chip.hidden = !visible;
    }

    function waitForIdleThenRefresh() {
      setMapUpdateChip(true);
      if (mapUpdateWaitTimer) return;
      mapUpdateWaitTimer = setInterval(() => {
        if (!mapUpdatePending) {
          clearInterval(mapUpdateWaitTimer);
          mapUpdateWaitTimer = null;
          return;
        }
        if (!mapIsBusy() && !mapRefreshInFlight) refreshMapKeepingView();
      }, 2000);
    }

    async function refreshMapKeepingView({ manual = false } = {}) {
      if (mapRefreshInFlight) return false;
      if (mapIsBusy()) {
        mapUpdatePending = true;
        if (manual) {
          window.AppActions?.notify('Finish or cancel what you are drawing or editing first. The map refreshes right after.', 'error');
        }
        waitForIdleThenRefresh();
        return false;
      }

      const panel = document.getElementById('mapRightPanel');
      const wasExpanded = panel?.classList.contains('expanded');
      const button = document.getElementById('mapRefreshBtn');
      mapRefreshInFlight = true;
      button?.classList.add('is-refreshing');
      if (button) button.disabled = true;
      try {
        const ok = await refreshMapData({ selectDelineationId: selectedDelineationIdForRefresh(), fly: false, keepPanel: true });
        if (ok) {
          mapUpdatePending = false;
          setMapUpdateChip(false);
          if (wasExpanded && panel?.classList.contains('open') && typeof expandRightPanel === 'function') expandRightPanel();
          if (manual) window.AppActions?.notify('Map is up to date.', 'success', { timeout: 2500 });
        } else if (manual) {
          window.AppActions?.notify('Could not refresh the map. Check your connection and try again.', 'error');
        }
        return ok;
      } finally {
        mapRefreshInFlight = false;
        button?.classList.remove('is-refreshing');
        if (button) button.disabled = false;
      }
    }

    window.refreshMapFromButton = () => refreshMapKeepingView({ manual: true });

    document.addEventListener('live-notifications', event => {
      const fresh = event.detail?.fresh || [];
      if (fresh.some(item => String(item.type || '').startsWith('delineation_'))) {
        refreshMapKeepingView();
      }
    });

    // Clicking a shape changes which one is highlighted and (for unsaved shapes while delineating)
    // which one gets draggable vertex handles, so redraw when the selection actually moves.
    function selectDrawnFeatureAndRefresh(i) {
      const previousIndex = selectedDrawnIndex;
      selectDrawnFeature(i);
      if (selectedDrawnIndex !== previousIndex) redrawFeatures();
    }

    // Re-render vertex handles for the visible part of a large editable shape after pan/zoom.
    mainMap.on('moveend', () => {
      if (editHandlesFollowViewport) redrawFeatures();
    });

    function redrawFeatures() {
      // Clear only our overlay layers; keep the base tiles + controls intact.
      delineationLayer.clearLayers();
      vertexLayer.clearLayers();
      editVertexHandles = [];
      editHandlesFollowViewport = false;

      function getFeatureColor(f) {
        if (f.is_rejected) return '#d04030';
        if (f.is_approved) return '#1e9e62';
        if (!f.is_approved && !f.is_rejected) return '#c07818';
        return '#4ecdc4';
      }

      // Draw completed features
      drawnFeatures.forEach((f, i) => {
        // Taken out during a boundary edit ("Remove selected area"): hidden until Save drops it or Cancel restores it.
        if (f.removed_in_boundary_edit) return;
        const isSelected = i === selectedDrawnIndex;
        // Added after the year chosen on the slider: not on the map yet (the open one stays, with its panel).
        if (!isSelected && mapTimelineHides(f.created_year ?? null)) return;
        const color = isSelected ? '#1a73e8' : getFeatureColor(f);
        const isSelectedEditable = (isEditingRejectedRevision && f.is_editing_revision)
          || (boundaryEdit !== null && f.is_editing_boundary)
          || (isSelected && !f.delineation_id && document.getElementById('delineationToolbar')?.classList.contains('active'));

        if (f.type === 'point') {
          const marker = L.circleMarker(f.coords, {
            radius: 7,
            color,
            fillColor: color,
            fillOpacity: 0.85,
          }).addTo(delineationLayer);
          marker.on('click', (e) => {
            if (drawingMode && !lineOnlyDelineation) return;
            if (isPlacingFieldPhoto()) return; // the map click places the photo
            if (e && e.originalEvent) L.DomEvent.stopPropagation(e);
            selectDrawnFeature(i);
          });
          if (isSelectedEditable) {
            const handle = L.marker(f.coords, {
              draggable: true,
              icon: L.divIcon({
                className: 'delineation-vertex-handle',
                html: '<div style="width:14px;height:14px;background:#1a73e8;border:2px solid #ffffff;border-radius:50%;box-shadow:0 1px 4px rgba(0,0,0,0.4);cursor:grab;"></div>',
                iconSize: [14, 14],
                iconAnchor: [7, 7]
              })
            }).addTo(vertexLayer);
            handle.on('drag', (e) => {
              f.coords = [e.latlng.lat, e.latlng.lng];
              marker.setLatLng(f.coords);
            });
            handle.on('dragend', () => {
              delete f.location;
              delete f.location_status;
              delete f.location_details;
              saveDrawingStateToHistory();
              redrawFeatures();
              updateFeatureLocationDisplay(f, i);
            });
          }
        } else if (f.type === 'line') {
          const line = L.polyline(f.coords, {
            color,
            weight: isSelected ? 4 : 3,
          }).addTo(delineationLayer);
          line.on('click', (e) => {
            if (drawingMode && (!lineOnlyDelineation || addingAreaToEdit)) return;
            if (isPlacingFieldPhoto()) return; // the map click places the photo
            if (e && e.originalEvent) L.DomEvent.stopPropagation(e);
            selectDrawnFeatureAndRefresh(i);
          });
          if (isSelectedEditable) {
            renderEditableVertices(f, i, line);
          } else if (f.coords.length <= MAX_PASSIVE_VERTEX_DOTS && document.getElementById('delineationToolbar')?.classList.contains('active')) {
            f.coords.forEach(coord => L.circleMarker(coord, {
              radius: 3,
              color,
              weight: 1,
              fillColor: color,
              fillOpacity: 0.9,
              interactive: false,
            }).addTo(vertexLayer));
          }
        } else if (f.type === 'area') {
          const polygon = L.polygon(f.coords, {
            color,
            fillColor: color,
            fillOpacity: isSelected ? 0.55 : 0.45,
            weight: isSelected ? 3 : 2,
          }).addTo(delineationLayer);
          polygon.on('click', (e) => {
            // While drawing a new area into an edited delineation, a click inside a shape adds a point.
            if (drawingMode && (!lineOnlyDelineation || addingAreaToEdit)) return;
            if (isPlacingFieldPhoto()) return; // the map click places the photo
            if (e && e.originalEvent) L.DomEvent.stopPropagation(e);
            selectDrawnFeatureAndRefresh(i);
          });
          if (isSelectedEditable) {
            renderEditableVertices(f, i, polygon);
          } else if (f.coords.length <= MAX_PASSIVE_VERTEX_DOTS && document.getElementById('delineationToolbar')?.classList.contains('active')) {
            f.coords.forEach(coord => L.circleMarker(coord, {
              radius: 3,
              color,
              weight: 1,
              fillColor: color,
              fillOpacity: 0.9,
              interactive: false,
            }).addTo(vertexLayer));
          }
        }
      });

      // Draw current feature being drawn
      if (currentFeature) {
        if (currentFeature.type === 'point') {
          L.circleMarker(currentFeature.coords, {
            radius: 7,
            color: '#ff6b6b',
            fillColor: '#ff6b6b',
            fillOpacity: 0.6,
            interactive: false,
          }).addTo(delineationLayer);
        } else if (currentFeature.type === 'line') {
          L.polyline(currentFeature.coords, {
            color: '#4ecdc4',
            opacity: 0.8,
            interactive: false,
          }).addTo(delineationLayer);
          currentFeature.coords.forEach((coord, index) => L.circleMarker(coord, {
            radius: index === 0 ? 6 : 3,
            color: '#4ecdc4',
            weight: 1,
            fillColor: index === 0 ? '#ffffff' : '#4ecdc4',
            fillOpacity: 0.9,
            interactive: false,
          }).addTo(vertexLayer));
        } else if (currentFeature.type === 'area') {
          if (currentFeature.coords.length >= 3) {
            L.polygon(currentFeature.coords, {
              color: '#4ecdc4',
              fillOpacity: 0.3
            }).addTo(delineationLayer);
          } else {
            L.polyline(currentFeature.coords, {
              color: '#4ecdc4',
              opacity: 0.7
            }).addTo(delineationLayer);
          }
          currentFeature.coords.forEach(coord => L.circleMarker(coord, {
            radius: 3,
            color: '#4ecdc4',
            weight: 1,
            fillColor: '#4ecdc4',
            fillOpacity: 0.9,
            interactive: false,
          }).addTo(vertexLayer));
        }
      }

      updateSaveButtonState();
    }

    function finishAreaDrawing() {
      if (!currentFeature || !['line', 'area'].includes(currentFeature.type)) return false;
      const coordinates = currentFeature.coords;
      const distinctCoordinates = coordinates.filter((coord, index) =>
        index === 0 || Number(coord[0]) !== Number(coordinates[index - 1][0]) || Number(coord[1]) !== Number(coordinates[index - 1][1]));
      if (distinctCoordinates.length > 1) {
        const [firstLat, firstLng] = distinctCoordinates[0];
        const [lastLat, lastLng] = distinctCoordinates[distinctCoordinates.length - 1];
        const firstPoint = mainMap.latLngToContainerPoint(L.latLng(firstLat, firstLng));
        const lastPoint = mainMap.latLngToContainerPoint(L.latLng(lastLat, lastLng));
        if (firstPoint.distanceTo(lastPoint) < 3) distinctCoordinates.pop();
      }
      if (distinctCoordinates.length < 3) return false;

      const [firstLat, firstLng] = distinctCoordinates[0];
      distinctCoordinates.push([firstLat, firstLng]);
      currentFeature.coords = distinctCoordinates;
      currentFeature.type = 'area';
      drawnFeatures.push(currentFeature);
      currentFeature = null;
      saveDrawingStateToHistory();
      drawingMode = null;
      updateDrawingCursor();
      finishBoundaryAreaIfAdding();
      mainMap.doubleClickZoom.enable();
      mainMap.dragging.enable();
      snapMarker.setStyle({ opacity: 0, fillOpacity: 0 });
      document.querySelectorAll('.draw-btn').forEach(button => button.classList.remove('active'));
      const drawTypeSelect = document.getElementById('drawTypeSelect');
      if (drawTypeSelect) drawTypeSelect.value = '';
      redrawFeatures();
      selectDrawnFeature(drawnFeatures.length - 1);
      redrawFeatures();
      return true;
    }

    mainMap.on('click', (e) => {
      if (!drawingMode || isDrawingLocked()) return;
      const snappedLatLng = getSnappedLatLng(e.latlng) || e.latlng;
      if (currentFeature && ['line', 'area'].includes(drawingMode)) {
        const last = currentFeature.coords[currentFeature.coords.length - 1];
        if (last && mainMap.latLngToContainerPoint(L.latLng(last[0], last[1]))
          .distanceTo(mainMap.latLngToContainerPoint(snappedLatLng)) < 3) {
          return;
        }
      }
      if (!currentFeature) {
        currentFeature = addingAreaToEdit
          ? newBoundaryEditArea()
          : {
            type: drawingMode,
            coords: []
          };
      }
      if (drawingMode === 'point') {
        currentFeature.coords = [snappedLatLng.lat, snappedLatLng.lng];
        drawnFeatures.push(currentFeature);
        currentFeature = null;
        saveDrawingStateToHistory();
        redrawFeatures();
        selectDrawnFeature(drawnFeatures.length - 1);
      } else if (drawingMode === 'line') {
        currentFeature.coords.push([snappedLatLng.lat, snappedLatLng.lng]);
        // Save state after each point added
        saveDrawingStateToHistory();

        // Clicking the first point completes the area.
        if (currentFeature.coords.length > 2) {
          const first = currentFeature.coords[0];
          const firstPixel = mainMap.latLngToContainerPoint(L.latLng(first[0], first[1]));
          const currentPixel = mainMap.latLngToContainerPoint(snappedLatLng);
          const pixelDist = firstPixel.distanceTo(currentPixel);

          if (pixelDist < snapPixelThreshold * 2) {
            finishAreaDrawing();
            return;
          }
        }
      } else if (drawingMode === 'area') {
        currentFeature.coords.push([snappedLatLng.lat, snappedLatLng.lng]);
        // Save state after each point added
        saveDrawingStateToHistory();

        // Check if close to first point to close early
        if (currentFeature.coords.length > 2) {
          let first = currentFeature.coords[0];
          const firstPixel = mainMap.latLngToContainerPoint(L.latLng(first[0], first[1]));
          const currentPixel = mainMap.latLngToContainerPoint(snappedLatLng);
          const pixelDist = firstPixel.distanceTo(currentPixel);

          if (pixelDist < snapPixelThreshold * 2) {
            currentFeature.coords[currentFeature.coords.length - 1] = [first[0], first[1]];
            drawnFeatures.push(currentFeature);
            currentFeature = null;
            saveDrawingStateToHistory();
            drawingMode = null;
            updateDrawingCursor();
            mainMap.doubleClickZoom.enable();
            mainMap.dragging.enable();
            document.querySelectorAll('.draw-btn').forEach(b => b.classList.remove('active'));
            finishBoundaryAreaIfAdding();
            redrawFeatures();
            selectDrawnFeature(drawnFeatures.length - 1);
            return;
          }
        }
      }
      redrawFeatures();
    });

    mainMap.on('dblclick', () => {
      if ((lineOnlyDelineation || drawingMode === 'area' || addingAreaToEdit) && drawingMode && !isDrawingLocked()) {
        finishAreaDrawing();
      }
    });

    // Throttle snapping updates to one per animation frame (mousemove can fire *a lot*).
    let snapRaf = 0;
    let lastMouseLatLng = null;
    mainMap.on('mousemove', (e) => {
      if (!drawingMode) return;
      lastMouseLatLng = e.latlng;
      if (snapRaf) return;
      snapRaf = requestAnimationFrame(() => {
        snapRaf = 0;
        if (!drawingMode || !lastMouseLatLng) return;
        const snapped = getSnappedLatLng(lastMouseLatLng);
        if (isDrawingLocked()) {
          hideCursorVertex();
        } else {
          showCursorVertex(snapped || lastMouseLatLng);
        }
        if (snapped) {
          snapMarker.setLatLng(snapped);
          snapMarker.setStyle({
            opacity: 1,
            fillOpacity: 0.35,
          });
        } else {
          snapMarker.setStyle({
            opacity: 0,
            fillOpacity: 0,
          });
        }
      });
    });

    mainMap.on('mouseout', hideCursorVertex);

    window.show = (id, btn) => {
      document.querySelectorAll('.h-tab').forEach(b => b.classList.remove('active'));
      if (btn && btn.classList) btn.classList.add('active');
      document.querySelectorAll('.view').forEach(v => v.classList.remove('on'));
      document.getElementById('v-' + id).classList.add('on');
      const navDropdown = document.getElementById('navDropdown');
      if (navDropdown) navDropdown.value = id;
      // Keep the URL in sync with the active tab
      const url = new URL(window.location.href);
      url.searchParams.set('tab', id);
      history.replaceState(null, '', url.toString());
      setTimeout(() => {
        if (id === 'map') mainMap.invalidateSize();
        if (id === 'planting') {
          ensurePlantMap().invalidateSize();
        }
      }, 150);
    };

    window.showFromDropdown = (select) => {
      const id = select.value;
      document.querySelectorAll('.view').forEach(v => v.classList.remove('on'));
      document.getElementById('v-' + id).classList.add('on');
      let btns = document.querySelectorAll('.h-tab');
      btns.forEach((b, i) => {
        b.classList.remove('active');
        if ((id === 'map' && i === 0) || (id === 'planting' && i === 1)) b.classList.add('active');
      });
      setTimeout(() => {
        if (id === 'map') mainMap.invalidateSize();
        if (id === 'planting') {
          ensurePlantMap().invalidateSize();
        }
      }, 150);
    };







    window.addEventListener('resize', () => {
      setTimeout(() => {
        mainMap.invalidateSize();
        if (plantMap) plantMap.invalidateSize();
      }, 100);
    });

    function findDelineationRecordById(delineationId) {
      const pools = [focusDelineationRecord, ...savedDelineations, ...residentDelineations, ...approvedDelineations];
      return pools.find(r => r && Number(r.id) === Number(delineationId)) || null;
    }

    function injectFocusDelineationIfNeeded(delineationId) {
      if (!delineationId) return;
      if (drawnFeatures.some(f => Number(f.delineation_id) === Number(delineationId))) return;

      const record = findDelineationRecordById(delineationId);
      if (!record || !Array.isArray(record.features) || !record.features.length) return;

      const isOwn = Number(record.user_id) === Number(authUserId);
      pushDelineationFeatures(record, {
        is_own: isOwn,
        created_by: record.user?.name || (isExpertUser ? 'Resident' : 'Community'),
      });
      redrawFeatures();
    }

    function flyToDelineationRecord(record) {
      if (!record || typeof mainMap === 'undefined' || !mainMap) return;
      const features = Array.isArray(record.features) ? record.features.filter(isValidMapFeature) : [];
      if (!features.length) return;

      const points = [];
      features.forEach(f => extractPoints(f.coords).forEach(pt => points.push(pt)));
      if (!points.length) return;

      if (points.length === 1 || features[0]?.type === 'point') {
        const [lat, lng] = points[0];
        mainMap.flyTo([lat, lng], Math.max(mainMap.getZoom(), 15), { duration: 0.85 });
        return;
      }

      const latLngs = points.map(c => L.latLng(c[0], c[1]));
      mainMap.flyToBounds(L.latLngBounds(latLngs), {
        padding: [60, 60],
        maxZoom: 17,
        duration: 0.85,
      });
    }

    // Pending delineations: the others it overlaps (overlaps in the map payload), so an expert reviewing it sees
    // the same mangroves mapped twice (e.g. drawn by hand, then flown with a drone) before approving both.
    function renderDelineationOverlaps(feature) {
      const box = document.getElementById('delineationOverlapBox');
      const list = document.getElementById('delineationOverlapList');
      if (!box || !list) return;
      const overlaps = !feature.is_approved && !feature.is_rejected && Array.isArray(feature.overlaps) ? feature.overlaps : [];
      box.hidden = overlaps.length === 0;
      if (!overlaps.length) {
        list.replaceChildren();
        return;
      }
      const sharedHa = overlaps.reduce((sum, item) => sum + Number(item.overlap_ha || 0), 0);
      document.getElementById('delineationOverlapTitle').textContent = overlaps.length === 1
        ? 'Overlaps another delineation'
        : `Overlaps ${overlaps.length} other delineations`;
      document.getElementById('delineationOverlapHint').textContent = isExpertUser
        ? `About ${sharedHa.toFixed(2)} ha is mapped more than once. Approving both counts it twice: keep one and remove or reject the other.`
        : `About ${sharedHa.toFixed(2)} ha is mapped more than once. If it is the same place, delete the copy you no longer need.`;
      list.replaceChildren(...overlaps.map(item => {
        const li = document.createElement('li');
        const text = document.createElement('span');
        const name = document.createElement('strong');
        name.textContent = `#${item.id} ${item.name}`;
        const detail = document.createElement('small');
        const share = item.overlap_percent >= 1 ? `${Math.round(item.overlap_percent)}% of it` : 'under 1% of it';
        detail.textContent = [
          `${Number(item.overlap_ha).toFixed(2)} ha shared (${share})`,
          item.source,
          item.status === 'approved' ? 'Approved' : 'Pending',
          item.own ? 'yours' : (item.mapped_by ? `by ${item.mapped_by}` : null),
        ].filter(Boolean).join(' · ');
        text.append(name, detail);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'delineation-overlap-show';
        button.dataset.overlapDelineation = String(item.id);
        button.textContent = 'Show';
        li.append(text, button);
        return li;
      }));
    }

    document.getElementById('delineationOverlapList')?.addEventListener('click', event => {
      const button = event.target.closest('[data-overlap-delineation]');
      if (!button || isDrawingLocked()) return;
      const id = Number(button.dataset.overlapDelineation);
      const featureIndex = drawnFeatures.findIndex(f => Number(f.delineation_id) === id);
      if (featureIndex >= 0) {
        selectDrawnFeature(featureIndex);
        return;
      }
      const record = findDelineationRecordById(id);
      if (record) flyToDelineationRecord(record);
      else AppActions.notify('That delineation is not loaded on this map.', 'error');
    });

    function openDelineationFromQueryParam() {
      const params = new URLSearchParams(window.location.search);
      const delineationId = Number(focusDelineationId || params.get('delineation'));
      if (!delineationId) return;

      if (typeof show === 'function') {
        show('map');
      }

      const finishOpen = () => {
        injectFocusDelineationIfNeeded(delineationId);

        const featureIndex = drawnFeatures.findIndex(f => Number(f.delineation_id) === delineationId);
        if (featureIndex >= 0) {
          selectDrawnFeature(featureIndex);
          return;
        }

        const zoneIndex = zones.findIndex(z => Number(z.id) === delineationId);
        if (zoneIndex >= 0) {
          selectZone(zoneIndex);
          return;
        }

        const record = findDelineationRecordById(delineationId);
        if (record) {
          flyToDelineationRecord(record);
        }
      };

      const run = (attempt = 0) => {
        if (typeof mainMap !== 'undefined' && mainMap) {
          mainMap.invalidateSize({ pan: false });
          finishOpen();
          return;
        }
        if (attempt < 12) {
          setTimeout(() => run(attempt + 1), 100);
        }
      };

      setTimeout(() => run(), 250);
    }

    openDelineationFromQueryParam();
    let genusDistributionChart = null;
    try {
      const pieCanvas = document.getElementById('pieC');
      if (pieCanvas && typeof Chart !== 'undefined') {
        genusDistributionChart = new Chart(pieCanvas, {
          type: 'doughnut',
          data: {
            labels: [],
            datasets: [{
              data: [],
              backgroundColor: ['#1e9e62', '#5ab8de', '#f4a840', '#a070e0', '#c0c8b8', '#d96c5f', '#80a84b'],
              borderWidth: 0
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '64%'
          }
        });
      }
    } catch (e) {
      console.warn('pieC chart init error:', e);
    }

    let annualCoverageChart = null;
    try {
      const trendCanvas = document.getElementById('trendC');
      if (trendCanvas && typeof Chart !== 'undefined') {
        annualCoverageChart = new Chart(trendCanvas, {
          type: 'line',
          data: {
            labels: [],
            datasets: [{
              data: [],
              borderColor: '#1e9e62',
              backgroundColor: 'rgba(30,158,98,.12)',
              fill: true,
              tension: .35,
              pointRadius: 3,
              pointBackgroundColor: '#1e9e62',
              pointBorderColor: '#fff',
              pointBorderWidth: 2
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              legend: { display: false }
            },
            scales: {
              y: {
                ticks: {
                  font: { size: 9 },
                  callback: v => new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 }).format(v)
                }
              },
              x: {
                ticks: { font: { size: 9 } }
              }
            }
          }
        });
      }
    } catch (e) {
      console.warn('trendC chart init error:', e);
    }

    let annualObservationRequest = null;
    function setAnnualObservationEmptyState(message) {
      const genusEmpty = document.getElementById('genusDistributionEmpty');
      const coverageEmpty = document.getElementById('coverageTrendEmpty');
      const title = document.getElementById('genusDistributionTitle');
      if (title) title.textContent = 'Genus Distribution';
      if (genusEmpty) {
        genusEmpty.textContent = message || 'No verified genus data for this zone.';
        genusEmpty.style.display = 'block';
      }
      if (coverageEmpty) {
        coverageEmpty.textContent = message || 'No annual measurements for this zone.';
        coverageEmpty.style.display = 'block';
      }
      if (genusDistributionChart) {
        genusDistributionChart.data.labels = [];
        genusDistributionChart.data.datasets[0].data = [];
        genusDistributionChart.update();
      }
      if (annualCoverageChart) {
        annualCoverageChart.data.labels = [];
        annualCoverageChart.data.datasets[0].data = [];
        annualCoverageChart.update();
      }
    }

    function isDelineationModeActive() {
      return !!document.getElementById('delineationToolbar')?.classList.contains('active');
    }

    // "Previous data and now" in Changes over time: one timeline with two series kept apart, the satellite's
    // mangrove hectares inside the area each year (annual-observations' previousData, amber) and then
    // MangroveMap's own figure for it from the year it was added (`mapped`, plus any expert observations, green),
    // with a dashed break where the method changes. Hidden while loading, without the satellite data, or with no
    // area selected. One year at a time (slider, play, or the chart); once the user picks a year the map
    // follows: satellite years show that year's previous data (window.showPreviousDataYear in
    // map-timeline-scripts), later years only the mapped boundary.
    // from / to: the year filter (null = every year); args: the last data, to redraw when the filter changes.
    const previousTimeline = { rows: [], index: 0, points: [], timer: null, from: null, to: null, args: null };
    const formatPreviousHa = value => new Intl.NumberFormat(undefined, { maximumFractionDigits: value < 10 ? 2 : 1 }).format(value);

    function stopPreviousPlay() {
      if (previousTimeline.timer) clearInterval(previousTimeline.timer);
      previousTimeline.timer = null;
      const play = document.getElementById('timelinePreviousPlay');
      if (play) {
        play.querySelector('i').className = 'bi bi-play-fill';
        play.setAttribute('aria-label', 'Play through the years');
      }
    }

    // showOnMap: the user chose this year, so the map follows (not on first load).
    function selectPreviousYear(index, showOnMap = true) {
      const { rows, points } = previousTimeline;
      if (!rows.length) return;
      const next = Math.max(0, Math.min(rows.length - 1, Number(index) || 0));
      previousTimeline.index = next;
      const row = rows[next];
      const parts = [];
      if (row.previous !== null) parts.push(`satellite data ${formatPreviousHa(row.previous)} ha`);
      if (row.mapped !== null) parts.push(`MangroveMap ${formatPreviousHa(row.mapped)} ha${row.pending ? ' (awaiting review)' : ''}`);
      document.getElementById('timelinePreviousYear').textContent = row.year;
      document.getElementById('timelinePreviousHa').textContent = parts.join(' · ') || 'no record';
      const range = document.getElementById('timelinePreviousRange');
      range.value = next;
      range.setAttribute('aria-valuetext', `${row.year}: ${parts.join(', ') || 'no record'}`);
      const [x, y] = points[next];
      const cursor = document.getElementById('timelinePreviousCursor');
      cursor.setAttribute('x1', x);
      cursor.setAttribute('x2', x);
      const dot = document.getElementById('timelinePreviousDot');
      dot.style.left = `${x / 300 * 100}%`;
      dot.style.top = `${y / 48 * 100}%`;
      dot.style.background = row.mapped !== null ? '#1e9e62' : '#c98f00';
      // Years after the satellite's latest: no previous data on the map, only the mapped boundary.
      if (showOnMap) window.showPreviousDataYear?.(row.year, { exact: true });
    }

    function startPreviousPlay() {
      const count = previousTimeline.rows.length;
      if (count < 2) return;
      if (previousTimeline.index >= count - 1) selectPreviousYear(0);
      const play = document.getElementById('timelinePreviousPlay');
      play.querySelector('i').className = 'bi bi-pause-fill';
      play.setAttribute('aria-label', 'Pause');
      previousTimeline.timer = setInterval(() => {
        if (previousTimeline.index >= previousTimeline.rows.length - 1) return stopPreviousPlay();
        selectPreviousYear(previousTimeline.index + 1);
      }, 700);
    }

    (function bindPreviousTimeline() {
      const range = document.getElementById('timelinePreviousRange');
      const play = document.getElementById('timelinePreviousPlay');
      const chart = document.getElementById('timelinePreviousChart');
      if (!range || !play || !chart) return;
      range.addEventListener('input', () => {
        stopPreviousPlay();
        selectPreviousYear(range.value);
      });
      play.addEventListener('click', () => (previousTimeline.timer ? stopPreviousPlay() : startPreviousPlay()));
      const indexAt = event => {
        const box = chart.getBoundingClientRect();
        const share = Math.max(0, Math.min(1, (event.clientX - box.left) / box.width));
        return Math.round(share * (previousTimeline.rows.length - 1));
      };
      let dragging = false;
      chart.addEventListener('pointerdown', event => {
        dragging = true;
        chart.setPointerCapture(event.pointerId);
        stopPreviousPlay();
        selectPreviousYear(indexAt(event));
      });
      chart.addEventListener('pointermove', event => { if (dragging) selectPreviousYear(indexAt(event)); });
      chart.addEventListener('pointerup', () => { dragging = false; });
      chart.addEventListener('pointercancel', () => { dragging = false; });
    })();

    // MangroveMap's figure for the area in a year: that year's expert observation (or the latest before it),
    // the current boundary for this year and when there is none; null before the area was added.
    function mappedHectaresIn(year, mapped, observations, currentYear) {
      if (!mapped || year < Number(mapped.since)) return null;
      if (year >= currentYear) return Number(mapped.areaHa) || 0;
      const before = observations.filter(item => Number(item.year) <= year);
      if (before.length) return Number(before[before.length - 1].coverageAreaHa) || 0;
      return Number(mapped.areaHa) || 0;
    }

    // keepRange: redrawn for the year filter (a new area starts with every year).
    function renderPreviousData(previous, mapped = null, coverage = [], keepRange = false) {
      const section = document.getElementById('timelinePrevious');
      if (!section) return;
      stopPreviousPlay();
      previousTimeline.args = [previous, mapped, coverage];
      if (!keepRange) previousTimeline.from = previousTimeline.to = null;
      const satellite = Array.isArray(previous?.years) ? previous.years : [];
      // Another area (or none): the map's previous data goes back to following the year card.
      if (previousTimeline.rows.length) window.showPreviousDataYear?.(null);
      previousTimeline.rows = [];
      section.hidden = !satellite.length;
      if (!satellite.length) return;

      const format = formatPreviousHa;
      const currentYear = new Date().getFullYear();
      const observations = (Array.isArray(coverage) ? coverage : []).slice().sort((a, b) => a.year - b.year);
      const firstYear = Number(satellite[0].year);
      const lastSatelliteYear = Number(satellite[satellite.length - 1].year);
      const lastYear = Math.max(lastSatelliteYear, mapped ? currentYear : lastSatelliteYear, Number(mapped?.since) || 0);
      const byYear = new Map(satellite.map(item => [Number(item.year), Number(item.mangroveHa) || 0]));
      let rows = [];
      for (let year = firstYear; year <= lastYear; year++) {
        rows.push({
          year,
          previous: byYear.has(year) ? byYear.get(year) : null,
          mapped: mappedHectaresIn(year, mapped, observations, currentYear),
          pending: mapped ? !mapped.approved : false,
        });
      }
      // Year filter: fill the pickers with every year, then keep only the chosen ones.
      const fromEl = document.getElementById('timelinePreviousFrom');
      const toEl = document.getElementById('timelinePreviousTo');
      if (fromEl && toEl) {
        const options = rows.map(row => `<option value="${row.year}">${row.year}</option>`).join('');
        fromEl.innerHTML = options;
        toEl.innerHTML = options;
        let from = previousTimeline.from ?? firstYear;
        let to = previousTimeline.to ?? lastYear;
        if (from > to) [from, to] = [to, from];
        fromEl.value = String(from);
        toEl.value = String(to);
        rows = rows.filter(row => row.year >= from && row.year <= to);
      }
      previousTimeline.rows = rows;

      // Caption: the satellite record, then the area as mapped here, said to be a different method.
      const areaHa = Number(previous.areaHa) || 0;
      const satValues = satellite.map(item => Number(item.mangroveHa) || 0);
      const latestSat = satValues[satValues.length - 1];
      const peak = Math.max(...satValues);
      const peakYear = satellite[satValues.indexOf(peak)].year;
      let caption = peak <= 0
        ? `The satellite record shows no mangroves inside this area in any year from ${firstYear} to ${lastSatelliteYear} (it misses stands narrower than about 30 m).`
        : `Satellite record inside this area: ${format(latestSat)} ha in ${lastSatelliteYear}`
          + (peak > latestSat ? `, most in ${peakYear} with ${format(peak)} ha.` : ', the most of any year.');
      if (mapped) {
        caption += ` MangroveMap: ${format(Number(mapped.areaHa) || 0)} ha surveyed${mapped.approved ? '' : ' (awaiting review)'}, from ${mapped.since}. The two are different methods, so the step between them is not a change on the ground.`;
      }
      document.getElementById('timelinePreviousCaption').textContent = caption;

      // Chart: amber previous data, then the green mapped figure, with a dashed break between the methods.
      const W = 300, H = 48, PAD = 4;
      const high = Math.max(0.0001, ...rows.map(row => Math.max(row.previous ?? 0, row.mapped ?? 0)));
      const xAt = index => rows.length > 1 ? index / (rows.length - 1) * W : W / 2;
      const yAt = value => PAD + (1 - value / high) * (H - 2 * PAD);
      const path = key => rows
        .map((row, index) => row[key] === null ? null : [xAt(index), yAt(row[key])])
        .filter(Boolean)
        .map(([x, y], index) => `${index ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`)
        .join(' ');
      const previousLine = path('previous');
      const lastPreviousIndex = rows.reduce((last, row, index) => row.previous !== null ? index : last, 0);
      document.getElementById('timelinePreviousLine').setAttribute('d', previousLine);
      document.getElementById('timelinePreviousFill').setAttribute('d', previousLine
        ? `${previousLine} L${xAt(lastPreviousIndex).toFixed(1)} ${H} L0 ${H} Z` : '');
      document.getElementById('timelineMappedLine').setAttribute('d', path('mapped'));
      const NS = 'http://www.w3.org/2000/svg';
      const dots = [];
      rows.forEach((row, index) => {
        if (row.mapped === null) return;
        const circle = document.createElementNS(NS, 'circle');
        circle.setAttribute('cx', xAt(index));
        circle.setAttribute('cy', yAt(row.mapped));
        circle.setAttribute('r', 2.5);
        circle.setAttribute('class', 'timeline-mapped-dot');
        dots.push(circle);
      });
      document.getElementById('timelineMappedDots').replaceChildren(...dots);
      const breakLine = document.getElementById('timelinePreviousBreak');
      const hasLater = rows.some(row => row.previous === null) && rows.some(row => row.previous !== null);
      breakLine.style.display = mapped && hasLater ? '' : 'none';
      if (hasLater) {
        const breakX = (xAt(lastPreviousIndex) + xAt(lastPreviousIndex + 1)) / 2;
        breakLine.setAttribute('x1', breakX);
        breakLine.setAttribute('x2', breakX);
      }
      previousTimeline.points = rows.map((row, index) => [xAt(index), yAt(row.mapped ?? row.previous ?? 0)]);
      document.getElementById('timelinePreviousChart').title = peak > 0 ? `Satellite data, most: ${format(peak)} ha (${peakYear})` : '';
      document.getElementById('timelinePreviousFirst').textContent = rows[0].year;
      document.getElementById('timelinePreviousLast').textContent = rows[rows.length - 1].year;
      document.getElementById('timelinePreviousRange').max = rows.length - 1;
      selectPreviousYear(rows.length - 1, false);

      const cell = value => {
        const td = document.createElement('td');
        td.textContent = value === null ? '—' : format(value);
        return td;
      };
      document.getElementById('timelinePreviousRows').replaceChildren(...rows.slice().reverse().map(row => {
        const tr = document.createElement('tr');
        const year = document.createElement('td');
        year.textContent = row.year;
        tr.append(year, cell(row.previous), cell(row.mapped));
        return tr;
      }));

      const source = document.getElementById('timelinePreviousSource');
      const link = document.createElement('a');
      link.href = previous.sourceUrl || 'https://doi.org/10.5281/zenodo.21346456';
      link.target = '_blank';
      link.rel = 'noopener';
      link.textContent = previous.source || 'Global Mangrove Watch';
      source.replaceChildren('Satellite data: the record of ', link, `${previous.license ? ` (${previous.license})` : ''}, about 30 m per pixel, inside this area's current boundary (${format(areaHa)} ha). MangroveMap: the surveyed boundary and expert observations.`);

      // Turns on the year card's "Compare with previous data" (map-timeline-scripts), where the map has it.
      const showButton = document.getElementById('timelinePreviousShow');
      showButton.hidden = typeof window.setPreviousDataComparison !== 'function';
    }

    document.getElementById('timelinePreviousShow')?.addEventListener('click', () => window.setPreviousDataComparison?.(true));
    ['timelinePreviousFrom', 'timelinePreviousTo'].forEach(id => document.getElementById(id)?.addEventListener('change', () => {
      if (!previousTimeline.args) return;
      previousTimeline.from = Number(document.getElementById('timelinePreviousFrom').value);
      previousTimeline.to = Number(document.getElementById('timelinePreviousTo').value);
      renderPreviousData(...previousTimeline.args, true);
    }));

    function loadAnnualObservationCharts(delineationId) {
      annualObservationRequest?.abort();
      renderPreviousData(null);
      if (isDelineationModeActive()) {
        // Users are actively delineating: keep "Changes over time" (and its
        // historical map overlay) out of the way.
        setTemporalHistory([], 'idle');
        setAnnualObservationEmptyState(null);
        return;
      }
      if (!delineationId) {
        setTemporalHistory([], 'empty');
        setAnnualObservationEmptyState(null);
        return;
      }
      document.getElementById('mapTimelineControl')?.classList.remove('collapsed');
      setTemporalHistory([], 'loading');
      setAnnualObservationEmptyState(delineationId ? 'Loading verified observations...' : null);

      annualObservationRequest = new AbortController();
      fetch(`${annualObservationBaseUrl}/${encodeURIComponent(delineationId)}/annual-observations`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        signal: annualObservationRequest.signal
      })
        .then(response => {
          if (!response.ok) throw new Error('Unable to load annual observations.');
          return response.json();
        })
        .then(data => {
          const coverage = Array.isArray(data.coverage) ? data.coverage : [];
          setTemporalHistory(coverage);
          renderPreviousData(data.previousData, data.mapped, coverage);
          const genusDistribution = Array.isArray(data.genusDistribution) ? data.genusDistribution : [];
          const genusEmpty = document.getElementById('genusDistributionEmpty');
          const coverageEmpty = document.getElementById('coverageTrendEmpty');
          const title = document.getElementById('genusDistributionTitle');

          if (annualCoverageChart) {
            annualCoverageChart.data.labels = coverage.map(item => String(item.year));
            annualCoverageChart.data.datasets[0].data = coverage.map(item => Number(item.coverageAreaHa));
            annualCoverageChart.update();
          }
          if (coverageEmpty) {
            coverageEmpty.textContent = coverage.length
              ? ''
              : 'No observed changes yet. Experts add one by saving a boundary edit as an observed change.';
            coverageEmpty.style.display = coverage.length ? 'none' : 'block';
          }

          if (genusDistributionChart) {
            genusDistributionChart.data.labels = genusDistribution.map(item => item.label);
            genusDistributionChart.data.datasets[0].data = genusDistribution.map(item => Number(item.share));
            genusDistributionChart.update();
          }
          if (title) {
            title.textContent = data.genusYear
              ? `Genus Distribution (${data.genusYear})`
              : 'Genus Distribution';
          }
          if (genusEmpty) {
            // Observations from boundary edits list the genera present rather than percentages.
            const generaPresent = Array.isArray(data.generaPresent) ? data.generaPresent : [];
            genusEmpty.textContent = genusDistribution.length
              ? ''
              : generaPresent.length
                ? `Genera present: ${generaPresent.join(', ')}`
                : 'No verified genus data has been recorded for this zone.';
            genusEmpty.style.display = genusDistribution.length ? 'none' : 'block';
          }
        })
        .catch(error => {
          if (error.name !== 'AbortError') {
            console.error(error);
            setAnnualObservationEmptyState('Annual observations could not be loaded.');
            setTemporalHistory([], 'error');
          }
        });
    }

    try {
      const plantTrendCanvas = document.getElementById('plantTrendC');
      if (plantTrendCanvas && typeof Chart !== 'undefined') {
        new Chart(plantTrendCanvas, {
          type: 'line',
          data: {
            labels: [],
            datasets: [{
              data: [],
              borderColor: '#1e9e62',
              backgroundColor: 'rgba(30,158,98,.1)',
              fill: true
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
              y: {
                ticks: {
                  callback: v => (v / 1000).toFixed(0) + 'k'
                }
              }
            }
          }
        });
      }
    } catch (e) {
      console.warn('plantTrendC chart init error:', e);
    }

    const plantListDiv = document.getElementById('plantSitesList');
    plantSites.forEach((s, i) => {
      const card = document.createElement('div');
      card.className = 'site-card';
      card.setAttribute('onclick', `flyPlant(${i})`);
      card.innerHTML = `<div class="sc-head"><div class="sc-rank ${s.priority === 'Critical' ? 'rg' : (s.priority === 'High' ? 'ra' : 'rb')}">${i + 1}</div><div class="sc-name">${s.name}</div></div><div class="sc-sp">${s.priority} priority zone</div><div class="sc-foot"><div class="sbar"><div class="strack"><div class="sfill" style="width:${s.score}%;background:${s.color}"></div></div><span style="font-size:10px;font-weight:700;color:${s.color}">${s.score}%</span></div><span class="ptag" style="background:${s.color}20;border-color:${s.color};color:${s.color}">${s.priority}</span></div>`;
      plantListDiv.appendChild(card);
    });

    // Clean transitionend handler on right panel: single map resize when sliding animation finishes
    const rightPanelEl = document.getElementById('mapRightPanel');
    if (rightPanelEl) {
      rightPanelEl.addEventListener('transitionend', (e) => {
        if (e.target === rightPanelEl && (e.propertyName === 'width' || e.propertyName === 'transform')) {
          mainMap.invalidateSize({ pan: false });
        }
      });
    }

    // =========================================================
    // TEMPORAL MONITORING (CHANGES OVER TIME) TIMELINE CONTROLLER
    // =========================================================
    const sampleTemporalData = [
      {
        year: '2021',
        label: '2021 (Baseline)',
        area: 46178,
        areaFormatted: '46,178 ha',
        ndvi: 0.69,
        ndviText: '0.69 (Moderate)',
        changeBadge: 'Baseline (2021)',
        isNegative: false,
        summaryArea: '46,178',
        markerOpacity: 0.75,
        markerScale: 0.92
      },
      {
        year: '2022',
        label: '2022 (Disturbance)',
        area: 45900,
        areaFormatted: '45,900 ha',
        ndvi: 0.67,
        ndviText: '0.67 (Degraded)',
        changeBadge: '-0.6% post-storm',
        isNegative: true,
        summaryArea: '45,900',
        markerOpacity: 0.65,
        markerScale: 0.85
      },
      {
        year: '2023',
        label: '2023 (Early Regrowth)',
        area: 46360,
        areaFormatted: '46,360 ha',
        ndvi: 0.71,
        ndviText: '0.71 (Regrowth)',
        changeBadge: '+1.0% recovery',
        isNegative: false,
        summaryArea: '46,360',
        markerOpacity: 0.8,
        markerScale: 0.95
      },
      {
        year: '2024',
        label: '2024 (Active Regrowth)',
        area: 46820,
        areaFormatted: '46,820 ha',
        ndvi: 0.74,
        ndviText: '0.74 (Healthy)',
        changeBadge: '+2.0% canopy gain',
        isNegative: false,
        summaryArea: '46,820',
        markerOpacity: 0.88,
        markerScale: 1.0
      },
      {
        year: '2025',
        label: '2025 (Dense Canopy)',
        area: 47100,
        areaFormatted: '47,100 ha',
        ndvi: 0.76,
        ndviText: '0.76 (Dense)',
        changeBadge: '+2.6% protection',
        isNegative: false,
        summaryArea: '47,100',
        markerOpacity: 0.92,
        markerScale: 1.05
      },
      {
        year: '2026',
        label: '2026 (Current)',
        area: 47382,
        areaFormatted: '47,382 ha',
        ndvi: 0.78,
        ndviText: '0.78 (Optimal)',
        changeBadge: '+3.2% net recovery',
        isNegative: false,
        summaryArea: '47,382',
        markerOpacity: 1.0,
        markerScale: 1.1
      }
    ];

    let temporalData = [];
    let currentTimelineIndex = 0;
    let temporalDelineationGroup = null;

    function applyTimelineEpoch(index) {
      const item = temporalData[index];
      if (!item) return;

      currentTimelineIndex = index;

      // Update Badges & Text
      const badgeEl = document.getElementById('timelineChangeBadge');
      if (badgeEl) {
        badgeEl.textContent = item.changeBadge;
        if (item.isNegative) {
          badgeEl.classList.add('badge-negative');
        } else {
          badgeEl.classList.remove('badge-negative');
        }
      }

      const yearEl = document.getElementById('timelineSelectedYear');
      if (yearEl) yearEl.textContent = item.label;

      const areaEl = document.getElementById('timelineAreaStat');
      if (areaEl) areaEl.textContent = item.areaFormatted;

      const sourceEl = document.getElementById('timelineSourceStat');
      if (sourceEl) sourceEl.textContent = item.sourceText;

      renderTemporalObservation(item);
      updateTemporalEpochList();
    }

    function setTemporalHistory(observations, state = 'ready') {
      const timelineControl = document.getElementById('mapTimelineControl');
      const hasSelectedArea = state !== 'idle';
      if (timelineControl) timelineControl.style.display = hasSelectedArea ? 'block' : 'none';

      temporalData = observations.map((observation, index) => {
        const coverage = Number(observation.coverageAreaHa);
        const previousCoverage = index > 0 ? Number(observations[index - 1].coverageAreaHa) : null;
        const change = previousCoverage > 0 ? ((coverage - previousCoverage) / previousCoverage) * 100 : null;
        const changeText = change === null
          ? 'First recorded observation'
          : `${change > 0 ? '+' : ''}${change.toFixed(1)}% since ${observations[index - 1].year}`;

        return {
          year: String(observation.year),
          label: `${observation.year} observation`,
          areaFormatted: `${new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(coverage)} ha`,
          sourceText: observation.source || 'Not recorded',
          changeBadge: changeText,
          isNegative: change !== null && change < 0,
          features: Array.isArray(observation.features) ? observation.features : [],
        };
      });
      currentTimelineIndex = Math.max(temporalData.length - 1, 0);

      if (temporalData.length) {
        applyTimelineEpoch(currentTimelineIndex);
      } else {
        const badge = document.getElementById('timelineChangeBadge');
        const year = document.getElementById('timelineSelectedYear');
        const area = document.getElementById('timelineAreaStat');
        const source = document.getElementById('timelineSourceStat');
        if (badge) {
          badge.textContent = state === 'restricted'
            ? 'Expert history only'
            : state === 'loading' ? 'Loading history'
              : state === 'idle' ? 'Select an area'
                : state === 'error' ? 'History unavailable' : 'No annual history';
          badge.classList.remove('badge-negative');
        }
        if (year) year.textContent = state === 'loading'
          ? 'Loading...'
          : state === 'idle' ? 'Select an area'
            : state === 'error' ? 'Unable to load' : 'No observations';
        if (area) area.textContent = '-';
        if (source) source.textContent = '-';
        const epochList = document.getElementById('temporalEpochList');
        if (epochList) {
          const emptyState = document.createElement('div');
          emptyState.className = 'timeline-empty';
          emptyState.textContent = state === 'restricted'
            ? 'Annual observation history is available to experts only.'
            : state === 'loading' ? 'Loading annual observations...'
              : state === 'error' ? 'Annual observations could not be loaded.'
                : 'No annual observations have been recorded for this area.';
          epochList.replaceChildren(emptyState);
        }
        temporalDelineationGroup?.clearLayers();
      }
    }

    function renderTemporalObservation(item) {
      if (typeof mainMap === 'undefined' || !mainMap) return;
      if (!temporalDelineationGroup) {
        temporalDelineationGroup = L.layerGroup().addTo(mainMap);
      }
      temporalDelineationGroup.clearLayers();
      const boundsPoints = [];

      item.features.forEach(feature => {
        const points = extractPoints(feature.coords)
          .filter(point => Number.isFinite(point[0]) && Number.isFinite(point[1]));
        if (points.length === 0) return;

        let layer;
        if (feature.type === 'point') {
          layer = L.circleMarker(points[0], {
            radius: 8,
            color: '#fff',
            weight: 2,
            fillColor: '#1e9e62',
            fillOpacity: 0.9,
          });
        } else if (feature.type === 'line') {
          layer = L.polyline(points, { color: '#1e9e62', weight: 4 });
        } else if (feature.type === 'area') {
          layer = L.polygon(points, { color: '#1e9e62', weight: 2, fillOpacity: 0.3 });
        }
        if (!layer) return;
        layer.addTo(temporalDelineationGroup);
        boundsPoints.push(...points);
      });

      if (boundsPoints.length === 1) {
        mainMap.flyTo(boundsPoints[0], Math.max(mainMap.getZoom(), 16), { duration: 0.6 });
      } else if (boundsPoints.length > 1) {
        mainMap.flyToBounds(L.latLngBounds(boundsPoints), { padding: [50, 50], maxZoom: 17, duration: 0.6 });
      }
    }

    // =========================================================
    // SAMPLE MULTI-YEAR TEMPORAL DELINEATION
    // =========================================================
    const sampleTemporalEpochs = [
      {
        year: '2021',
        label: '2021 Baseline',
        areaFormatted: '12.4 ha',
        ndviText: '0.69 (Moderate)',
        status: 'Baseline Survey',
        notes: 'Initial municipal survey of remnant fringe mangroves prior to restoration.',
        isNegative: false,
        color: '#1e9e62',
        coords: [
          [10.354, 124.968],
          [10.358, 124.972],
          [10.355, 124.976],
          [10.350, 124.972]
        ]
      },
      {
        year: '2022',
        label: '2022 Storm Gap',
        areaFormatted: '11.8 ha (-4.8%)',
        ndviText: '0.67 (Disturbed)',
        status: 'Storm Disturbance',
        notes: 'Severe storm damage defoliated north-eastern seaward fringe; gap created.',
        isNegative: true,
        color: '#c07818',
        coords: [
          [10.353, 124.968],
          [10.356, 124.971],
          [10.353, 124.974],
          [10.350, 124.971]
        ]
      },
      {
        year: '2023',
        label: '2023 Reforestation',
        areaFormatted: '14.1 ha (+13.7%)',
        ndviText: '0.71 (Regrowth)',
        status: 'Community Planting',
        notes: '4,200 Rhizophora & Avicennia propagules planted along tidal flats.',
        isNegative: false,
        color: '#1e9e62',
        coords: [
          [10.353, 124.967],
          [10.359, 124.973],
          [10.357, 124.977],
          [10.349, 124.973]
        ]
      },
      {
        year: '2024',
        label: '2024 Sapling Growth',
        areaFormatted: '16.2 ha (+30.6%)',
        ndviText: '0.74 (Healthy)',
        status: 'Active Expansion',
        notes: '84% survival rate; sapling root networks stabilizing coastal sediment.',
        isNegative: false,
        color: '#1e9e62',
        coords: [
          [10.352, 124.966],
          [10.361, 124.974],
          [10.359, 124.979],
          [10.348, 124.974]
        ]
      },
      {
        year: '2025',
        label: '2025 Canopy Closure',
        areaFormatted: '17.8 ha (+43.5%)',
        ndviText: '0.76 (Dense)',
        status: 'Secondary Forest',
        notes: 'Canopy closure formed across creek estuary; juvenile fish nursery restored.',
        isNegative: false,
        color: '#1e9e62',
        coords: [
          [10.351, 124.965],
          [10.363, 124.975],
          [10.361, 124.981],
          [10.347, 124.975]
        ]
      },
      {
        year: '2026',
        label: '2026 Optimal Canopy',
        areaFormatted: '19.4 ha (+56.4% gain)',
        ndviText: '0.78 (Optimal)',
        status: 'Protected Sanctuary',
        notes: 'Dense, continuous mangrove buffer protecting coastal communities from storm surge.',
        isNegative: false,
        color: '#1e9e62',
        coords: [
          [10.350, 124.964],
          [10.365, 124.976],
          [10.363, 124.983],
          [10.346, 124.976]
        ]
      }
    ];

    let sampleActivePolygon = null;
    let isTemporalZoneSelected = false;

    function renderSampleTemporalDelineation(epochIndex) {
      if (typeof mainMap === 'undefined' || !mainMap) return;
      if (!temporalDelineationGroup) {
        temporalDelineationGroup = L.layerGroup().addTo(mainMap);
      }
      temporalDelineationGroup.clearLayers();

      const epoch = sampleTemporalEpochs[epochIndex];
      if (!epoch) return;

      // 1. Ghost Boundary for 2021 Baseline
      const baselineCoords = sampleTemporalEpochs[0].coords;
      L.polygon(baselineCoords, {
        color: '#3a7d5a',
        weight: 1.5,
        dashArray: '4, 4',
        fillColor: '#3a7d5a',
        fillOpacity: 0.08,
        interactive: false
      }).addTo(temporalDelineationGroup);

      // 2. Active Year Polygon (expands & adjusts with the epoch)
      sampleActivePolygon = L.polygon(epoch.coords, {
        color: epoch.color,
        weight: 2.5,
        fillColor: epoch.color,
        fillOpacity: epoch.isNegative ? 0.35 : 0.48,
        interactive: true
      }).addTo(temporalDelineationGroup);

      sampleActivePolygon.bindTooltip(
        `<div style="font-family:'Manrope',sans-serif;font-size:11px;">
           <strong style="color:${epoch.color};">${epoch.year} Delineation</strong><br>
           Area: <b>${epoch.areaFormatted}</b><br>
           Health: <b>${epoch.ndviText}</b>
         </div>`,
        { sticky: true }
      );

      sampleActivePolygon.on('click', (e) => {
        if (drawingMode) return;
        if (e && e.originalEvent) L.DomEvent.stopPropagation(e);
        selectTemporalZone();
      });

      // 3. Center indicator badge
      const centerLat = (epoch.coords[0][0] + epoch.coords[2][0]) / 2;
      const centerLng = (epoch.coords[0][1] + epoch.coords[2][1]) / 2;
      const centerIcon = L.divIcon({
        html: `<div style="background:${epoch.color};width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:13px;box-shadow:0 3px 10px rgba(0,0,0,0.3);border:2px solid #fff;cursor:pointer;">
                 <i class="bi bi-clock-history"></i>
               </div>`,
        iconSize: [26, 26],
        iconAnchor: [13, 13]
      });

      const centerMarker = L.marker([centerLat, centerLng], { icon: centerIcon }).addTo(temporalDelineationGroup);
      centerMarker.on('click', (e) => {
        if (drawingMode) return;
        if (e && e.originalEvent) L.DomEvent.stopPropagation(e);
        selectTemporalZone();
      });

      // Update sidebar zone row
      const rowHa = document.getElementById('temporalZoneHa');
      if (rowHa) rowHa.textContent = epoch.areaFormatted.split(' ')[0];

      // Update right panel details if temporal zone is selected
      if (isTemporalZoneSelected) {
        document.getElementById('dArea').textContent = epoch.areaFormatted;
        document.getElementById('dStatus').textContent = epoch.status;
        document.getElementById('dStatus').className = `d-val ${epoch.isNegative ? 'p' : 'g'}`;
        document.getElementById('dScan').textContent = `${epoch.year} Satellite Epoch`;
        updateTemporalEpochList();
      }
    }

    window.selectTemporalZone = function () {
      isTemporalZoneSelected = true;
      currentSelectedZoneIndex = -1;
      selectedDrawnIndex = -1;

      document.querySelectorAll('.zone-row').forEach(r => r.classList.remove('sel'));
      document.getElementById('temporalZoneRow')?.classList.add('sel');

      const epoch = sampleTemporalEpochs[currentTimelineIndex];
      openRightPanel();

      document.getElementById('delineationInfoCard').style.display = 'none';
      document.getElementById('zoneDetailsContent').style.display = 'block';

      document.getElementById('dName').textContent = 'Silago Bay Reforestation Site';
      document.getElementById('dArea').textContent = epoch.areaFormatted;
      document.getElementById('dStatus').textContent = epoch.status;
      document.getElementById('dStatus').className = `d-val ${epoch.isNegative ? 'p' : 'g'}`;
      document.getElementById('dGenus').textContent = 'Rhizophora & Avicennia';
      document.getElementById('dScan').textContent = `${epoch.year} Satellite Epoch`;

      setRemoveDelineationVisible(false);

      updateTemporalEpochList();

      if (sampleActivePolygon && mainMap) {
        mainMap.flyToBounds(sampleActivePolygon.getBounds(), { padding: [60, 60], maxZoom: 16, duration: 0.8 });
      }
    };

    window.focusTemporalSampleZone = function (e) {
      if (e) e.stopPropagation();
      selectTemporalZone();
    };

    function updateTemporalEpochList() {
      const container = document.getElementById('temporalEpochList');
      if (!container) return;
      container.replaceChildren();
      temporalData.forEach((item, index) => {
        const row = document.createElement('button');
        row.type = 'button';
        row.className = `temporal-epoch-row ${index === currentTimelineIndex ? 'active' : ''}`;
        row.setAttribute('aria-pressed', String(index === currentTimelineIndex));
        row.addEventListener('click', () => applyTimelineEpoch(index));
        row.addEventListener('keydown', event => {
          if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            applyTimelineEpoch(index);
          }
        });

        const year = document.createElement('span');
        year.className = 'epoch-year-badge';
        year.textContent = item.year;
        const content = document.createElement('span');
        content.className = 'epoch-content';
        const headline = document.createElement('span');
        headline.className = 'epoch-headline';
        const source = document.createElement('span');
        source.className = 'epoch-source';
        source.textContent = item.sourceText;
        const area = document.createElement('span');
        area.className = 'epoch-area';
        area.textContent = item.areaFormatted;
        const detail = document.createElement('span');
        detail.className = 'epoch-sub';
        detail.textContent = item.changeBadge;

        headline.append(source, area);
        content.append(headline, detail);
        row.append(year, content);
        container.appendChild(row);
      });
    }

    window.toggleTimelineCollapse = function (e) {
      if (e) e.stopPropagation();
      const control = document.getElementById('mapTimelineControl');
      if (control) {
        control.classList.toggle('collapsed');
      }
    };

    window.handleTimelineHeaderClick = function (e) {
      const control = document.getElementById('mapTimelineControl');
      if (control && control.classList.contains('collapsed')) {
        control.classList.remove('collapsed');
      }
    };

    setTemporalHistory([], 'idle');


    // Opened from "Use as delineation" on another page: load that drone layer's AI extent as a draft.
    async function loadAiExtentFromQueryParam() {
      const url = new URL(window.location.href);
      const layerId = url.searchParams.get('ai_layer');
      if (!layerId) return;
      // Drop the parameter so a reload does not add the draft a second time.
      url.searchParams.delete('ai_layer');
      window.history.replaceState(window.history.state, '', url);
      if (!/^\d+$/.test(layerId)) return;

      try {
        const response = await fetch(`${droneImageryStatusUrl}/${encodeURIComponent(layerId)}/segmentation`, {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.message || 'Unable to load the AI mangrove extent for this drone layer.');
        if (!payload.features?.length) {
          alert('The AI did not detect any mangrove areas large enough to delineate on this drone layer.');
          return;
        }
        // Show the drone imagery underneath so the AI shapes can be checked against it.
        await loadDroneImageryLayers(Number(layerId)).catch(error => console.error('Unable to show drone imagery.', error));
        window.useAiExtentAsDelineation(payload, { id: payload.id, name: payload.name });
      } catch (error) {
        console.error('AI extent load failed:', error);
        alert(error.message || 'Unable to load the AI mangrove extent.');
      }
    }

    /*
     * Delineation draft (Delineate page): the shapes drawn but not saved yet, with their genera and field
     * observations, are copied to the login session a few seconds after each change (DelineationDraftController)
     * and put back on the map when the page opens again. It lives only in the session: signing out, or the
     * session running out (SESSION_LIFETIME), deletes it, which the chip, the panel note and the logout question say.
     */
    const delineationDraftUrl = @json(route('delineations.draft.show'));
    const DRAFT_SYNC_MS = 3000;
    const DRAFT_KEEPALIVE_MAX = 60000; // browsers refuse keepalive bodies over 64 KB
    let draftReady = false;      // nothing is sent until the saved draft has been checked
    let draftServerJson = null;  // what the session holds ('' = no draft, null = unknown)
    let draftFailedJson = null;  // last body the server refused, not sent again
    let draftSyncing = false;
    let draftStopped = false;    // signed out (401/419): stop trying

    function delineationDraftFeatures() {
      return drawnFeatures
        .filter(feature => !feature.delineation_id && !feature.added_in_boundary_edit && isValidMapFeature(feature))
        .map(feature => {
          const copy = JSON.parse(JSON.stringify(feature));
          Object.keys(copy).forEach(key => { if (key.startsWith('is_editing')) delete copy[key]; });
          return copy;
        });
    }

    function setLogoutDraftWarning(hasDraft) {
      document.querySelectorAll('[data-logout-form]').forEach(form => {
        form.dataset.confirmMessage = hasDraft
          ? 'Your unsaved delineation draft will be lost. Save it first if you want to keep it.'
          : (form.dataset.defaultConfirmMessage || form.dataset.confirmMessage);
      });
    }

    function showDraftState(state, count) {
      const chip = document.getElementById('delineationDraftChip');
      const label = document.getElementById('delineationDraftState');
      if (!chip || !label) return;
      chip.hidden = !count;
      chip.classList.toggle('is-error', state === 'error');
      const icon = chip.querySelector(':scope > i');
      if (icon) {
        icon.className = state === 'error' ? 'bi bi-exclamation-triangle-fill'
          : (state === 'saving' ? 'bi bi-cloud-arrow-up' : 'bi bi-cloud-check');
      }
      const areas = count === 1 ? '1 area' : `${count} areas`;
      label.textContent = state === 'saving' ? 'Saving draft…'
        : state === 'error' ? 'Draft not saved'
        : `Draft saved (${areas})`;
    }

    async function syncDelineationDraft({ keepalive = false } = {}) {
      if (!draftReady || draftSyncing || draftStopped || isSavingDelineation) return;
      const features = delineationDraftFeatures();
      const json = features.length ? JSON.stringify({ features }) : '';
      if (json === draftServerJson || json === draftFailedJson) return;
      if (!json && draftServerJson === null) return; // never wipe a draft we could not read

      draftSyncing = true;
      if (!keepalive) showDraftState('saving', features.length);
      try {
        const response = await fetch(delineationDraftUrl, {
          method: json ? 'PUT' : 'DELETE',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
          credentials: 'same-origin',
          body: json || undefined,
          keepalive: keepalive && json.length < DRAFT_KEEPALIVE_MAX,
        });
        if (response.status === 401 || response.status === 419) {
          draftStopped = true;
          throw new Error('Signed out');
        }
        if (!response.ok) {
          if (response.status !== 429) draftFailedJson = json;
          throw new Error(`HTTP ${response.status}`);
        }
        draftServerJson = json;
        draftFailedJson = null;
        showDraftState('saved', features.length);
        setLogoutDraftWarning(!!json);
      } catch (error) {
        console.warn('Unable to save the delineation draft.', error);
        showDraftState('error', features.length);
      } finally {
        draftSyncing = false;
      }
    }
    window.syncDelineationDraft = syncDelineationDraft;

    async function restoreDelineationDraft() {
      try {
        const response = await fetch(delineationDraftUrl, {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
          cache: 'no-store',
        });
        const body = await response.json();
        if (!response.ok) throw new Error(body?.message || `HTTP ${response.status}`);
        const restored = (Array.isArray(body.draft?.features) ? body.draft.features : [])
          .filter(isValidMapFeature)
          .slice(0, MAX_FEATURES_PER_DELINEATION)
          .map(feature => ({ ...feature, delineation_id: null, is_own: true }));
        if (restored.length) {
          drawnFeatures.push(...restored);
          redrawFeatures();
          saveDrawingStateToHistory();
          updateSaveButtonState();
          const areas = restored.length === 1 ? '1 area' : `${restored.length} areas`;
          window.AppActions.notify(`Your draft is back (${areas}). It is kept until you sign out, so save it to keep it.`);
        }
        draftServerJson = restored.length ? JSON.stringify({ features: delineationDraftFeatures() }) : '';
        showDraftState('saved', restored.length);
        setLogoutDraftWarning(restored.length > 0);
      } catch (error) {
        console.warn('Unable to load the delineation draft.', error);
      }
      draftReady = true;
    }

    document.getElementById('discardDelineationDraftBtn')?.addEventListener('click', async () => {
      const count = delineationDraftFeatures().length;
      if (!count || isGeometryEditLocked()) return;
      const confirmed = await window.AppActions.confirm({
        title: 'Discard this draft?',
        message: count === 1
          ? 'The unsaved area is removed from the map. Undo brings it back while this page is open.'
          : `The ${count} unsaved areas are removed from the map. Undo brings them back while this page is open.`,
        confirmLabel: 'Discard',
        tone: 'danger',
      });
      if (!confirmed) return;
      const selected = drawnFeatures[selectedDrawnIndex];
      drawnFeatures = drawnFeatures.filter(feature => feature.delineation_id || feature.added_in_boundary_edit);
      currentFeature = null;
      if (selected && !selected.delineation_id) {
        selectedDrawnIndex = -1;
        document.getElementById('delineationInfoCard').style.display = 'none';
        closeRightPanel();
      } else if (selected) {
        selectedDrawnIndex = drawnFeatures.indexOf(selected);
      }
      saveDrawingStateToHistory();
      redrawFeatures();
      updateSaveButtonState();
      await syncDelineationDraft();
      window.AppActions.notify('Draft discarded.');
    });

    if (APP_PAGE === 'delineate') {
      const toolbar = document.getElementById('delineationToolbar');
      if (toolbar && !toolbar.classList.contains('active') && typeof window.showEditMode === 'function') {
        window.showEditMode();
      }
      // The saved draft first, then a drone survey's AI areas when opened with ?ai_layer=ID.
      (async () => {
        await restoreDelineationDraft();
        loadAiExtentFromQueryParam();
      })();
      setInterval(() => syncDelineationDraft(), DRAFT_SYNC_MS);
      // Leaving or hiding the page: send the latest changes right away.
      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') syncDelineationDraft({ keepalive: true });
      });
      window.addEventListener('pagehide', () => syncDelineationDraft({ keepalive: true }));
    }
</script>

    {{-- Walk the boundary (Delineate page, #walkCard in partials boundary-walk). Inlined into workspace-scripts'
         <script>: uses mainMap, drawnFeatures, the history/selection helpers and the field photo endpoint.
         The phone's GPS is watched while the card is open. "Trace as I walk" adds a point every WALK_STEP_M once the
         accuracy is within the limit picked on the card (walk.maxAccuracy: ±5, ±10 or ±20 m, remembered per browser);
         "Mark corner here" keeps averaging fixes until they are within WALK_CORNER_TARGET_M (or asks after
         WALK_CORNER_MAX_MS whether to use the best it got).
         Stop ends the recording (GPS off); "Use this boundary" (finishWalk) then turns the points into an unsaved area (source 'gps') like a hand-drawn one. The points are kept in
         localStorage while walking, so a closed tab or a reload continues the walk (paused). Photos taken during the
         walk ("Photo here") stay in this page (by walk_id) and are uploaded with the phone's position once the
         delineation is saved (uploadWalkPhotos, called by persistDelineation). --}}
    const WALK_STEP_M = 5;
    // GPS drift: readings wander a few metres while the phone stands still. The dot shows the average of the
    // recent readings (WALK_SMOOTH_FIXES within WALK_SMOOTH_MS), and a traced point needs the phone to be moving:
    // its reported speed at least WALK_MOVING_SPEED (m/s; a slow walk is ~0.8) when it reports one, and a step
    // longer than the full accuracy.
    const WALK_SMOOTH_FIXES = 6;
    const WALK_SMOOTH_MS = 12000;
    const WALK_MOVING_SPEED = 0.5;
    // A phone's first readings come from Wi-Fi and cell towers (often 50-500 m off) before the GPS locks on.
    // Readings worse than this aren't drawn at all ("Finding your position..."), and a reading at least twice as
    // good as the earlier ones replaces them, so the dot jumps to the right spot instead of gliding there.
    const WALK_ROUGH_M = 100;
    // Standing still is judged from where the phone actually went: the newest reading against the average of the
    // readings 6-12 s before it (the newest two averaged too). Moving means more than max(WALK_STILL_M, 3/4 of the
    // accuracy) from there: a slow walk covers ~9 m in that time, while averaged drift around one spot stays smaller, and a reported speed, if any, of at least
    // WALK_MIN_SPEED. While standing still the dot doesn't move for shifts smaller than max(3 m, accuracy).
    const WALK_STILL_M = 5;
    const WALK_MIN_SPEED = 0.3;
    const WALK_TRACK_MS = 15000;
    const WALK_MOVING_RUN = 3;
    // Satellite imagery is blurry beyond this zoom, and at closer zooms GPS wobble looks huge: capped while walking.
    const WALK_MAX_ZOOM = 19;
    const WALK_ACCURACY_CHOICES = [5, 10, 20];
    const WALK_DEFAULT_ACCURACY_M = 10;
    const WALK_ACCURACY_KEY = 'mangrovemap.boundary-walk-accuracy';
    const WALK_CORNER_TARGET_M = 5;
    const WALK_CORNER_MIN_MS = 3000; // at least this long, so a single lucky fix doesn't make the corner
    const WALK_CORNER_SETTLE_MS = 10000; // after this, one fix within the target is enough (phones that report slowly)
    const WALK_CORNER_MAX_MS = 30000;
    const WALK_CORNER_MAX_ACCURACY_M = 30; // worse fixes are never used, even when asked to keep the best
    const WALK_STORAGE_KEY = `mangrovemap.boundary-walk:${authUserId}`;
    const walkPhotosById = new Map(); // walk_id -> [{ file, lat, lng }] for walked areas not saved yet

    function storedWalkAccuracy() {
      try {
        const value = Number(localStorage.getItem(WALK_ACCURACY_KEY));
        return WALK_ACCURACY_CHOICES.includes(value) ? value : WALK_DEFAULT_ACCURACY_M;
      } catch (e) {
        return WALK_DEFAULT_ACCURACY_M;
      }
    }

    const walk = {
      maxAccuracy: storedWalkAccuracy(),
      active: false,
      started: false, // nothing is recorded before Start walking
      stopped: false, // Stop: the GPS is off and the card offers Use this boundary / Continue / Discard
      paused: false,
      walkId: null,
      startedAt: null,
      points: [], // { lat, lng, acc, corner }
      photos: [], // { file, lat, lng, url }
      watchId: null,
      fix: null, // latest { lat, lng, acc, time, speed }
      recent: [], // the last few fixes, averaged into `shown`
      movingRun: 0, // readings in a row that looked like walking
      track: [], // usable fixes of the last WALK_TRACK_MS, for telling walking from standing still
      savedMaxZoom: null, // the map's own max zoom, put back when the card closes
      shown: null, // where the dot is drawn: the smoothed position { lat, lng, acc }
      moving: null, // true / false from the phone's speed, null when it doesn't report one
      sampling: null, // fixes collected by "Mark corner here"
      cornerCancelled: false,
      centred: false, // the map was centred on the first usable reading
      snapped: false, // ...and again, without animation, on the first one within the accuracy limit
      wakeLock: null,
      layer: L.layerGroup(),
    };

    const walkEls = {
      card: document.getElementById('walkCard'),
      startBtn: document.getElementById('walkBoundaryBtn'),
      begin: document.getElementById('walkStartBtn'),
      controls: document.getElementById('walkControls'),
      stoppedPanel: document.getElementById('walkStopped'),
      stop: document.getElementById('walkStopBtn'),
      resume: document.getElementById('walkContinueBtn'),
      discard: document.getElementById('walkDiscardBtn'),
      state: document.getElementById('walkState'),
      accuracy: document.getElementById('walkAccuracy'),
      points: document.getElementById('walkPoints'),
      distance: document.getElementById('walkDistance'),
      area: document.getElementById('walkArea'),
      auto: document.getElementById('walkAutoTrace'),
      accuracyLimit: document.getElementById('walkAccuracyLimit'),
      corner: document.getElementById('walkCornerBtn'),
      photo: document.getElementById('walkPhotoBtn'),
      photoInput: document.getElementById('walkPhotoInput'),
      pause: document.getElementById('walkPauseBtn'),
      undo: document.getElementById('walkUndoBtn'),
      finish: document.getElementById('walkFinishBtn'),
      close: document.getElementById('walkCloseBtn'),
      photos: document.getElementById('walkPhotos'),
      note: document.getElementById('walkNote'),
    };

    function walkDistanceM(a, b) {
      return L.latLng(a.lat, a.lng).distanceTo(L.latLng(b.lat, b.lng));
    }

    function walkCoords() {
      return walk.points.map(point => [point.lat, point.lng]);
    }

    function formatWalkDistance(metres) {
      return metres >= 1000 ? `${(metres / 1000).toFixed(2)} km` : `${Math.round(metres)} m`;
    }

    function saveWalkToStorage() {
      try {
        if (!walk.active || !walk.points.length) {
          localStorage.removeItem(WALK_STORAGE_KEY);
          return;
        }
        localStorage.setItem(WALK_STORAGE_KEY, JSON.stringify({
          walkId: walk.walkId,
          startedAt: walk.startedAt,
          auto: !!walkEls.auto?.checked,
          maxAccuracy: walk.maxAccuracy,
          points: walk.points,
        }));
      } catch (e) { /* storage full or unavailable: the walk still works on this page */ }
    }

    function renderWalkMap() {
      walk.layer.clearLayers();
      const coords = walkCoords();
      if (coords.length > 1) {
        L.polyline(coords, { color: '#1a73e8', weight: 4, opacity: 0.95, interactive: false }).addTo(walk.layer);
      }
      if (coords.length > 2) {
        // How "Use this boundary" will close the shape.
        L.polyline([coords[coords.length - 1], coords[0]], {
          color: '#1a73e8', weight: 2, dashArray: '6 6', opacity: 0.8, interactive: false,
        }).addTo(walk.layer);
        L.polygon(coords, { stroke: false, fillColor: '#1a73e8', fillOpacity: 0.12, interactive: false }).addTo(walk.layer);
      }
      walk.points.forEach(point => {
        L.circleMarker([point.lat, point.lng], {
          radius: point.corner ? 6 : 3,
          color: '#ffffff',
          weight: point.corner ? 2 : 1,
          fillColor: '#1a73e8',
          fillOpacity: 1,
          interactive: false,
        }).addTo(walk.layer);
      });
      walk.photos.forEach(photo => {
        L.marker([photo.lat, photo.lng], {
          icon: L.divIcon({ className: '', html: '<div class="walk-photo-mark"><i class="bi bi-camera-fill"></i></div>', iconSize: [22, 22], iconAnchor: [11, 11] }),
          interactive: false,
          keyboard: false,
        }).addTo(walk.layer);
      });
      if (walk.shown) {
        L.circle([walk.shown.lat, walk.shown.lng], {
          radius: walk.shown.acc, color: '#1a73e8', weight: 1, fillOpacity: 0.1, interactive: false,
        }).addTo(walk.layer);
        L.circleMarker([walk.shown.lat, walk.shown.lng], {
          radius: 8, color: '#ffffff', weight: 3, fillColor: '#1a73e8', fillOpacity: 1, interactive: false,
        }).addTo(walk.layer);
      }
    }

    function renderWalkCard() {
      const els = walkEls;
      const count = walk.points.length;
      let state = 'Waiting for GPS...';
      let recording = false;
      if (!walk.started) {
        state = !walk.fix ? 'Waiting for GPS...'
          : (!walk.shown ? 'Finding your position...' : (walk.fix.acc > walk.maxAccuracy ? 'Weak GPS' : 'Ready to start'));
      }
      else if (walk.stopped) state = 'Stopped';
      else if (walk.paused) state = 'Paused';
      else if (walk.sampling) state = 'Marking corner';
      else if (walk.fix && walk.fix.acc > walk.maxAccuracy) state = 'Waiting for better GPS';
      else if (walk.fix) {
        // Walking / standing still comes from walkIsMoving; null = not known yet (the first few seconds).
        recording = !!els.auto.checked && walk.moving !== false;
        if (walk.moving === true) state = els.auto.checked ? 'Walking... recording' : 'Walking...';
        else if (walk.moving === false) state = 'Standing still';
        else state = els.auto.checked ? 'Recording' : 'Mark each corner';
      }
      els.state.textContent = state;
      els.state.classList.toggle('is-recording', recording);
      els.state.classList.toggle('is-still', state === 'Standing still');

      const acc = walk.fix?.acc;
      els.accuracy.textContent = acc == null ? '-' : `±${Math.round(acc)} m`;
      // Green within the chosen limit, amber up to twice it, red beyond.
      els.accuracy.className = acc == null ? '' : (acc <= walk.maxAccuracy ? 'is-good' : (acc <= walk.maxAccuracy * 2 ? 'is-fair' : 'is-poor'));
      els.points.textContent = String(count);
      let walked = 0;
      for (let i = 1; i < count; i++) walked += walkDistanceM(walk.points[i - 1], walk.points[i]);
      els.distance.textContent = formatWalkDistance(walked);
      const hectares = count > 2 ? calculateFeatureAreaHectares({ type: 'area', coords: walkCoords() }) : null;
      els.area.textContent = hectares == null ? '-' : `${hectares < 10 ? hectares.toFixed(2) : hectares.toFixed(1)} ha`;

      els.pause.querySelector('i').className = walk.paused ? 'bi bi-play-fill' : 'bi bi-pause-fill';
      els.pause.querySelector('span').textContent = walk.paused ? 'Resume' : 'Pause';
      els.undo.disabled = count === 0;
      els.finish.disabled = count < 3;
      els.begin.hidden = walk.started;
      const gpsReady = !!walk.fix && walk.fix.acc <= walk.maxAccuracy;
      els.begin.innerHTML = `<i class="bi bi-play-fill" aria-hidden="true"></i> ${gpsReady ? 'Start walking' : 'Start anyway'}`;
      els.controls.hidden = !walk.started || walk.stopped;
      els.stoppedPanel.hidden = !walk.stopped;
      els.corner.disabled = walk.paused;
      els.photo.disabled = walk.paused;

      els.photos.hidden = walk.photos.length === 0;
      if (els.photos.childElementCount !== walk.photos.length) {
        els.photos.innerHTML = '';
        walk.photos.forEach(photo => {
          const img = document.createElement('img');
          img.src = photo.url;
          img.alt = 'Photo taken on this walk';
          els.photos.append(img);
        });
      }

      let note = 'Keep this page open with the screen on while you walk. Press Stop when you are back where you started.';
      let warning = false;
      if (walk.stopped) {
        note = count < 3
          ? 'Recording is stopped. Walk at least three points apart (Continue walking) to make a boundary, or Discard.'
          : 'Recording is stopped and the GPS is off. Use this boundary closes the shape back to where you started.';
      } else if (!walk.started) {
        // Starting never waits for the GPS: points simply begin once a reading is within the limit.
        note = !walk.fix
          ? 'No GPS reading yet. You can start anyway: points are added as soon as the GPS finds you.'
          : !walk.shown
            ? `Finding your position (about ${Math.round(walk.fix.acc)} m so far). Phones start rough and get precise within a minute or so, faster in the open with mobile data on. You can start anyway.`
          : (walk.fix.acc > walk.maxAccuracy
            ? `The GPS is off by about ${Math.round(walk.fix.acc)} m. You can start anyway: points are added once it is within ±${walk.maxAccuracy} m (or choose a wider limit above).`
            : 'Stand at your starting point and press Start walking. Nothing is recorded until then.');
        warning = !walk.fix || walk.fix.acc > walk.maxAccuracy;
      } else if (walk.sampling) {
        note = `Stand still at the corner. It is saved once the GPS is within ±${WALK_CORNER_TARGET_M} m. Tap the button again to cancel.`;
      } else if (walk.started && !walk.paused && els.auto.checked && walk.moving === false && walk.fix && walk.fix.acc <= walk.maxAccuracy) {
        note = 'You are standing still, so no points are added (the dot may still wander a little: that is normal GPS drift). Points are added again as you walk.';
      } else if (walk.fix && walk.fix.acc > walk.maxAccuracy) {
        note = `The GPS is off by about ${Math.round(walk.fix.acc)} m, more than the ±${walk.maxAccuracy} m you chose, so no points are added. Move into the open or wait a moment.`;
        warning = true;
      } else if (walk.photos.length) {
        note = `${walk.photos.length === 1 ? 'The photo is' : `The ${walk.photos.length} photos are`} added to the area when you save it. Keep this page open until then.`;
      }
      els.note.textContent = note;
      els.note.classList.toggle('is-warning', warning);
    }

    function renderWalk() {
      renderWalkMap();
      renderWalkCard();
    }

    function addWalkPoint(point) {
      walk.points.push(point);
      saveWalkToStorage();
    }

    /** Weighted average (1 / accuracy squared) of fixes, with the best accuracy among them. */
    function averageFixes(fixes) {
      let sumW = 0, lat = 0, lng = 0;
      fixes.forEach(f => {
        const w = 1 / (f.acc * f.acc);
        sumW += w;
        lat += f.lat * w;
        lng += f.lng * w;
      });
      return { lat: lat / sumW, lng: lng / sumW, acc: Math.min(...fixes.map(f => f.acc)) };
    }

    /** true walking, false standing still, null not known yet (no readings from 6+ s ago and no speed). */
    function walkIsMoving(fix) {
      if (fix.acc <= WALK_ROUGH_M) {
        walk.track = walk.track.filter(f => fix.time - f.time <= WALK_TRACK_MS).concat(fix);
      }
      const speedSaysStill = fix.speed !== null && fix.speed < WALK_MIN_SPEED;
      const earlier = walk.track.filter(f => fix.time - f.time >= 6000 && fix.time - f.time <= 12000);
      if (!earlier.length) {
        return fix.speed === null ? null : fix.speed >= WALK_MOVING_SPEED;
      }
      const moved = walkDistanceM(averageFixes(earlier), averageFixes(walk.track.slice(-2)));
      const looksMoving = moved > Math.max(WALK_STILL_M, 0.75 * fix.acc) && !speedSaysStill;
      // A single jump is usually drift: walking shows on WALK_MOVING_RUN readings in a row.
      walk.movingRun = looksMoving ? walk.movingRun + 1 : 0;
      return walk.movingRun >= WALK_MOVING_RUN;
    }

    function onWalkPosition(position) {
      const speed = position.coords.speed;
      const fix = {
        lat: position.coords.latitude,
        lng: position.coords.longitude,
        acc: Math.max(1, position.coords.accuracy || 999),
        time: position.timestamp || Date.now(),
        speed: Number.isFinite(speed) && speed >= 0 ? speed : null,
      };
      walk.fix = fix;
      if (walk.sampling) walk.sampling.push(fix);

      // Moving or standing still: from how far the phone really went in the last few seconds (null = unknown).
      walk.moving = walkIsMoving(fix);
      if (fix.acc <= WALK_ROUGH_M) {
        // Readings much worse than this one (the rough early ones) are dropped rather than averaged in.
        walk.recent = walk.recent
          .filter(f => fix.time - f.time <= WALK_SMOOTH_MS && f.acc <= fix.acc * 2)
          .concat(fix)
          .slice(-WALK_SMOOTH_FIXES);
        // Walking: follow the newest readings closely, so the dot doesn't lag behind. Standing: average them all.
        const next = averageFixes(walk.moving ? walk.recent.slice(-2) : walk.recent);
        // Hold the dot still for small shifts unless they are walking: GPS wobble shouldn't move it.
        const holdWithin = Math.max(3, next.acc);
        if (!walk.shown || walk.moving || walkDistanceM(walk.shown, next) > holdWithin) {
          walk.shown = next;
        } else {
          walk.shown = { ...walk.shown, acc: next.acc };
        }
      }

      if (walk.shown) {
        const here = [walk.shown.lat, walk.shown.lng];
        if (!walk.centred) {
          walk.centred = true;
          mainMap.setView(here, Math.min(Math.max(mainMap.getZoom(), 18), WALK_MAX_ZOOM), { animate: false });
        } else if (!walk.snapped && fix.acc <= walk.maxAccuracy) {
          // The first good reading: jump there at once instead of panning across.
          walk.snapped = true;
          mainMap.setView(here, Math.min(Math.max(mainMap.getZoom(), 18), WALK_MAX_ZOOM), { animate: false });
        } else if (!mainMap.getBounds().pad(-0.15).contains(here)) {
          mainMap.panTo(here);
        }
      }
      if (fix.acc <= walk.maxAccuracy) walk.snapped = true;

      if (walk.started && !walk.paused && !walk.sampling && walkEls.auto.checked && fix.acc <= walk.maxAccuracy
        && walk.moving !== false) {
        const last = walk.points[walk.points.length - 1];
        // The step must be longer than the GPS's own error as well as WALK_STEP_M, or drift draws a scribble.
        // The point is the newest two readings averaged (what the dot shows while walking), which halves the jitter.
        const at = walk.track.length >= 2 ? averageFixes(walk.track.slice(-2)) : fix;
        if (!last || walkDistanceM(last, at) >= Math.max(WALK_STEP_M, fix.acc)) {
          addWalkPoint({ lat: at.lat, lng: at.lng, acc: Math.round(fix.acc), corner: false });
        }
      }
      renderWalk();
    }

    function onWalkPositionError(error) {
      if (error.code === error.PERMISSION_DENIED) {
        AppActions.notify('Location access is turned off for this site. Allow it in the browser settings to walk the boundary.', 'error');
        stopWalkWatch();
        walk.paused = true;
        renderWalk();
      } else {
        walkEls.state.textContent = 'Looking for GPS...';
      }
    }

    function startWalkWatch() {
      if (walk.watchId !== null) return;
      walk.watchId = navigator.geolocation.watchPosition(onWalkPosition, onWalkPositionError, {
        enableHighAccuracy: true, maximumAge: 0, timeout: 30000,
      });
      requestWalkWakeLock();
    }

    function stopWalkWatch() {
      if (walk.watchId !== null) navigator.geolocation.clearWatch(walk.watchId);
      walk.watchId = null;
      releaseWalkWakeLock();
    }

    // Keeps the screen on while walking (where the browser supports it): a locked phone stops the GPS updates.
    async function requestWalkWakeLock() {
      if (!('wakeLock' in navigator) || walk.wakeLock) return;
      try {
        walk.wakeLock = await navigator.wakeLock.request('screen');
        walk.wakeLock.addEventListener?.('release', () => { walk.wakeLock = null; });
      } catch (e) { /* not allowed (battery saver, ...): the note asks to keep the screen on */ }
    }

    function releaseWalkWakeLock() {
      walk.wakeLock?.release?.().catch(() => {});
      walk.wakeLock = null;
    }

    document.addEventListener('visibilitychange', () => {
      if (walk.active && walk.watchId !== null && document.visibilityState === 'visible') requestWalkWakeLock();
    });

    function openWalk(saved = null) {
      if (!('geolocation' in navigator) || !window.isSecureContext) {
        AppActions.notify('Walking the boundary needs location access, which this browser only gives on a secure (https) page.', 'error');
        return false;
      }
      if (isGeometryEditLocked() || currentFeature || drawingMode) {
        AppActions.notify('Finish or cancel what you are drawing or editing first.', 'error');
        return false;
      }
      if (!document.getElementById('delineationToolbar')?.classList.contains('active')) window.showEditMode();
      window.closeRightPanel?.();
      walk.active = true;
      // A walk brought back after a reload was started already: it comes back stopped, GPS off, until Continue.
      walk.started = !!saved;
      walk.stopped = !!saved;
      walk.paused = false;
      walk.walkId = saved?.walkId || `walk-${Date.now()}`;
      walk.startedAt = saved?.startedAt || new Date().toISOString();
      walk.points = Array.isArray(saved?.points) ? saved.points.filter(p => Number.isFinite(p?.lat) && Number.isFinite(p?.lng)) : [];
      walk.photos = [];
      walk.fix = null;
      walk.recent = [];
      walk.track = [];
      walk.movingRun = 0;
      walk.shown = null;
      walk.moving = null;
      walk.sampling = null;
      walk.centred = walk.points.length > 0;
      walk.snapped = false;
      if (saved) walkEls.auto.checked = saved.auto !== false;
      if (WALK_ACCURACY_CHOICES.includes(Number(saved?.maxAccuracy))) walk.maxAccuracy = Number(saved.maxAccuracy);
      if (walkEls.accuracyLimit) walkEls.accuracyLimit.value = String(walk.maxAccuracy);
      walk.layer.addTo(mainMap);
      if (walk.savedMaxZoom === null) walk.savedMaxZoom = mainMap.getMaxZoom();
      mainMap.setMaxZoom(Math.min(walk.savedMaxZoom, WALK_MAX_ZOOM));
      if (mainMap.getZoom() > WALK_MAX_ZOOM) mainMap.setZoom(WALK_MAX_ZOOM, { animate: false });
      walkEls.card.hidden = false;
      walkEls.startBtn?.classList.add('active');
      if (walk.points.length) mainMap.fitBounds(L.latLngBounds(walkCoords()), { padding: [60, 60], maxZoom: 19 });
      if (!walk.stopped) startWalkWatch();
      renderWalk();
      return true;
    }

    function closeWalk() {
      stopWalkWatch();
      walk.photos.forEach(photo => URL.revokeObjectURL(photo.url));
      walk.active = false;
      walk.started = false;
      walk.stopped = false;
      walk.points = [];
      walk.photos = [];
      walk.fix = null;
      walk.recent = [];
      walk.track = [];
      walk.movingRun = 0;
      walk.shown = null;
      walk.moving = null;
      walk.sampling = null;
      walk.layer.clearLayers();
      walk.layer.remove();
      if (walk.savedMaxZoom !== null) mainMap.setMaxZoom(walk.savedMaxZoom);
      walk.savedMaxZoom = null;
      walkEls.card.hidden = true;
      walkEls.startBtn?.classList.remove('active');
      try { localStorage.removeItem(WALK_STORAGE_KEY); } catch (e) { /* unavailable */ }
    }

    function setCornerButton(label, sampling) {
      const btn = walkEls.corner;
      btn.classList.toggle('is-sampling', sampling);
      btn.setAttribute('aria-pressed', sampling ? 'true' : 'false');
      btn.innerHTML = sampling
        ? `<i class="bi bi-hourglass-split" aria-hidden="true"></i> ${escapeHtml(label)}`
        : '<i class="bi bi-geo-alt-fill" aria-hidden="true"></i> Mark corner here';
    }

    function averageWalkFixes(fixes) {
      return averageFixes(fixes);
    }

    function saveWalkCorner(point) {
      addWalkPoint({ lat: point.lat, lng: point.lng, acc: Math.round(point.acc), corner: true });
      renderWalk();
      AppActions.notify(`Corner ${walk.points.filter(p => p.corner).length} marked (±${Math.round(point.acc)} m).`, 'success');
    }

    /**
     * "Mark corner here": collects fixes while the walker stands still and saves their weighted average once enough
     * are within WALK_CORNER_TARGET_M. After WALK_CORNER_MAX_MS it asks whether to keep the best it got.
     * Tapping the button again while it waits cancels the corner.
     */
    async function markWalkCorner() {
      if (walk.sampling) {
        walk.cornerCancelled = true;
        return;
      }
      if (walk.paused || !walk.started) return;
      walk.sampling = walk.fix && Date.now() - walk.fix.time < 2000 ? [walk.fix] : [];
      walk.cornerCancelled = false;
      const started = Date.now();
      setCornerButton('Hold still...', true);
      renderWalkCard();

      const outcome = await new Promise(resolve => {
        const timer = setInterval(() => {
          const elapsed = Date.now() - started;
          const good = walk.sampling.filter(f => f.acc <= WALK_CORNER_TARGET_M);
          const best = walk.sampling.length ? Math.min(...walk.sampling.map(f => f.acc)) : null;
          const finish = result => { clearInterval(timer); resolve(result); };
          if (walk.cornerCancelled || !walk.active) return finish('cancelled');
          if ((good.length >= 3 && elapsed >= WALK_CORNER_MIN_MS) || (good.length >= 1 && elapsed >= WALK_CORNER_SETTLE_MS)) {
            return finish('good');
          }
          if (elapsed >= WALK_CORNER_MAX_MS) return finish('timeout');
          const seconds = Math.ceil((WALK_CORNER_MAX_MS - elapsed) / 1000);
          setCornerButton(best === null ? `Waiting for GPS... ${seconds}s` : `Hold still... ±${Math.round(best)} m · ${seconds}s`, true);
        }, 250);
      });

      const samples = walk.sampling || [];
      walk.sampling = null;
      setCornerButton('', false);
      renderWalkCard();
      if (outcome === 'cancelled' || !walk.active) return;

      if (outcome === 'good') {
        saveWalkCorner(averageWalkFixes(samples.filter(f => f.acc <= WALK_CORNER_TARGET_M)));
        return;
      }

      // Timed out: offer the best it reached, if it is usable at all.
      const usable = samples.filter(f => f.acc <= WALK_CORNER_MAX_ACCURACY_M);
      if (!usable.length) {
        AppActions.notify(samples.length
          ? `The GPS stayed weaker than ±${WALK_CORNER_MAX_ACCURACY_M} m here. Step into the open and try again.`
          : 'No GPS position came in. Check that location is on, then try again.', 'error');
        return;
      }
      const bestAcc = Math.min(...usable.map(f => f.acc));
      const keep = averageWalkFixes(usable.filter(f => f.acc <= bestAcc + 3));
      const confirmed = await AppActions.confirm({
        title: `Use this corner at ±${Math.round(keep.acc)} m?`,
        message: `The GPS did not get within ±${WALK_CORNER_TARGET_M} m in ${WALK_CORNER_MAX_MS / 1000} seconds. Use the best position it reached, or cancel and try again from a more open spot.`,
        confirmLabel: 'Use it',
      });
      if (confirmed && walk.active) saveWalkCorner(keep);
    }

    function addWalkPhoto(file) {
      const fix = walk.fix;
      if (!fix || fix.acc > WALK_CORNER_MAX_ACCURACY_M || Date.now() - fix.time > 30000) {
        AppActions.notify('No good GPS position for this photo yet. Wait for the signal, then take it again.', 'error');
        return;
      }
      if (!/^image\//.test(file.type)) {
        AppActions.notify('Only pictures can be added.', 'error');
        return;
      }
      walk.photos.push({ file, lat: fix.lat, lng: fix.lng, url: URL.createObjectURL(file) });
      renderWalk();
    }

    function finishWalk() {
      // Drop points within 2 m of the one before (GPS noise while standing).
      const coords = [];
      walk.points.forEach(point => {
        const last = coords[coords.length - 1];
        if (!last || L.latLng(last).distanceTo([point.lat, point.lng]) >= 2) coords.push([point.lat, point.lng]);
      });
      if (coords.length < 3) {
        AppActions.notify('Walk at least three points apart before finishing.', 'error');
        return;
      }
      const room = MAX_FEATURES_PER_DELINEATION - drawnFeatures.filter(f => !f.delineation_id).length;
      if (room <= 0) {
        AppActions.notify(`A delineation can hold up to ${MAX_FEATURES_PER_DELINEATION} areas. Save or remove your unsaved shapes first.`, 'error');
        return;
      }
      coords.push([...coords[0]]);
      const accuracies = walk.points.map(p => p.acc).filter(Number.isFinite).sort((a, b) => a - b);
      const typical = accuracies.length ? accuracies[Math.floor(accuracies.length / 2)] : null;
      const corners = walk.points.filter(p => p.corner).length;
      const day = new Date(walk.startedAt).toLocaleDateString(undefined, { dateStyle: 'medium' });
      const feature = {
        type: 'area',
        coords,
        label: 'Walked boundary',
        notes: `Boundary walked with GPS on ${day}: ${coords.length - 1} points`
          + (corners ? ` (${corners} marked ${corners === 1 ? 'corner' : 'corners'})` : '')
          + (typical ? `, typical accuracy ±${typical} m.` : '.'),
        source: 'gps',
        walk_id: walk.walkId,
      };
      if (!isValidMapFeature(feature)) {
        AppActions.notify('The walked shape could not be used. Try walking it again.', 'error');
        return;
      }
      if (walk.photos.length) {
        walkPhotosById.set(walk.walkId, walk.photos.map(({ file, lat, lng }) => ({ file, lat, lng })));
      }
      walk.photos.forEach(photo => URL.revokeObjectURL(photo.url));
      const photoCount = walk.photos.length;
      walk.photos = []; // the files are kept in walkPhotosById until the save
      closeWalk();

      drawingMode = null;
      updateDrawingCursor();
      document.querySelectorAll('.draw-btn').forEach(btn => btn.classList.remove('active'));
      drawnFeatures.push(feature);
      saveDrawingStateToHistory();
      selectDrawnFeature(drawnFeatures.length - 1, { fly: false });
      redrawFeatures();
      updateSaveButtonState();
      mainMap.flyToBounds(L.latLngBounds(coords), { padding: [50, 50], maxZoom: 19, duration: 0.8 });
      AppActions.notify('Boundary added. Check it against the imagery (Edit to fix any corner), pick the genus, then save.'
        + (photoCount ? ` Your ${photoCount === 1 ? 'photo is' : `${photoCount} photos are`} added when you save.` : ''), 'success');
    }

    /**
     * After a delineation is saved: uploads the photos taken while walking its areas, each with the phone's
     * position (kept when the photo has its own GPS). Returns how many failed.
     */
    async function uploadWalkPhotos(features, delineationId) {
      const jobs = [];
      features.forEach(feature => {
        const photos = feature.walk_id ? walkPhotosById.get(feature.walk_id) : null;
        if (!photos?.length) return;
        walkPhotosById.delete(feature.walk_id);
        jobs.push(...photos);
      });
      if (!jobs.length) return 0;
      let failed = 0;
      for (const job of jobs) {
        const form = new FormData();
        form.append('photo', job.file);
        form.append('latitude', String(job.lat));
        form.append('longitude', String(job.lng));
        try {
          const response = await fetch(`${fieldPhotoBaseUrl}/${encodeURIComponent(delineationId)}/photos`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: form,
          });
          if (!response.ok) failed++;
        } catch (e) {
          failed++;
        }
      }
      if (failed) {
        AppActions.notify(`${failed} of ${jobs.length} walk photos could not be uploaded. Add them again under Field photos.`, 'error');
      }
      return failed;
    }

    if (walkEls.card && walkEls.startBtn) {
      walkEls.startBtn.addEventListener('click', () => {
        if (walk.active) return;
        openWalk();
      });
      walkEls.corner.addEventListener('click', markWalkCorner);
      walkEls.photo.addEventListener('click', () => walkEls.photoInput.click());
      walkEls.photoInput.addEventListener('change', () => {
        const file = walkEls.photoInput.files?.[0];
        walkEls.photoInput.value = '';
        if (file) addWalkPhoto(file);
      });
      walkEls.accuracyLimit?.addEventListener('change', () => {
        const value = Number(walkEls.accuracyLimit.value);
        walk.maxAccuracy = WALK_ACCURACY_CHOICES.includes(value) ? value : WALK_DEFAULT_ACCURACY_M;
        try { localStorage.setItem(WALK_ACCURACY_KEY, String(walk.maxAccuracy)); } catch (e) { /* unavailable */ }
        saveWalkToStorage();
        renderWalkCard();
      });
      walkEls.auto.addEventListener('change', () => {
        saveWalkToStorage();
        renderWalkCard();
      });
      walkEls.begin.addEventListener('click', () => {
        walk.started = true;
        walk.paused = false;
        startWalkWatch(); // in case the GPS stopped (e.g. location access was refused, then allowed)
        // The first point is where they stand (the steadied position), when the GPS is good enough.
        const fix = walk.fix;
        const here = walk.shown;
        if (walkEls.auto.checked && fix && here && fix.acc <= walk.maxAccuracy && Date.now() - fix.time < 5000) {
          addWalkPoint({ lat: here.lat, lng: here.lng, acc: Math.round(fix.acc), corner: false });
        }
        renderWalk();
        walkEls.corner.focus();
      });
      walkEls.pause.addEventListener('click', () => {
        walk.paused = !walk.paused;
        if (!walk.paused) startWalkWatch();
        renderWalk();
      });
      walkEls.undo.addEventListener('click', () => {
        walk.points.pop();
        saveWalkToStorage();
        renderWalk();
      });
      walkEls.finish.addEventListener('click', finishWalk);
      // Stop: ends the recording (GPS off, any corner being marked is cancelled) and asks what to do with the walk.
      walkEls.stop.addEventListener('click', () => {
        if (walk.sampling) walk.cornerCancelled = true;
        walk.stopped = true;
        walk.paused = false;
        stopWalkWatch();
        walk.fix = null;
        walk.recent = [];
        walk.track = [];
        walk.movingRun = 0;
        walk.shown = null;
        walk.moving = null;
        saveWalkToStorage();
        renderWalk();
        walkEls.finish.focus();
      });
      walkEls.resume.addEventListener('click', () => {
        walk.stopped = false;
        walk.paused = false;
        startWalkWatch();
        renderWalk();
      });
      const discardWalk = async () => {
        if (walk.points.length || walk.photos.length) {
          const confirmed = await AppActions.confirm({
            title: 'Discard this walk?',
            message: `The ${walk.points.length} points${walk.photos.length ? ` and ${walk.photos.length} photos` : ''} you recorded are removed.`,
            confirmLabel: 'Discard',
            tone: 'danger',
          });
          if (!confirmed) return;
        }
        closeWalk();
      };
      walkEls.close.addEventListener('click', discardWalk);
      walkEls.discard.addEventListener('click', discardWalk);

      // A walk that was going when the page closed comes back, stopped, so the walker picks up where they were.
      try {
        const saved = JSON.parse(localStorage.getItem(WALK_STORAGE_KEY) || 'null');
        if (saved && Array.isArray(saved.points) && saved.points.length) {
          setTimeout(() => {
            if (openWalk(saved)) {
              AppActions.notify(`Your walk is back (${saved.points.length} points). Continue walking, or use it as the boundary.`);
            }
          }, 0);
        }
      } catch (e) { /* unreadable: ignore */ }
    }

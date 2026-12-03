{{-- "Walk boundary" on the Delineate page: the card over the map while someone walks around a mangrove stand with
     their phone. Auto-trace adds a point every few metres while the GPS is within the chosen limit; "Mark corner"
     waits until the GPS is within ±5 m and drops the averaged point where they stand;
     "Photo here" keeps a field photo with the phone's position (uploaded after the delineation is saved).
     The code is boundary-walk-scripts (inside workspace-scripts). --}}
<style>
  .walk-card {
    position: absolute;
    left: 50%;
    bottom: 34px;
    z-index: 1000;
    transform: translateX(-50%);
    width: min(440px, calc(100% - 24px));
    padding: 12px 14px 14px;
    border: 1px solid var(--bd-e0e8e0, #e0e8e0);
    border-radius: 14px;
    background: var(--bg-ffffff, #ffffff);
    color: var(--fg-1a2e1a, #1a2e1a);
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.28);
    font-size: 12.5px;
  }

  .walk-card[hidden],
  .walk-card [hidden] {
    display: none !important;
  }

  .walk-head {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
  }

  .walk-title {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: 14px;
    font-weight: 800;
  }

  .walk-title i {
    color: var(--fg-1e9e62, #1e9e62);
  }

  .walk-state {
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    background: var(--bg-f5f7f6, #f5f7f6);
    color: var(--fg-4a6a55, #4a6a55);
  }

  .walk-state.is-recording {
    background: var(--bg-fdf0ee, #fdf0ee);
    color: var(--fg-d04030, #d04030);
  }

  .walk-state.is-recording::before {
    content: '';
    display: inline-block;
    width: 7px;
    height: 7px;
    margin-right: 5px;
    border-radius: 50%;
    background: #d04030;
    animation: walkBlink 1.2s ease-in-out infinite;
  }

  .walk-state.is-still {
    background: var(--bg-fff4e0, #fff4e0);
    color: var(--fg-b45309, #b45309);
  }

  .walk-state.is-still::before {
    content: '';
    display: inline-block;
    width: 7px;
    height: 7px;
    margin-right: 5px;
    border-radius: 2px;
    background: #b45309;
  }

  @keyframes walkBlink {
    50% { opacity: 0.25; }
  }

  .walk-close {
    margin-left: auto;
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--fg-4a6a55, #4a6a55);
    font-size: 16px;
    cursor: pointer;
  }

  .walk-close:hover {
    background: var(--bg-f5f7f6, #f5f7f6);
  }

  .walk-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 6px;
    margin-bottom: 10px;
  }

  .walk-stat {
    padding: 6px 8px;
    border-radius: 8px;
    background: var(--bg-f5f7f6, #f5f7f6);
    min-width: 0;
  }

  .walk-stat span {
    display: block;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .3px;
    color: var(--fg-6a8a6a, #6a8a6a);
  }

  .walk-stat strong {
    display: block;
    font-size: 14px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .walk-stat strong.is-good { color: var(--fg-16a34a, #16a34a); }
  .walk-stat strong.is-fair { color: var(--fg-b45309, #b45309); }
  .walk-stat strong.is-poor { color: var(--fg-d04030, #d04030); }

  .walk-auto {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-bottom: 10px;
    cursor: pointer;
  }

  .walk-auto input {
    margin-top: 2px;
    accent-color: #1e9e62;
  }

  .walk-auto small {
    display: block;
    color: var(--fg-6a8a6a, #6a8a6a);
  }

  .walk-limit {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 8px;
    margin: -2px 0 10px 24px;
    font-size: 11.5px;
    color: var(--fg-4a6a55, #4a6a55);
  }

  .walk-limit select {
    padding: 4px 8px;
    border: 1px solid var(--bd-d4dfd4, #d4dfd4);
    border-radius: 8px;
    background: var(--bg-f8faf7, #f8faf7);
    color: var(--fg-182918, #182918);
    font: inherit;
    font-weight: 700;
  }

  .walk-card .walk-corner.is-sampling {
    background: var(--bg-fff4e0, #fff4e0);
    border-color: var(--bd-f0c98a, #f0c98a);
    color: var(--fg-b45309, #b45309);
  }

  .walk-card .walk-start {
    width: 100%;
    padding: 12px;
    font-size: 14px;
    font-weight: 800;
  }

  .walk-card .walk-stop,
  .walk-card .walk-discard {
    background: var(--bg-fdf0ee, #fdf0ee);
    border: 1px solid var(--bd-e8b8b0, #e8b8b0);
    color: var(--fg-d04030, #d04030);
    font-weight: 700;
  }

  .walk-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
  }

  .walk-actions-secondary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
    margin-top: 6px;
  }

  .walk-card .btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin: 0;
    padding: 9px 10px;
    font-size: 12.5px;
    white-space: nowrap;
  }

  .walk-card .walk-corner {
    font-weight: 800;
  }

  .walk-note {
    margin: 8px 0 0;
    font-size: 11.5px;
    line-height: 1.45;
    color: var(--fg-6a8a6a, #6a8a6a);
  }

  .walk-note.is-warning {
    color: var(--fg-b45309, #b45309);
  }

  .walk-photos {
    display: flex;
    gap: 5px;
    margin-top: 8px;
    overflow-x: auto;
  }

  .walk-photos img {
    flex: none;
    width: 40px;
    height: 40px;
    border-radius: 6px;
    object-fit: cover;
    border: 1px solid var(--bd-e0e8e0, #e0e8e0);
  }

  /* Map marks (Leaflet divIcon) */
  .walk-photo-mark {
    display: grid;
    place-items: center;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: #1a73e8;
    color: #ffffff;
    font-size: 11px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.4);
  }

  @media (max-width: 720px) {
    .walk-card {
      bottom: 12px;
      width: calc(100% - 16px);
      padding: 10px 12px 12px;
    }

    .walk-stats {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
</style>

<section class="walk-card" id="walkCard" aria-labelledby="walkTitle" hidden>
  <div class="walk-head">
    <div class="walk-title" id="walkTitle"><i class="bi bi-person-walking" aria-hidden="true"></i> Walk the boundary</div>
    <span class="walk-state" id="walkState" role="status" aria-live="polite">Waiting for GPS...</span>
    <button type="button" class="walk-close" id="walkCloseBtn" aria-label="Stop and discard the walk" title="Stop and discard"><i class="bi bi-x-lg"></i></button>
  </div>
  <div class="walk-stats">
    <div class="walk-stat"><span>GPS accuracy</span><strong id="walkAccuracy">-</strong></div>
    <div class="walk-stat"><span>Points</span><strong id="walkPoints">0</strong></div>
    <div class="walk-stat"><span>Walked</span><strong id="walkDistance">0 m</strong></div>
    <div class="walk-stat"><span>Area</span><strong id="walkArea">-</strong></div>
  </div>
  <label class="walk-auto">
    <input type="checkbox" id="walkAutoTrace" checked>
    <span><strong>Trace as I walk</strong><small>Adds a point every few metres while the GPS is within the limit below. Turn it off to mark only the corners.</small></span>
  </label>
  <label class="walk-limit" for="walkAccuracyLimit">
    <span>Only record points when the GPS is within</span>
    <select id="walkAccuracyLimit">
      <option value="5">±5 m (strict, may wait)</option>
      <option value="10" selected>±10 m (recommended)</option>
      <option value="20">±20 m (under heavy canopy)</option>
    </select>
  </label>
  {{-- Nothing is recorded until Start: the card first only shows the GPS accuracy, so the walker can wait for a
       good signal and stand at the first corner. --}}
  <button type="button" class="btn btn-g walk-start" id="walkStartBtn"><i class="bi bi-play-fill"></i> Start walking</button>
  <div id="walkControls" hidden>
  <div class="walk-actions">
    <button type="button" class="btn btn-g walk-corner" id="walkCornerBtn"><i class="bi bi-geo-alt-fill"></i> Mark corner here</button>
    <button type="button" class="btn panel-btn" id="walkPhotoBtn"><i class="bi bi-camera"></i> Photo here</button>
  </div>
  <input type="file" id="walkPhotoInput" accept="image/*" capture="environment" hidden>
  <div class="walk-actions-secondary">
    <button type="button" class="btn panel-btn" id="walkPauseBtn"><i class="bi bi-pause-fill"></i> <span>Pause</span></button>
    <button type="button" class="btn panel-btn" id="walkUndoBtn" disabled><i class="bi bi-arrow-counterclockwise"></i> Undo point</button>
    <button type="button" class="btn walk-stop" id="walkStopBtn"><i class="bi bi-stop-fill"></i> Stop</button>
  </div>
  </div>
  {{-- After Stop: the GPS is off; use the walked shape, go on walking, or throw it away. --}}
  <div id="walkStopped" hidden>
    <button type="button" class="btn btn-g walk-start" id="walkFinishBtn" disabled><i class="bi bi-check2-circle"></i> Use this boundary</button>
    <div class="walk-actions" style="margin-top:6px;">
      <button type="button" class="btn panel-btn" id="walkContinueBtn"><i class="bi bi-play-fill"></i> Continue walking</button>
      <button type="button" class="btn walk-discard" id="walkDiscardBtn"><i class="bi bi-trash"></i> Discard</button>
    </div>
  </div>
  <div class="walk-photos" id="walkPhotos" hidden></div>
  <p class="walk-note" id="walkNote">Keep this page open with the screen on while you walk. Press Stop when you are back where you started.</p>
</section>

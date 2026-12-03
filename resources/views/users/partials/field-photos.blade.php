{{-- Field photos of a delineation: the panel section's styles, the map pins and the photo viewer.
     The section itself is in workspace-map (#fieldPhotos); the code is field-photos-scripts (inside workspace-scripts). --}}
<style>
  .field-photos {
    margin: 4px 0 8px;
    padding: 10px;
    border: 1px solid var(--bd-dfe9e1, #dfe9e1);
    border-radius: 10px;
    background: var(--bg-ffffff, #ffffff);
  }

  .field-photos[hidden],
  .field-photos [hidden] {
    display: none !important;
  }

  .field-photos-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
  }

  .field-photos-count {
    font-size: 11px;
    font-weight: 700;
    color: var(--fg-6a8c79, #6a8c79);
  }

  .field-photos-empty,
  .field-photos-help,
  .field-photos-status {
    margin: 0 0 8px;
    font-size: 11.5px;
    line-height: 1.45;
    color: var(--fg-6a8c79, #6a8c79);
  }

  .field-photos-help {
    margin: 6px 2px 0;
  }

  .field-photos-status.is-error {
    color: var(--fg-d04030, #d04030);
  }

  .field-photos-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(72px, 1fr));
    gap: 6px;
  }

  .field-photos-grid:not(:empty) {
    margin-bottom: 8px;
  }

  .field-photo-thumb {
    position: relative;
    aspect-ratio: 1;
    padding: 0;
    border: 1px solid var(--bd-e0e8e0, #e0e8e0);
    border-radius: 8px;
    overflow: hidden;
    background: var(--bg-edf7f2, #edf7f2);
    cursor: pointer;
  }

  .field-photo-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }

  .field-photo-thumb:focus-visible {
    outline: 2px solid #1e9e62;
    outline-offset: 2px;
  }

  .field-photo-thumb.is-uploading {
    display: grid;
    place-items: center;
    cursor: default;
    color: var(--fg-1e9e62, #1e9e62);
    font-size: 18px;
  }

  .field-photo-spin {
    display: inline-block;
    animation: fieldPhotoSpin 0.9s linear infinite;
  }

  @keyframes fieldPhotoSpin {
    to { transform: rotate(360deg); }
  }

  /* Location badge in the corner: pinned, outside the area, or no location yet. */
  .field-photo-badge {
    position: absolute;
    right: 3px;
    bottom: 3px;
    display: grid;
    place-items: center;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    font-size: 11px;
    background: var(--bg-ffffff, #ffffff);
    color: var(--fg-1e9e62, #1e9e62);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.3);
  }

  .field-photo-badge.is-outside {
    background: var(--bg-fff4e0, #fff4e0);
    color: var(--fg-b45309, #b45309);
  }

  .field-photo-badge.is-missing {
    background: var(--bg-f5f7f6, #f5f7f6);
    color: var(--fg-6a8a6a, #6a8a6a);
  }

  .field-photos-add {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    width: 100%;
    margin: 0;
    cursor: pointer;
  }

  .field-photos-add input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    pointer-events: none;
  }

  .field-photos-add:focus-within {
    outline: 2px solid #1e9e62;
    outline-offset: 2px;
  }

  .field-photos-add.is-busy {
    pointer-events: none;
    opacity: 0.6;
  }

  /* Map pins (Leaflet divIcon). */
  .field-photo-pin {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border-radius: 50% 50% 50% 0;
    transform: rotate(-45deg);
    background: #1e9e62;
    border: 2px solid rgba(var(--bd-ffffff-rgb, 255, 255, 255), 0.95);
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.35);
    cursor: pointer;
  }

  .field-photo-pin i {
    transform: rotate(45deg);
    color: #ffffff;
    font-size: 13px;
  }

  .field-photo-pin.is-outside {
    background: #d97706;
  }

  .field-photo-pin.is-active {
    background: #1a73e8;
  }

  /* Placing a photo on the map: crosshair and a banner over the map. */
  .field-photo-placing .leaflet-container {
    cursor: crosshair !important;
  }

  .field-photo-place-banner {
    position: absolute;
    top: 12px;
    left: 50%;
    z-index: 1200;
    transform: translateX(-50%);
    display: flex;
    align-items: center;
    gap: 10px;
    max-width: calc(100% - 24px);
    padding: 8px 10px 8px 14px;
    border-radius: 999px;
    background: #1a2e1a;
    color: #ffffff;
    font-size: 12.5px;
    font-weight: 600;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.3);
  }

  .field-photo-place-banner button {
    flex: none;
    padding: 4px 10px;
    border: 0;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.18);
    color: #ffffff;
    font: inherit;
    font-size: 12px;
    cursor: pointer;
  }

  /* Viewer: one photo large, with its details and actions. */
  .field-photo-viewer {
    position: fixed;
    inset: 0;
    z-index: 10040;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(10, 20, 14, 0.86);
  }

  .field-photo-viewer[hidden] {
    display: none;
  }

  .field-photo-dialog {
    position: relative;
    display: flex;
    flex-direction: column;
    width: min(980px, 100%);
    max-height: 100%;
    border-radius: 14px;
    overflow: hidden;
    background: var(--bg-ffffff, #ffffff);
    color: var(--fg-1a2e1a, #1a2e1a);
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
  }

  .field-photo-stage {
    position: relative;
    flex: 1 1 auto;
    min-height: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #0e1a12;
  }

  .field-photo-stage img {
    display: block;
    max-width: 100%;
    max-height: 64vh;
    object-fit: contain;
  }

  .field-photo-nav,
  .field-photo-close {
    position: absolute;
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border: 0;
    border-radius: 50%;
    background: rgba(0, 0, 0, 0.5);
    color: #ffffff;
    font-size: 18px;
    cursor: pointer;
  }

  .field-photo-nav {
    top: 50%;
    transform: translateY(-50%);
  }

  .field-photo-nav[data-step="-1"] {
    left: 10px;
  }

  .field-photo-nav[data-step="1"] {
    right: 10px;
  }

  .field-photo-close {
    top: 10px;
    right: 10px;
    z-index: 1;
  }

  .field-photo-info {
    flex: none;
    padding: 14px 16px 16px;
    overflow-y: auto;
  }

  .field-photo-caption {
    margin: 0 0 6px;
    font-size: 14px;
    font-weight: 700;
    overflow-wrap: anywhere;
    white-space: pre-line;
  }

  .field-photo-caption.is-empty {
    font-weight: 500;
    font-style: italic;
    color: var(--fg-6a8a6a, #6a8a6a);
  }

  .field-photo-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 14px;
    margin: 0 0 10px;
    font-size: 12px;
    color: var(--fg-4a6a55, #4a6a55);
  }

  .field-photo-meta .is-outside {
    color: var(--fg-b45309, #b45309);
    font-weight: 700;
  }

  .field-photo-caption-form {
    display: flex;
    gap: 6px;
    margin-bottom: 10px;
  }

  .field-photo-caption-form textarea {
    flex: 1;
    min-height: 40px;
    padding: 8px 10px;
    border: 1px solid var(--bd-d4dfd4, #d4dfd4);
    border-radius: 8px;
    background: var(--bg-f8faf7, #f8faf7);
    color: var(--fg-182918, #182918);
    font: inherit;
    font-size: 13px;
    resize: vertical;
  }

  .field-photo-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
  }

  .field-photo-actions .btn {
    margin: 0;
    padding: 7px 12px;
    font-size: 12.5px;
  }

  .field-photo-actions .field-photo-delete {
    margin-left: auto;
    background: var(--bg-fdf0ee, #fdf0ee);
    color: var(--fg-d04030, #d04030);
    border-color: var(--bd-e8b8b0, #e8b8b0);
  }

  @media (max-width: 720px) {
    .field-photo-viewer {
      padding: 0;
    }

    .field-photo-dialog {
      height: 100%;
      border-radius: 0;
    }

    .field-photo-stage img {
      max-height: 100%;
    }

    .field-photo-actions .field-photo-delete {
      margin-left: 0;
    }
  }
</style>

<div class="field-photo-viewer" id="fieldPhotoViewer" role="dialog" aria-modal="true" aria-labelledby="fieldPhotoCaption" hidden>
  <div class="field-photo-dialog">
    <div class="field-photo-stage">
      <img id="fieldPhotoImage" alt="">
      <button type="button" class="field-photo-close" id="fieldPhotoClose" aria-label="Close"><i class="bi bi-x-lg"></i></button>
      <button type="button" class="field-photo-nav" data-step="-1" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
      <button type="button" class="field-photo-nav" data-step="1" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
    </div>
    <div class="field-photo-info">
      <p class="field-photo-caption" id="fieldPhotoCaption"></p>
      <form class="field-photo-caption-form" id="fieldPhotoCaptionForm" hidden>
        <textarea id="fieldPhotoCaptionInput" maxlength="500" rows="2" aria-label="Caption" placeholder="What does the photo show? e.g. Young Rhizophora planted along the creek"></textarea>
        <button type="submit" class="btn btn-g">Save</button>
      </form>
      <div class="field-photo-meta" id="fieldPhotoMeta"></div>
      <div class="field-photo-actions">
        <button type="button" class="btn panel-btn" id="fieldPhotoShowOnMap"><i class="bi bi-geo-alt"></i> Show on map</button>
        <button type="button" class="btn panel-btn" id="fieldPhotoPlace"><i class="bi bi-pin-map"></i> <span>Place on map</span></button>
        <button type="button" class="btn panel-btn" id="fieldPhotoHere" title="For a photo you just took: uses this device's location"><i class="bi bi-crosshair"></i> Use where I am now</button>
        <button type="button" class="btn panel-btn" id="fieldPhotoEditCaption"><i class="bi bi-pencil"></i> <span>Add caption</span></button>
        <button type="button" class="btn panel-btn field-photo-delete" id="fieldPhotoDelete"><i class="bi bi-trash"></i> Delete</button>
      </div>
    </div>
  </div>
</div>

{{--
  "More genera" for the genus pickers (Delineate / map panel, drone review editor, Planting Recommendation).
  The main genera are always shown; the rest (MangroveGenera::INFO 'more') carry class "is-more" and stay hidden
  until the toggle is clicked, except any that is selected (class "active" or aria-pressed="true", on the item or
  inside it), so a chosen or AI-suggested genus never disappears. Usage, after the picker's items, inside the
  [data-genus-picker] container: @include('partials.genus-more', ['count' => N])
--}}
@if (($count ?? 0) > 0)
    <button type="button" class="genus-more-toggle" data-genus-more-toggle aria-expanded="false" data-more-count="{{ $count }}">
        <i class="bi bi-chevron-down" aria-hidden="true"></i> <span>More genera ({{ $count }})</span>
    </button>
@endif
@once
    <style>
        [data-genus-picker]:not(.show-more) .is-more:not(.active):not([aria-pressed="true"]):not(:has(.active, [aria-pressed="true"])) {
            display: none !important;
        }

        /* Two columns of genus pills (Delineate / map panel, drone review editor): each pill fills its cell and a
           long name ("Camptostemon (Gapas-gapas)") wraps inside it; the "More genera" toggle gets its own row. */
        .genus-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px;
            align-items: stretch;
        }

        .genus-grid > .genus-pick {
            display: flex;
            align-items: center;
            gap: 2px;
            min-width: 0;
        }

        /* Plain text flow inside the pill, so it wraps between words ("Rhizophora" / "(Bakawan)"), never mid-word. */
        .genus-grid > .genus-pick > :first-child {
            display: block;
            flex: 1 1 auto;
            min-width: 0;
            height: 100%;
            box-sizing: border-box;
            text-align: left;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.3;
            border-radius: 14px;
        }

        .genus-grid > .genus-pick > :first-child > * {
            display: inline;
        }

        /* No "+" on unselected pills (the fill shows what is selected; selected ones keep their check), so the
           longest name ("Camptostemon") fits a phone-width column. */
        .genus-grid > .genus-pick > :first-child > .bi-plus {
            display: none;
        }

        /* Genus on the first line, the local name always on its own line under it. */
        .genus-grid > .genus-pick > :first-child > :is(.genus-local-name, small) {
            display: block;
            margin-top: 2px;
            font-size: 10.5px;
            line-height: 1.25;
            white-space: normal;
        }

        /* Room inside the pill, so the text sits clear of the rounded edge. */
        .genus-grid > .genus-pick > :first-child {
            position: relative;
            padding: 7px 6px 7px 10px;
        }

        /* Selected: the check sits in its own space on the left, so the genus and its local name start at the
           same point (rather than the local name sitting under the check). */
        .genus-grid > .genus-pick > :first-child:is(.active, [aria-pressed="true"]) {
            padding-left: 26px;
        }

        .genus-grid > .genus-pick > :first-child > .bi-check2 {
            position: absolute;
            left: 9px;
            top: 8px;
            font-size: 12px;
            line-height: 1.3;
        }

        .genus-grid > .genus-pick > .genus-info-btn {
            flex: none;
        }

        .genus-grid > .genus-more-toggle {
            grid-column: 1 / -1;
            justify-self: start;
        }

        .genus-more-toggle {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border: 1px dashed var(--bd-b8c9bc, #b8c9bc);
            border-radius: 999px;
            background: transparent;
            color: var(--fg-2f5a46, #2f5a46);
            font: inherit;
            font-size: 11.5px;
            font-weight: 700;
            cursor: pointer;
        }

        .genus-more-toggle:hover,
        .genus-more-toggle:focus-visible {
            border-color: #1e9e62;
            color: var(--fg-1e9e62, #1e9e62);
        }

        .genus-more-toggle[aria-expanded="true"] .bi {
            transform: rotate(180deg);
        }
    </style>
    <script>
        document.addEventListener('click', event => {
            const toggle = event.target.closest('[data-genus-more-toggle]');
            if (!toggle) return;
            const picker = toggle.closest('[data-genus-picker]');
            if (!picker) return;
            const open = picker.classList.toggle('show-more');
            toggle.setAttribute('aria-expanded', String(open));
            toggle.querySelector('span').textContent = open ? 'Fewer genera' : `More genera (${toggle.dataset.moreCount})`;
        });
    </script>
@endonce

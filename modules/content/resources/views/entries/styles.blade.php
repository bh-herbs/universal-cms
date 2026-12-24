@once
    <style>
        .entry-fields { margin: 24px 0; }
        .entry-field { padding: 12px 0; border-top: 1px solid color-mix(in srgb, currentColor 16%, transparent); }
        .entry-field dt { margin-bottom: 2px; font-size: .9em; opacity: .75; }
        .entry-field dd { margin: 0; overflow-wrap: anywhere; }
        .entry-field dd > :first-child { margin-top: 0; }
        .entry-field dd > :last-child { margin-bottom: 0; }
        .entry-images { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(220px, 100%), 1fr)); gap: 12px; }
        .entry-field-image .entry-images { display: block; }
        .entry-images img { display: block; width: 100%; height: auto; border-radius: 6px; }
        .entry-field-image .entry-images img { width: auto; max-width: 100%; }
        .entry-rows { margin: 0; padding: 0; list-style: none; }
        .entry-rows li + li { margin-top: 12px; padding-top: 12px; border-top: 1px dashed color-mix(in srgb, currentColor 24%, transparent); }
        .entry-rows dl { margin: 0; }
        .entry-rows dl > div { margin-bottom: 4px; }
        @media (min-width: 640px) {
            .entry-field { display: grid; grid-template-columns: minmax(140px, 1fr) 3fr; gap: 4px 24px; }
            .entry-field-html, .entry-field-images, .entry-field-image { display: block; }
        }
    </style>
@endonce

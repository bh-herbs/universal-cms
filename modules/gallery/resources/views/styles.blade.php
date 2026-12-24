@once
{{-- :where() не добавляет вес селектору, поэтому любое правило темы сильнее. --}}
<style>
:where(.gallery, .gallery-albums) { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr)); gap: 16px; margin: 1.5em 0; padding: 0; list-style: none; }
:where(.gallery figure) { margin: 0; }
:where(.gallery a, .gallery-cover) { display: block; overflow: hidden; border-radius: var(--radius, 8px); background: rgb(128 128 128 / .15); }
:where(.gallery-cover) { aspect-ratio: 4 / 3; margin-bottom: 8px; }
:where(.gallery img, .gallery-cover img) { display: block; width: 100%; height: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 0; }
:where(.gallery figcaption) { margin-top: 6px; font-size: .9em; line-height: 1.4; }
:where(.gallery-lightbox) { width: 100vw; height: 100dvh; max-width: none; max-height: none; margin: 0; padding: 0; border: 0; background: rgb(0 0 0 / .92); color: #fff; overflow: hidden; }
:where(.gallery-lightbox[open]) { display: grid; grid-template: 56px minmax(0, 1fr) auto / 64px minmax(0, 1fr) 64px; }
:where(.gallery-lightbox img) { grid-area: 1 / 1 / 3 / 4; place-self: center; max-width: 100%; max-height: 100dvh; border-radius: 0; object-fit: contain; }
:where(.gallery-lightbox p) { grid-area: 3 / 1 / 4 / 4; margin: 0; padding: 12px 20px; text-align: center; background: rgb(0 0 0 / .6); }
:where(.gallery-lightbox p:empty) { display: none; }
:where(.gallery-lightbox button) { z-index: 1; display: grid; place-items: center; width: 48px; height: 48px; padding: 0; border: 0; border-radius: 50%; background: rgb(0 0 0 / .6); color: #fff; cursor: pointer; place-self: center; }
:where(.gallery-lightbox button:focus-visible) { outline: 3px solid #fff; outline-offset: 2px; }
:where(.gallery-lightbox [data-close]) { grid-area: 1 / 3; }
:where(.gallery-lightbox [data-previous]) { grid-area: 2 / 1; }
:where(.gallery-lightbox [data-next]) { grid-area: 2 / 3; }
:where(.gallery-lightbox svg) { width: 24px; height: 24px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
</style>
@endonce

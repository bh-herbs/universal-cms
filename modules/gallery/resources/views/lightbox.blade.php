@once
<script>
(() => {
    if (!window.HTMLDialogElement) return;
    const icons = { close: 'M6 6l12 12M18 6 6 18', previous: 'M15 5l-7 7 7 7', next: 'M9 5l7 7-7 7' };
    let dialog, image, caption, links = [], index = 0, touch = null;

    const build = () => {
        dialog = document.createElement('dialog');
        dialog.className = 'gallery-lightbox';
        image = dialog.appendChild(document.createElement('img'));
        for (const name in icons) {
            const button = dialog.appendChild(document.createElement('button'));
            button.type = 'button';
            button.setAttribute('data-' + name, '');
            button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + icons[name] + '"/></svg>';
            button.addEventListener('click', () => name === 'close' ? dialog.close() : move(name === 'next' ? 1 : -1));
        }
        caption = dialog.appendChild(document.createElement('p'));
        caption.setAttribute('aria-live', 'polite');
        dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
        dialog.addEventListener('close', () => { image.removeAttribute('src'); links[index]?.focus(); });
        dialog.addEventListener('keydown', event => {
            const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
            if (step) { event.preventDefault(); move(step); }
        });
        dialog.addEventListener('touchstart', event => { touch = event.touches.length === 1 ? event.touches[0].clientX : null; }, { passive: true });
        dialog.addEventListener('touchend', event => {
            const distance = touch === null ? 0 : event.changedTouches[0].clientX - touch;
            if (Math.abs(distance) > 50) move(distance < 0 ? 1 : -1);
            touch = null;
        });
        document.body.append(dialog);
    };

    const show = () => {
        const link = links[index], small = link.querySelector('img');
        image.src = link.href;
        image.alt = small.alt;
        caption.textContent = link.closest('figure').querySelector('figcaption')?.textContent ?? '';
    };

    const move = step => { index = (index + step + links.length) % links.length; show(); };

    document.addEventListener('click', event => {
        const link = event.target.closest('[data-gallery] a');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button) return;
        event.preventDefault();
        if (!dialog) build();
        const gallery = link.closest('[data-gallery]');
        links = [...gallery.querySelectorAll('a')];
        index = links.indexOf(link);
        dialog.setAttribute('aria-label', gallery.dataset.label);
        for (const name in icons) {
            const button = dialog.querySelector('[data-' + name + ']');
            button.setAttribute('aria-label', gallery.dataset[name]);
            button.hidden = name !== 'close' && links.length < 2;
        }
        show();
        dialog.showModal();
    });
})();
</script>
@endonce

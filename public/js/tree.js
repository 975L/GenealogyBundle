// The tree around a person, wider than the page: scrolled once so that the person stands in the middle, then dragged with the pointer pressed on its background as well as with the scrollbar
document.querySelectorAll('.genealogy-chart__scroll').forEach((scroll) => {
    const root = scroll.querySelector('.genealogy-chart__person--root rect');
    if (null !== root) {
        const box = root.getBoundingClientRect();
        const frame = scroll.getBoundingClientRect();
        scroll.scrollLeft += box.left + box.width / 2 - (frame.left + scroll.clientWidth / 2);
    }

    // A press on a person still opens their tree: only the background drags, and a move of a few pixels at least, so that a click stays a click
    let start = null;
    scroll.addEventListener('pointerdown', (event) => {
        if ('mouse' !== event.pointerType || 0 !== event.button || null !== event.target.closest('a')) {
            return;
        }
        start = {x: event.clientX, y: event.clientY, left: scroll.scrollLeft, top: window.scrollY};
        scroll.setPointerCapture(event.pointerId);
        scroll.classList.add('genealogy-chart__scroll--dragging');
    });
    scroll.addEventListener('pointermove', (event) => {
        if (null !== start) {
            scroll.scrollLeft = start.left - (event.clientX - start.x);
            window.scrollTo(window.scrollX, start.top - (event.clientY - start.y));
        }
    });
    const stop = () => {
        start = null;
        scroll.classList.remove('genealogy-chart__scroll--dragging');
    };
    scroll.addEventListener('pointerup', stop);
    scroll.addEventListener('pointercancel', stop);
});

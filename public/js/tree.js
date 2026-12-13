// A chart wider than the page, the tree around a person or their wheel: scrolled once so that the person stands in the middle, then dragged with the pointer as well as with the scrollbars
document.querySelectorAll('.genealogy-chart__scroll').forEach((scroll) => {
    const root = scroll.querySelector('.genealogy-chart__person--root rect');
    if (null !== root) {
        const box = root.getBoundingClientRect();
        const frame = scroll.getBoundingClientRect();
        scroll.scrollLeft += box.left + box.width / 2 - (frame.left + scroll.clientWidth / 2);
    }

    // A press drags once it moved by a few pixels, a click on a person staying a click; a chart scrolled in its own frame moves there, one as high as it is drawn moves the page
    let start = null;
    let dragged = false;
    scroll.addEventListener('dragstart', (event) => event.preventDefault());
    scroll.addEventListener('pointerdown', (event) => {
        dragged = false;
        if ('mouse' === event.pointerType && 0 === event.button) {
            const frame = scroll.scrollHeight > scroll.clientHeight ? scroll : document.scrollingElement;
            start = {x: event.clientX, y: event.clientY, left: scroll.scrollLeft, top: frame.scrollTop, frame: frame};
        }
    });
    scroll.addEventListener('pointermove', (event) => {
        if (null === start) {
            return;
        }
        if (!dragged && 5 > Math.hypot(event.clientX - start.x, event.clientY - start.y)) {
            return;
        }
        if (!dragged) {
            dragged = true;
            scroll.setPointerCapture(event.pointerId);
            scroll.classList.add('genealogy-chart__scroll--dragging');
        }
        scroll.scrollLeft = start.left - (event.clientX - start.x);
        start.frame.scrollTop = start.top - (event.clientY - start.y);
    });
    const stop = () => {
        start = null;
        scroll.classList.remove('genealogy-chart__scroll--dragging');
    };
    scroll.addEventListener('pointerup', stop);
    scroll.addEventListener('pointercancel', stop);
    scroll.addEventListener('pointerleave', () => {
        if (!dragged) {
            stop();
        }
    });
    scroll.addEventListener('click', (event) => {
        if (dragged) {
            event.preventDefault();
            dragged = false;
        }
    }, true);
});

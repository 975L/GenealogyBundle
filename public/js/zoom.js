// A chart drawn as an SVG, the ancestor wheel or the tree around a person, shown whole at first in the width of the page and the height its frame allows, then brought nearer or put back whole by its buttons, the wheel of the mouse or two fingers, what stands under the pointer, or in the middle of its frame, staying there
document.querySelectorAll('[data-zoom="drawing"]').forEach((drawing) => {
    const scroll = drawing.parentElement;
    const tools = document.querySelector('[data-zoom="tools"]');
    const button = (name) => tools.querySelector(`[data-zoom="${name}"]`);
    const box = drawing.viewBox.baseVal;
    // A drawing given its own size, the tree, is never shown whole larger than it; its height then follows its width
    const natural = drawing.hasAttribute('width') ? Number(drawing.getAttribute('width')) : Infinity;
    drawing.removeAttribute('height');
    let zoom = 1;

    // The whole drawing held in the width of the page and the height of its frame, then as many times larger as asked
    const show = (wanted, point = null) => {
        const frame = scroll.getBoundingClientRect();
        const {x, y} = point ?? {x: frame.left + scroll.clientWidth / 2, y: frame.top + scroll.clientHeight / 2};
        const before = drawing.getBoundingClientRect();
        const style = getComputedStyle(scroll);
        const width = scroll.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        const height = parseFloat(style.maxHeight) || window.innerHeight;
        zoom = Math.min(12, Math.max(1, wanted));
        drawing.setAttribute('width', Math.floor(zoom * Math.min(width, height * box.width / box.height, natural)));
        const after = drawing.getBoundingClientRect();
        scroll.scrollLeft += after.left + (x - before.left) / before.width * after.width - x;
        scroll.scrollTop += after.top + (y - before.top) / before.height * after.height - y;
        button('out').disabled = 1 === zoom;
        button('whole').disabled = 1 === zoom;
        button('in').disabled = 12 === zoom;
    };

    button('in').addEventListener('click', () => show(zoom * 1.5));
    button('out').addEventListener('click', () => show(zoom / 1.5));
    button('whole').addEventListener('click', () => show(1));
    window.addEventListener('resize', () => show(zoom));

    // The wheel of the mouse, or two fingers on a touchpad, told in smaller steps with the control key; the page scrolling again once the drawing is whole or as near as it gets
    scroll.addEventListener('wheel', (event) => {
        const step = (1 === event.deltaMode ? 33 : 1) * (event.ctrlKey ? 3 : 1);
        const next = Math.min(12, Math.max(1, zoom * 2 ** (-event.deltaY * step / 300)));
        if (next !== zoom) {
            event.preventDefault();
            show(next, {x: event.clientX, y: event.clientY});
        }
    }, {passive: false});

    // Two fingers, the drawing as many times nearer as they part
    let pinch = null;
    const apart = (touches) => Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY);
    scroll.addEventListener('touchstart', (event) => {
        pinch = 2 === event.touches.length ? {distance: Math.max(1, apart(event.touches)), zoom: zoom} : null;
    }, {passive: true});
    scroll.addEventListener('touchmove', (event) => {
        if (null !== pinch && 2 === event.touches.length) {
            event.preventDefault();
            const [one, other] = event.touches;
            show(pinch.zoom * apart(event.touches) / pinch.distance, {x: (one.clientX + other.clientX) / 2, y: (one.clientY + other.clientY) / 2});
        }
    }, {passive: false});
    scroll.addEventListener('touchend', () => {
        pinch = null;
    });
    tools.hidden = false;
    show(1);
});

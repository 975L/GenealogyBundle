// A chart drawn as an SVG, the ancestor wheel, the tree around a person or the whole tree, shown whole at first in the width of the page and the height its frame allows, then brought nearer or put back whole by its buttons, the wheel of the mouse or two fingers, what stands under the pointer, or in the middle of its frame, staying there
document.querySelectorAll('[data-zoom="drawing"]').forEach((drawing) => {
    const scroll = drawing.parentElement;
    const tools = document.querySelector('[data-zoom="tools"]');
    const button = (name) => tools.querySelector(`[data-zoom="${name}"]`);
    const box = drawing.viewBox.baseVal;
    // A drawing given its own size, the tree, is never shown whole larger than it; its height then follows its width
    const natural = drawing.hasAttribute('width') ? Number(drawing.getAttribute('width')) : Infinity;
    drawing.removeAttribute('height');
    // How many times nearer it may be brought, more for a drawing as wide as the whole tree (data-zoom-max)
    const most = Number(drawing.dataset.zoomMax) || 12;
    let zoom = 1;

    // The room the frame leaves the drawing: the width of the page within its gutter, the height of the frame
    const room = () => {
        const style = getComputedStyle(scroll);

        return {
            width: scroll.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight),
            height: parseFloat(style.maxHeight) || window.innerHeight,
        };
    };

    // The whole drawing held in the width of the page and the height of its frame, then as many times larger as asked
    const show = (wanted, point = null) => {
        const frame = scroll.getBoundingClientRect();
        const {x, y} = point ?? {x: frame.left + scroll.clientWidth / 2, y: frame.top + scroll.clientHeight / 2};
        const before = drawing.getBoundingClientRect();
        const {width, height} = room();
        zoom = Math.min(most, Math.max(1, wanted));
        drawing.setAttribute('width', Math.floor(zoom * Math.min(width, height * box.width / box.height, natural)));
        const after = drawing.getBoundingClientRect();
        scroll.scrollLeft += after.left + (x - before.left) / before.width * after.width - x;
        scroll.scrollTop += after.top + (y - before.top) / before.height * after.height - y;
        button('out').disabled = 1 === zoom;
        button('whole').disabled = 1 === zoom;
        button('in').disabled = most === zoom;
    };

    button('in').addEventListener('click', () => show(zoom * 1.5));
    button('out').addEventListener('click', () => show(zoom / 1.5));
    button('whole').addEventListener('click', () => show(1));
    window.addEventListener('resize', () => show(zoom));

    // The wheel of the mouse, or two fingers on a touchpad, told in smaller steps with the control key; the page scrolling again once the drawing is whole or as near as it gets
    scroll.addEventListener('wheel', (event) => {
        const step = (1 === event.deltaMode ? 33 : 1) * (event.ctrlKey ? 3 : 1);
        const next = Math.min(most, Math.max(1, zoom * 2 ** (-event.deltaY * step / 300)));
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

    // The drawing opens near its person (data-zoom="centre") as a family navigator does, the page brought down to its tools and frame filling the screen: the whole tree always, at the width given (data-zoom-near), the others on a screen too short to spare the menu (_menu.scss of SiteBundle), a phone held in landscape, the tree at the size it is drawn, the wheel across the width
    const centre = drawing.querySelector('[data-zoom="centre"]');
    const near = Number(drawing.dataset.zoomNear) || null;
    if (null === centre || (null === near && window.matchMedia('(min-height: 500px)').matches)) {
        return;
    }
    show((near ?? (Number.isFinite(natural) ? natural : room().width)) / drawing.getBoundingClientRect().width);
    const frame = scroll.getBoundingClientRect();
    const person = centre.getBoundingClientRect();
    scroll.scrollLeft += person.left + person.width / 2 - frame.left - scroll.clientWidth / 2;
    scroll.scrollTop += person.top + person.height / 2 - frame.top - scroll.clientHeight / 2;
    if (null === near) {
        window.scrollBy(0, frame.bottom - window.innerHeight);
    }
});

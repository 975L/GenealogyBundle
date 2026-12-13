// The ancestor wheel brought nearer or put back whole, what stands in the middle of its frame staying there
document.querySelectorAll('[data-wheel="drawing"]').forEach((drawing) => {
    const scroll = drawing.parentElement;
    const tools = document.querySelector('[data-wheel="tools"]');
    const button = (name) => tools.querySelector(`[data-wheel="${name}"]`);
    const box = drawing.viewBox.baseVal;
    let zoom = 1;

    // The whole wheel held in the width of the page and the height of the screen, then as many times larger as asked
    const show = (wanted) => {
        const next = Math.min(12, Math.max(1, wanted));
        const ratio = next / zoom;
        const left = (scroll.scrollLeft + scroll.clientWidth / 2) * ratio;
        const top = (scroll.scrollTop + scroll.clientHeight / 2) * ratio;
        zoom = next;
        drawing.setAttribute('width', Math.floor(zoom * Math.min(scroll.clientWidth, 0.85 * window.innerHeight * box.width / box.height)));
        scroll.scrollLeft = left - scroll.clientWidth / 2;
        scroll.scrollTop = top - scroll.clientHeight / 2;
        button('out').disabled = 1 === zoom;
        button('whole').disabled = 1 === zoom;
        button('in').disabled = 12 === zoom;
    };

    button('in').addEventListener('click', () => show(zoom * 1.5));
    button('out').addEventListener('click', () => show(zoom / 1.5));
    button('whole').addEventListener('click', () => show(1));
    window.addEventListener('resize', () => show(zoom));
    tools.hidden = false;
    show(1);
});

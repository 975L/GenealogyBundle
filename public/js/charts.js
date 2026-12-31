/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

// The PDF of a person drawn on their first opening: a spinning ring on the button clicked, and for the zip each missing PDF drawn in turn under a progress bar before it is downloaded
const list = document.querySelector('[data-genealogy-charts]');
const archive = document.querySelector('[data-genealogy-archive]');
const downloaded = document.querySelector('template[data-genealogy-downloaded]');

// A PDF drawn since the page was rendered no longer says that a click draws it
const drawn = (link) => link.querySelector('[data-genealogy-undrawn]')?.remove();

// A PDF downloaded since the page was rendered says so when the application follows the downloads, else only that it is drawn
const fetched = (link) => downloaded ? link.querySelector('.genealogy-generated__date')?.replaceWith(downloaded.content.cloneNode(true)) : drawn(link);

// The ring shown while the PDF opens in its tab, cleared when the visitor comes back to the page, from that tab or from the history
list?.addEventListener('click', (event) => {
    const link = event.target.closest('[data-genealogy-chart]');
    if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
        link.setAttribute('aria-busy', 'true');
    }
});
const settle = () => list?.querySelectorAll('[aria-busy]').forEach((link) => {
    link.removeAttribute('aria-busy');
    fetched(link);
});
window.addEventListener('pageshow', settle);
document.addEventListener('visibilitychange', () => document.hidden || settle());

// Each PDF of the list asked for without its body, which draws and keeps it, then the zip gathering them all at once
archive?.querySelector('a').addEventListener('click', async (event) => {
    const link = event.currentTarget;
    const progress = archive.querySelector('progress');
    const charts = [...(list?.querySelectorAll('[data-genealogy-chart]') ?? [])];
    if (link.getAttribute('aria-busy') || 0 === charts.length) {
        return;
    }
    event.preventDefault();
    link.setAttribute('aria-busy', 'true');
    progress.max = charts.length;
    progress.value = 0;
    progress.hidden = false;
    const ready = [];
    for (const chart of charts) {
        const response = await fetch(chart.href, {method: 'HEAD', credentials: 'same-origin'}).catch(() => null);
        // A page telling that a PDF is still being drawn is no PDF of the zip, the others being told once the zip leaves
        if (response?.ok && response.headers.get('Content-Type')?.startsWith('application/pdf')) {
            ready.push(chart);
        } else if (response?.ok) {
            drawn(chart);
        }
        progress.value += 1;
    }
    progress.hidden = true;
    link.removeAttribute('aria-busy');
    window.location.assign(link.href);
    ready.forEach(fetched);
});

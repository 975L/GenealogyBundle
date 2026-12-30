/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

// The cursor of a chart going back in time: what joined the tree after the day chosen is emptied, what joined it that very day is brought out
document.querySelectorAll('[data-cursor="tools"]').forEach((tools) => {
    const part = (name) => tools.querySelector(`[data-cursor="${name}"]`);
    const chart = document.querySelector('[data-cursor="chart"]');
    const dated = [...chart.querySelectorAll('[data-added]')];
    const people = dated.filter((element) => element.dataset.xref);
    const days = [...new Set(people.map((element) => element.dataset.added).filter((day) => '' !== day))].sort();

    // Nothing to go back through, a history just started or nobody known to it
    if (2 > days.length) {
        return;
    }

    const range = part('range');
    const play = part('play');
    const format = new Intl.DateTimeFormat(document.documentElement.lang || undefined, {dateStyle: 'long', timeZone: 'UTC'});
    let timer = null;

    const show = (index, moved) => {
        const day = days[index];
        const last = index === days.length - 1;
        dated.forEach((element) => {
            element.classList.toggle('genealogy-later', element.dataset.added > day);
            element.classList.toggle('genealogy-arrived', moved && element.dataset.added === day);
        });
        // Someone holding several places of the chart counted once
        const shown = new Set(people.filter((element) => element.dataset.added <= day).map((element) => element.dataset.xref));
        const text = format.format(new Date(`${day}T00:00:00Z`));
        part('day').textContent = text;
        part('count').textContent = shown.size;
        range.value = index;
        range.setAttribute('aria-valuetext', text);
        if (last) {
            stop();
        }
    };
    const stop = () => {
        clearInterval(timer);
        timer = null;
        play.textContent = tools.dataset.play;
    };

    range.max = days.length - 1;
    range.addEventListener('input', () => {
        stop();
        show(Number(range.value), true);
    });

    // Played from the first day when the cursor stands on the last one, a whole history never longer than about half a minute
    play.addEventListener('click', () => {
        if (null !== timer) {
            stop();

            return;
        }
        show(Number(range.value) === days.length - 1 ? 0 : Number(range.value), true);
        play.textContent = tools.dataset.pause;
        timer = setInterval(() => show(Number(range.value) + 1, true), Math.max(60, Math.min(900, 30000 / days.length)));
    });
    tools.hidden = false;
    show(days.length - 1, false);
});

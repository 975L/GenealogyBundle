// The whole tree in 3D around a person, drawn with 3d-force-graph (loaded before as ForceGraph3D) and the shapes of three.js: the ancestors on a cone above, each at the angle of their Sosa number, the descendants below, a generation by level, everyone else beside the relative they are reached from
const stage = document.querySelector('[data-tree3d="stage"]');
const part = (name) => document.querySelector(`[data-tree3d="${name}"]`);
const labels = JSON.parse(stage.dataset.labels);

// The words saying the tree could not be drawn, in place of the loading ones
const fail = () => {
    const status = part('status');
    status.textContent = labels.failed;
    status.hidden = false;
};

// three.js from its versioned url given by the template, AssetMapper not rewriting a relative import outside the importmap
const {BoxGeometry, BufferGeometry, Color, Float32BufferAttribute, LineBasicMaterial, LineSegments, Mesh, MeshLambertMaterial, OctahedronGeometry, SphereGeometry} = await import(stage.dataset.threeUrl).catch((error) => {
    fail();
    throw error;
});

// The colours of the background, of the eight branches (Sosa 8 to 15, the hues of BranchPalette), of the close family, of the unrelated and of a branch put aside
const BACKGROUND = '#070b1a';
const COLOURS = ['#5f94dd', '#5fd3dd', '#5fdd9e', '#94dd5f', '#dda95f', '#dd6a5f', '#dd5f9e', '#a95fdd'];
const CLOSE = '#f5c542';
const UNRELATED = '#8a8fa3';
const DIM = '#262c48';
const STEP = 28;
const css = getComputedStyle(stage);
const SEX = {M: css.getPropertyValue('--genealogy-male').trim() || '#3a6fb0', F: css.getPropertyValue('--genealogy-female').trim() || '#c2185b'};

const people = {};
let graph = null;
let branches = [];
let focus = null;
let colour = 'branch';
let view = 'lineage';
let selected = null;
let centre = stage.dataset.root;
let nodesAll = [];
const linksAll = [];
let labelIds = [];
let widths = [];
let dirty = true;
let lastView = '';

const escape = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
const life = (p) => (p.birth || p.death ? `${p.birth ?? '?'} – ${p.death ?? ''}` : '');
const label = (p) => `${p.name}${life(p) ? ` (${life(p)})` : ''} · ${p.xref}`;
const short = (p) => [p.given.split(' ')[0], p.surname].filter(Boolean).join(' ') || '?';
const inView = (p) => 'all' === view || p.anc || p.desc;
const lit = (p) => null === focus || p.branch === focus;
const hexOf = (p) => ('sex' === colour ? (SEX[p.sex] ?? UNRELATED) : (branches.find((b) => b.key === p.branch)?.hex ?? UNRELATED));
const personUrl = (id) => stage.dataset.personUrl.replace(/[^/]*$/, encodeURIComponent(id));

// People, their parents, spouses and children, from the families of the tree
function build(data) {
    for (const [id, given, surname, sex, birth, death, family, xref] of data.people) {
        people[id] = {id, xref, given, surname, name: `${given} ${surname}`.trim() || '?', sex, birth, death, family, father: null, mother: null, parents: [], spouses: [], children: []};
    }
    const families = {};
    for (const [id, husband, wife] of data.families) {
        families[id] = {father: people[husband] ? husband : null, mother: people[wife] ? wife : null};
        if (people[husband] && people[wife]) {
            people[husband].spouses.push(wife);
            people[wife].spouses.push(husband);
        }
    }
    for (const p of Object.values(people)) {
        Object.assign(p, families[p.family] ?? {});
        p.parents = [p.father, p.mother].filter(Boolean);
        p.parents.forEach((parent) => people[parent].children.push(p.id));
    }
}

// The smallest Sosa number of every ancestor of the root, a father 2n and a mother 2n + 1
function sosa(root) {
    const numbers = {[root]: 1};
    const queue = [root];
    while (queue.length) {
        const id = queue.shift();
        [people[id].father, people[id].mother].forEach((parent, odd) => {
            if (parent && !(parent in numbers)) {
                numbers[parent] = 2 * numbers[id] + odd;
                queue.push(parent);
            }
        });
    }

    return numbers;
}

// Every person placed around the root: the ancestors by their Sosa number, the others spread beside whoever they are reached from
function place(root) {
    const radius = (generation) => 40 * generation;
    for (const p of Object.values(people)) {
        ['anc', 'desc', 'sosa', 'gen', 'angle', 'r', 'branch'].forEach((key) => delete p[key]);
    }
    const down = [...people[root].children];
    while (down.length) {
        const p = people[down.pop()];
        if (!p.desc) {
            p.desc = true;
            down.push(...p.children);
        }
    }
    const numbers = sosa(root);
    for (const [id, n] of Object.entries(numbers)) {
        const generation = Math.floor(Math.log2(n));
        Object.assign(people[id], {anc: true, sosa: n, gen: generation, angle: 2 * Math.PI * (n - 2 ** generation + 0.5) / 2 ** generation, r: radius(generation)});
    }
    const queue = Object.keys(numbers).sort((a, b) => numbers[a] - numbers[b]);
    while (queue.length) {
        const p = people[queue.shift()];
        const next = [...p.spouses.map((s) => [s, 0]), ...p.children.map((c) => [c, -1]), ...p.parents.map((c) => [c, 1])].filter(([o]) => undefined === people[o].gen);
        next.forEach(([o, step], i) => {
            const q = people[o];
            q.gen = p.gen + step;
            q.r = radius(Math.max(q.gen, 0)) + Math.min(p.r - radius(Math.max(p.gen, 0)) + 24, 72);
            q.angle = p.angle + (i - (next.length - 1) / 2) * 18 / Math.max(q.r, 24);
            queue.push(o);
        });
    }
    let stray = 0;
    for (const p of Object.values(people)) {
        if (undefined === p.gen) {
            Object.assign(p, {gen: -3, r: 30, angle: stray++ * 0.7});
        }
        Object.assign(p, {x: p.r * Math.cos(p.angle), y: p.gen * STEP - 60, z: p.r * Math.sin(p.angle)});
    }
}

// The branches named after the eight great-grandparents, the closer ancestors apart, everyone else joining the branch of the nearest ancestor
function colourBranches() {
    const all = Object.values(people);
    const branch = {};
    const bySosa = {};
    const queue = [];
    branches = [{key: 'close', name: labels.close, hex: CLOSE, count: 0}];
    for (const p of all.filter((x) => x.anc).sort((a, b) => a.sosa - b.sosa)) {
        if (p.sosa < 8) {
            branch[p.id] = 'close';
        } else if (p.sosa < 16) {
            const first = p.given.split(' ')[0];
            branch[p.id] = `b${p.sosa}`;
            branches.push({key: `b${p.sosa}`, name: labels.branch.replace('%name%', p.surname && first ? `${p.surname} (${first})` : short(p)), hex: COLOURS[p.sosa - 8], count: 0});
        } else {
            branch[p.id] = branch[bySosa[Math.floor(p.sosa / 2)]];
        }
        bySosa[p.sosa] = p.id;
        queue.push(p.id);
    }
    while (queue.length) {
        const p = people[queue.shift()];
        for (const o of [...p.spouses, ...p.children, ...p.parents]) {
            if (!branch[o]) {
                branch[o] = branch[p.id];
                queue.push(o);
            }
        }
    }
    for (const p of all) {
        p.branch = branch[p.id] ?? 'unrelated';
        const found = branches.find((b) => b.key === p.branch);
        if (found) {
            found.count++;
        }
    }
    const unrelated = all.filter((p) => 'unrelated' === p.branch).length;
    if (unrelated) {
        branches.push({key: 'unrelated', name: labels.unrelated, hex: UNRELATED, count: unrelated});
    }
}

// The branches listed with their count, each a button putting the others aside
function legend() {
    const box = part('legend');
    box.innerHTML = `<h2>${escape(labels.branches)}</h2>` + branches.map((b) => `<button type="button" class="genealogy-tree3d__branch" data-key="${escape(b.key)}" aria-pressed="false"><span class="genealogy-tree3d__dot" data-colour="${escape(b.hex)}"></span>${escape(b.name)}<span class="genealogy-tree3d__count">${b.count}</span></button>`).join('');
    box.querySelectorAll('[data-colour]').forEach((dot) => (dot.style.background = dot.dataset.colour));
    box.hidden = false;
}

// Men as cubes, women as light spheres, anyone else as a diamond, each geometry and colour made once
const shapes = {M: new BoxGeometry(1.5, 1.5, 1.5), F: new SphereGeometry(1, 12, 8), U: new OctahedronGeometry(1.1)};
const paints = {};
const paint = (hex) => (paints[hex] ??= new MeshLambertMaterial({color: hex}));
function shape(node) {
    const mesh = new Mesh(shapes[node.person.sex] ?? shapes.U, paint(lit(node.person) ? hexOf(node.person) : DIM));
    mesh.scale.setScalar(4 * Math.cbrt(node.val));

    return mesh;
}

// The links of the view drawn as one set of segments, a single draw for them all, each colour blended into the background as an opacity would
const web = new LineSegments(new BufferGeometry(), new LineBasicMaterial({vertexColors: true}));
const tint = (hex, alpha) => new Color(BACKGROUND).lerp(new Color(hex), alpha);
function weave() {
    const points = [];
    const colours = [];
    for (const l of graph.graphData().links) {
        const [from, to] = [people[l.s], people[l.t]];
        const c = !lit(to) ? tint('#3c466e', 0.1) : l.spouse ? tint(CLOSE, 0.4) : tint(hexOf(to), 0.75);
        points.push(from.x, from.y, from.z, to.x, to.y, to.z);
        colours.push(c.r, c.g, c.b, c.r, c.g, c.b);
    }
    web.geometry.dispose();
    web.geometry = new BufferGeometry();
    web.geometry.setAttribute('position', new Float32BufferAttribute(points, 3));
    web.geometry.setAttribute('color', new Float32BufferAttribute(colours, 3));
}

// The shapes and links painted again after a change of colour, branch or person chosen, the library drawing only the links of the person chosen, with their particles
function refresh() {
    const near = (l) => null !== selected && [l.s, l.t].includes(selected);
    graph.nodeThreeObject(shape)
        .linkVisibility(near)
        .linkColor((l) => (!lit(people[l.t]) ? 'rgba(60,70,110,.12)' : l.spouse ? 'rgba(245,197,66,.5)' : hexOf(people[l.t])))
        .linkDirectionalParticles((l) => (near(l) ? 3 : 0));
    weave();
}

// The people of the view chosen: the ancestors and descendants of the person in the centre, or everyone
function data() {
    const nodes = nodesAll.filter((n) => inView(n.person));
    const ids = new Set(nodes.map((n) => n.id));

    return {nodes, links: linksAll.filter((l) => ids.has(l.s) && ids.has(l.t) && ('all' === view || !l.spouse)).map((l) => ({...l, source: l.s, target: l.t}))};
}

// Every name of the view, the person chosen and their relatives first, then by Sosa number and generation
function labelled() {
    const shown = Object.values(people).filter((p) => inView(p) && lit(p)).sort((a, b) => (a.anc ? a.sosa : 1e9 + Math.abs(a.gen)) - (b.anc ? b.sosa : 1e9 + Math.abs(b.gen))).map((p) => p.id);
    if (!selected) {
        return shown;
    }
    const p = people[selected];

    return [...new Set([...[selected, ...p.parents, ...p.spouses, ...p.children].filter((id) => inView(people[id])), ...shown])];
}

// The names to draw computed again, the next frame rebuilding them
function relabel() {
    labelIds = labelled();
    part('labels').innerHTML = '';
    dirty = true;
}

// Each name over its shape, a name drawn first keeping its place: those it would cover show as the camera comes nearer; the size of the box read once, a name shown or hidden only when that changes, so that the page is laid out once a frame and not once a name
function drawLabels() {
    const box = part('labels');
    const camera = graph.camera().position;
    const target = graph.controls().target;
    const width = box.clientWidth;
    const height = box.clientHeight;
    const seen = [camera.x, camera.y, camera.z, target.x, target.y, target.z, width, height].join();
    if (!dirty && seen === lastView) {
        requestAnimationFrame(drawLabels);

        return;
    }
    dirty = false;
    lastView = seen;
    const look = {x: target.x - camera.x, y: target.y - camera.y, z: target.z - camera.z};
    if (box.childElementCount !== labelIds.length) {
        box.innerHTML = labelIds.map((id) => `<span class="genealogy-tree3d__label${id === selected ? ' genealogy-tree3d__label--selected' : ''}">${escape(short(people[id]))}</span>`).join('');
        widths = [...box.children].map((el) => el.offsetWidth + 4);
    }
    const rows = new Map();
    labelIds.forEach((id, k) => {
        const p = people[id];
        const el = box.children[k];
        let free = (p.x - camera.x) * look.x + (p.y - camera.y) * look.y + (p.z - camera.z) * look.z > 0;
        if (free) {
            const c = graph.graph2ScreenCoords(p.x, p.y, p.z);
            const x = c.x + 7;
            const row = Math.round(c.y / 14);
            free = x < width && x + widths[k] > 0 && c.y > 0 && c.y < height && ![row - 1, row, row + 1].some((r) => (rows.get(r) ?? []).some(([a, b]) => x < b && x + widths[k] > a));
            if (free) {
                rows.set(row, [...(rows.get(row) ?? []), [x, x + widths[k]]]);
                el.style.transform = `translate(${Math.round(x)}px,${Math.round(c.y - 7)}px)`;
            }
        }
        if (el.hidden === free) {
            el.hidden = !free;
        }
    });
    requestAnimationFrame(drawLabels);
}

// The card of a person: their dates, branch, page and relatives to go to
function card(p) {
    const relatives = (title, ids) => (ids.length ? `<h3>${escape(title)}</h3>` + ids.map((id) => `<button type="button" class="genealogy-tree3d__relative" data-id="${escape(id)}">${escape(label(people[id]))}</button>`).join('') : '');
    const branch = branches.find((b) => b.key === p.branch);
    const box = part('card');
    box.innerHTML = `<button type="button" class="btn-close genealogy-tree3d__close" aria-label="${escape(labels.shut)}"></button><h2>${escape(p.name)}</h2>
        <p>${escape(life(p))} · ${escape(p.xref)}${p.anc ? ` · Sosa ${p.sosa}` : ''}${branch ? `<br>${escape(branch.name)}` : ''}</p>
        <p><a href="${escape(personUrl(p.id))}">${escape(labels.sheet)}</a></p>
        ${p.id !== centre ? `<button type="button" class="btn btn-primary genealogy-tree3d__centre">${escape(labels.center)}</button>` : ''}
        ${relatives(labels.parents, p.parents)}${relatives(labels.spouses, [...new Set(p.spouses)])}${relatives(labels.children, p.children)}`;
    box.hidden = false;
}

// The camera brought to a person, whose card opens
function show(id) {
    const p = people[id];
    if (!p) {
        return;
    }
    if (!inView(p)) {
        view = 'all';
        part('view').value = 'all';
        graph.graphData(data());
    }
    selected = id;
    const flat = Math.hypot(p.x, p.z);
    const dx = flat > 1 ? p.x / flat : 0;
    const dz = flat > 1 ? p.z / flat : 1;
    graph.cameraPosition({x: p.x + dx * 220, y: p.y + 70, z: p.z + dz * 220}, {x: p.x, y: p.y, z: p.z}, 1200);
    card(p);
    refresh();
    relabel();
}

// The whole view in sight, from the front and a little above
function overview() {
    selected = null;
    part('card').hidden = true;
    const shown = Object.values(people).filter(inView);
    const span = shown.reduce((s, p) => ({low: Math.min(s.low, p.y), high: Math.max(s.high, p.y), r: Math.max(s.r, p.r)}), {low: Infinity, high: -Infinity, r: 120});
    const middle = shown.length ? (span.low + span.high) / 2 : 0;
    const distance = Math.min(1400, Math.max(260, 2.4 * span.r, 1.6 * (shown.length ? span.high - span.low : 0)));
    graph.cameraPosition({x: 0, y: middle + distance * 0.45, z: distance}, {x: 0, y: middle, z: 0}, 1200);
    refresh();
    relabel();
}

// The tree laid out again around a person, the address following so that it can be shared
function center(id, open) {
    centre = id;
    focus = null;
    selected = null;
    place(id);
    colourBranches();
    legend();
    nodesAll = Object.values(people).map((p) => ({id: p.id, person: p, fx: p.x, fy: p.y, fz: p.z, val: p.id === id ? 4 : p.anc || p.desc ? 2 : 1}));
    graph.graphData(data());
    history.replaceState(null, '', location.pathname.replace(/[^/]*$/, encodeURIComponent(id)));
    overview();
    if (open) {
        selected = id;
        card(people[id]);
        refresh();
        relabel();
    }
}

// The camera and the point it looks at moved together, sideways or up and down
function pan(dx, dy) {
    const camera = graph.camera().position;
    const target = graph.controls().target;
    const look = {x: target.x - camera.x, z: target.z - camera.z};
    const flat = Math.hypot(look.x, look.z) || 1;
    const step = 0.15 * Math.hypot(target.x - camera.x, target.y - camera.y, target.z - camera.z);
    const move = {x: -look.z / flat * dx * step, y: dy * step, z: look.x / flat * dx * step};
    graph.cameraPosition({x: camera.x + move.x, y: camera.y + move.y, z: camera.z + move.z}, {x: target.x + move.x, y: target.y + move.y, z: target.z + move.z}, 250);
}

// The tree built from the data, the scene created and laid out around the person asked for
function start(tree) {
    build(tree);
    const all = Object.values(people);
    for (const p of all) {
        p.children.forEach((child) => linksAll.push({s: p.id, t: child}));
    }
    const pairs = new Set();
    for (const p of all) {
        for (const spouse of p.spouses) {
            const key = [p.id, spouse].sort().join('|');
            if (!pairs.has(key)) {
                pairs.add(key);
                linksAll.push({s: p.id, t: spouse, spouse: true});
            }
        }
    }
    document.getElementById('genealogy-tree3d-names').innerHTML = all.map((p) => `<option value="${escape(label(p))}">`).join('');
    graph = globalThis.ForceGraph3D()(part('canvas'))
        .backgroundColor(BACKGROUND)
        .nodeLabel((n) => escape(label(n.person)))
        .linkWidth((l) => (l.spouse ? 0.4 : 0.8))
        .linkOpacity(0.75)
        .linkDirectionalParticleWidth(2)
        .onNodeClick((n) => show(n.id))
        .cooldownTicks(1);
    graph.scene().add(web);
    new ResizeObserver(() => graph.width(stage.clientWidth).height(stage.clientHeight)).observe(stage);
    part('status').hidden = true;
    center(people[centre] ? centre : all[0].id, false);
    drawLabels();
}

// The tree and its tools filling the screen, the button hidden where the browser cannot and naming the way back once there
const frame = part('frame');
const toggle = part('fullscreen');
toggle.hidden = !document.fullscreenEnabled;
toggle.addEventListener('click', () => (document.fullscreenElement ? document.exitFullscreen() : frame.requestFullscreen()).catch(() => null));
document.addEventListener('fullscreenchange', () => {
    const full = document.fullscreenElement === frame;
    toggle.textContent = full ? labels.windowed : labels.fullscreen;
    toggle.setAttribute('aria-pressed', String(full));
});
part('search').addEventListener('change', (event) => {
    const found = Object.values(people).find((p) => label(p) === event.target.value);
    if (found) {
        show(found.id);
    }
});
part('colour').addEventListener('change', (event) => {
    colour = event.target.value;
    refresh();
});
part('view').addEventListener('change', (event) => {
    view = event.target.value;
    graph.graphData(data());
    refresh();
    relabel();
});
part('overview').addEventListener('click', () => overview());
part('home').addEventListener('click', () => center(stage.dataset.root, true));
part('pad').addEventListener('click', (event) => {
    const button = event.target.closest('[data-move]');
    if (button) {
        pan(...button.dataset.move.split(',').map(Number));
    }
});
stage.addEventListener('keydown', (event) => {
    const move = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1]}[event.key];
    if (move && graph) {
        event.preventDefault();
        pan(...move);
    }
});
part('legend').addEventListener('click', (event) => {
    const button = event.target.closest('[data-key]');
    if (button) {
        focus = focus === button.dataset.key ? null : button.dataset.key;
        part('legend').querySelectorAll('[data-key]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.key === focus)));
        refresh();
        relabel();
    }
});
part('card').addEventListener('click', (event) => {
    if (event.target.closest('.genealogy-tree3d__close')) {
        overview();
    } else if (event.target.closest('.genealogy-tree3d__centre')) {
        center(selected, true);
    } else if (event.target.closest('[data-id]')) {
        show(event.target.closest('[data-id]').dataset.id);
    }
});

fetch(stage.dataset.dataUrl, {credentials: 'same-origin'})
    .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
    .then(start)
    .catch(fail);

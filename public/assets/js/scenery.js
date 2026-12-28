// The picture behind the signed-in pages, as wide as the display. Loaded with "defer".
//   Far away, behind the content and very faint: hills, a skyline, a road and a power line that crosses the whole screen.
//   Near, only in the empty sides of a wide window: on the left where the power comes from (sun or moon, a solar panel, a
//   battery, the grid), on the right the building that uses it. The line starts at the one and ends at the other.
//   It is decoration: hidden from screen readers, never clickable, not printed. The styles are in app.css (.scenery); the
//   motion rules of the [data-motion-loop] elements apply. Only opacity and transform move, on a few groups, so the browser
//   animates them without redrawing the page.
(() => {
  const NS = 'http://www.w3.org/2000/svg';
  const NEAR_FROM = 1400; // px: from this width the sides have room for the near part
  const ART_HEIGHT = 612; // the near drawings are 200 x 612 units, their ground is at 606

  function shape(tag, attributes, children = []) {
    const element = document.createElementNS(NS, tag);
    Object.entries(attributes).forEach(([name, value]) => element.setAttribute(name, value));
    element.append(...children);
    return element;
  }
  const path = (className, d) => shape('path', { class: className, d });
  const box = (className, x, y, width, height, rx = 2) => shape('rect', { class: className, x, y, width, height, rx });
  const dot = (className, cx, cy, r) => shape('circle', { class: className, cx, cy, r });
  const group = (className, ...children) => shape('g', { class: className }, children);
  const cloud = (x, y, size = 1) => shape('g', { transform: `translate(${x} ${y}) scale(${size})` }, [path('sc-cloud', 'M14 30a12 12 0 0 1 2-24 18 18 0 0 1 33-3 13 13 0 0 1 9 27z')]);
  const tree = (x, y, size = 1) => shape('g', { transform: `translate(${x} ${y}) scale(${size})` }, [path('sc-trunk', 'M0 0v-16'), path('sc-leaves', 'M0-54c13 0 19 12 17 23-1 10-8 16-17 16s-16-6-17-16c-2-11 4-23 17-23z')]);
  // The same "random" numbers every time: the town does not change from page to page.
  const pick = (n) => { const v = Math.sin(n * 127.1) * 43758.5453; return v - Math.floor(v); };

  // A row of lights along a line, in three groups that light up one after the other: the power seems to run.
  function lights(lines) {
    const groups = [0, 1, 2].map((n) => group(`sc-run r${n}`));
    lines.forEach(([d, gap, r]) => {
      const line = path('', d);
      for (let at = gap / 2, n = 0; at < line.getTotalLength(); at += gap, n += 1) {
        const { x, y } = line.getPointAtLength(at);
        groups[n % 3].append(dot('', x.toFixed(1), y.toFixed(1), r));
      }
    });
    return groups;
  }

  // The glow around the sun and the moon fades out; its colour comes from app.css.
  const glow = () => shape('defs', {}, [shape('radialGradient', { id: 'sc-glow' }, [shape('stop', { offset: '0.2', class: 'sc-glow-in' }), shape('stop', { offset: '1', class: 'sc-glow-out' })])]);

  const source = () => [
    glow(),
    group('sc-sun', dot('sc-halo', 70, 70, 96), dot('sc-sun-core', 70, 70, 27), path('sc-rays', 'M70 26v-12M70 126v-12M26 70H14M126 70h-12M39 39l-8-8M109 109l-8-8M39 101l-8 8M109 31l-8 8')),
    group('sc-moon', dot('sc-halo', 70, 66, 96), path('sc-moon-core', 'M90 90A32 32 0 1 1 70 36a26 26 0 0 0 20 54z')),
    cloud(118, 126),
    shape('g', { class: 'sc-light' }, lights([['M70 142L60 396', 14, 2]])),
    // solar panels
    path('sc-panel-face', 'M14 460l24-54h76l-24 54z'),
    path('sc-line', 'M26 433h76M39 460l24-54M64 460l24-54M62 460v146M46 606h32'),
    // the grid
    path('sc-line', 'M126 606l24-300 24 300M132 530h36M137 468h26M141 414h18M116 336h68M124 366h52M132 530l31-62M168 530l-31-62M137 468l22-54M163 468l-22-54M141 414l14-48M159 414l-14-48'),
    dot('sc-knob', 116, 340, 3), dot('sc-knob', 184, 340, 3),
    // battery
    box('sc-cap', 22, 540, 14, 5), box('sc-body', 14, 545, 30, 61, 5), box('sc-level', 19, 551, 20, 50, 3), path('sc-bolt', 'M31 560l-8 16h6l-2 14 9-18h-6z'),
    path('sc-wire', 'M62 520H29v20'), ...lights([['M62 520H29v20', 13, 3]]),
    tree(104, 606, 0.9),
  ];

  function building() {
    const windows = Array.from({ length: 7 }, (_, n) => group(`as-win d${n}`));
    for (let row = 0; row < 9; row += 1) {
      for (let column = 0; column < 4; column += 1) windows[(row * 3 + column * 5) % 7].append(box('', 72 + column * 27, 214 + row * 38, 16, 20));
    }
    return [
      cloud(14, 62),
      box('sc-body sc-annex', 20, 402, 60, 204, 4), path('sc-line sc-soft', 'M20 446h38M20 490h38M20 534h38'),
      group('sc-signal', path('sc-line', 'M124 190v-46'), dot('sc-sensor', 124, 140, 5), path('sc-arc', 'M112 128a17 17 0 0 1 24 0'), path('sc-arc a2', 'M104 120a28 28 0 0 1 40 0'), path('sc-arc a3', 'M96 112a40 40 0 0 1 56 0')),
      box('sc-body', 58, 190, 122, 416, 5), box('sc-cap', 52, 186, 134, 7, 3),
      path('sc-line sc-soft', Array.from({ length: 8 }, (_, n) => `M58 ${243 + n * 38}h122`).join('')),
      ...windows,
      box('sc-door', 106, 566, 26, 40), path('sc-line', 'M98 562h42M119 566v40'),
      dot('sc-line', 80, 174, 11), path('sc-line', 'M80 165v18M71 174h18'),
      path('sc-panel-face', 'M142 184l9-18h28l-9 18z'), path('sc-line', 'M156 184l9-18'),
      dot('sc-knob', 58, 290, 4),
      path('sc-line', 'M12 606V500h16'), dot('sc-lamp', 31, 504, 6),
      tree(192, 606, 0.9),
      group('sc-walker', dot('', 40, 568, 6), path('', 'M40 575v14M40 589l-5 15M40 589l5 15')),
    ];
  }

  // Hills, the town and the road, from edge to edge.
  function far(width, height, ground) {
    const hill = (top, wave, shift) => {
      let d = `M0 ${height}V${ground - top}`;
      for (let x = 0; x <= width + 40; x += 40) d += `L${x} ${(ground - top - Math.sin(x / wave + shift) * top * 0.42 - Math.sin(x / (wave * 0.43) + shift) * top * 0.14).toFixed(1)}`;
      return `${d}V${height}z`;
    };
    const town = group('sc-town');
    const lit = [group('sc-far-win w0'), group('sc-far-win w1'), group('sc-far-win w2')];
    for (let x = 10, n = 1; x < width; n += 1) {
      const wide = 34 + pick(n) * 44;
      const tall = 46 + pick(n + 50) * Math.min(150, height * 0.17);
      const house = pick(n + 90) < 0.3;
      if (house) town.append(path('', `M${x.toFixed(0)} ${ground}v-34l${(wide / 2).toFixed(0)}-24 ${(wide / 2).toFixed(0)} 24v34z`));
      else town.append(box('', x.toFixed(0), (ground - tall).toFixed(0), wide.toFixed(0), tall.toFixed(0), 3));
      for (let row = house ? ground - 26 : ground - tall + 12; row < ground - 16; row += 20) {
        for (let column = x + 9; column < x + wide - 12; column += 15) {
          const chance = pick(row * 0.37 + column);
          if (chance < 0.42) lit[Math.floor(chance * 7.1) % 3].append(box('', column.toFixed(0), row.toFixed(0), 7, 9, 1));
        }
      }
      x += wide + 6 + pick(n + 20) * 34;
    }
    return group('sc-far', path('sc-hill', hill(Math.min(190, height * 0.24), 210, 0.6)), path('sc-hill h2', hill(Math.min(110, height * 0.14), 150, 2.4)), town, ...lit, path('sc-road', `M0 ${ground}H${width}`));
  }

  // From the left grid tower over the towers behind the page to the building.
  function powerLine(from, to, ground) {
    const spans = Math.max(1, Math.round((to.x - from.x) / 330));
    const posts = Array.from({ length: spans + 1 }, (_, n) => ({ x: from.x + ((to.x - from.x) * n) / spans, y: from.y + ((to.y - from.y) * n) / spans }));
    const towers = posts.slice(1, -1).map(({ x, y }) => {
      const h = ground - y;
      const foot = h * 0.085;
      const at = (part) => [x - foot * part, x + foot * part, ground - h * (1.09 - part * 1.09)];
      const braces = [1, 0.75, 0.52, 0.32].map((part, n, all) => (n === all.length - 1 ? '' : `M${at(part)[0]} ${at(part)[2]}L${at(all[n + 1])[1]} ${at(all[n + 1])[2]}M${at(part)[1]} ${at(part)[2]}L${at(all[n + 1])[0]} ${at(all[n + 1])[2]}`)).join('');
      return path('sc-tower', `M${x - foot} ${ground}L${x} ${ground - h * 1.09}L${x + foot} ${ground}M${x - foot * 1.4} ${y}h${foot * 2.8}M${x - foot} ${y + h * 0.1}h${foot * 2}${braces}`);
    });
    const line = posts.slice(1).map((post, n) => `M${posts[n].x.toFixed(1)} ${posts[n].y.toFixed(1)}Q${((posts[n].x + post.x) / 2).toFixed(1)} ${(Math.max(posts[n].y, post.y) + (post.x - posts[n].x) * 0.2).toFixed(1)} ${post.x.toFixed(1)} ${post.y.toFixed(1)}`);
    return [...towers, path('sc-wire', line.join('')), ...lights(line.map((d) => [d, 18, 2.4]))];
  }

  let drawn = '';

  function draw() {
    const main = document.querySelector('main');
    const width = document.documentElement.clientWidth;
    const height = window.innerHeight;
    const near = width >= NEAR_FROM;
    // A phone changes its height while it scrolls (the address bar): only a new width counts there.
    const size = near ? `${width}x${height}` : `${width}`;
    if (!main || size === drawn) return;
    drawn = size;

    const side = (width - Math.min(width, parseFloat(getComputedStyle(main).maxWidth) || width)) / 2;
    const scale = Math.min(1.2, (side - 28) / 200, (height - 128) / ART_HEIGHT);
    const ground = height - 6 * Math.max(scale, 0.6);
    const art = shape('svg', { width, height, focusable: 'false' }, [far(width, height, ground)]);
    const sky = [0.32, 0.55, 0.78].map((part, n) => shape('g', { class: 'sc-far-cloud' }, [cloud(width * part, 150 + pick(n + 3) * height * 0.2, 1.1 + pick(n) * 0.6)]));
    const stars = group('sc-stars', ...Array.from({ length: Math.round(width / 34) }, (_, n) => dot('', (pick(n + 200) * width).toFixed(0), (124 + pick(n + 300) * height * 0.45).toFixed(0), (0.8 + pick(n + 400) * 1.2).toFixed(1))));
    art.append(stars, ...sky);
    if (near) {
      const top = ground - 606 * scale;
      const left = (side - 200 * scale) / 2 - 2;
      const right = width - side + (side - 200 * scale) / 2 + 2;
      const place = (x) => ({ transform: `translate(${x.toFixed(1)} ${top.toFixed(1)}) scale(${scale.toFixed(4)})` });
      art.append(group('sc-grid', ...powerLine({ x: left + 184 * scale, y: top + 340 * scale }, { x: right + 58 * scale, y: top + 290 * scale }, ground)));
      art.append(shape('g', { class: 'sc-bus-place', transform: `translate(0 ${(ground - 27).toFixed(1)})` }, [group('sc-bus', path('sc-bus-body', 'M0 20V5c0-3 2-5 5-5h48c5 0 8 2 10 7l3 8v5z'), path('sc-bus-win', 'M6 5h10v7H6zM20 5h10v7H20zM34 5h10v7H34zM48 5h5c3 0 4 1 5 4l1 3H48z'), dot('sc-wheel', 15, 21, 5), dot('sc-wheel', 51, 21, 5))]));
      art.append(shape('g', { class: 'sc-near sc-source', ...place(left) }, source()), shape('g', { class: 'sc-near sc-building', ...place(right) }, building()));
      art.style.setProperty('--road', `${width + 90}px`);
    } else {
      art.append(group('sc-grid', ...powerLine({ x: -20, y: ground - height * 0.3 }, { x: width + 20, y: ground - height * 0.34 }, ground)));
    }

    let layer = document.querySelector('.scenery');
    if (!layer) {
      layer = document.createElement('div');
      layer.className = 'scenery';
      layer.setAttribute('aria-hidden', 'true');
      layer.dataset.motionLoop = '';
      document.body.append(layer);
    }
    layer.classList.toggle('is-near', near);
    layer.replaceChildren(art);
  }

  // After the page itself: the picture never competes with the data.
  window.addEventListener('load', () => (window.requestIdleCallback ?? window.setTimeout)(draw));
  let waiting = 0;
  window.addEventListener('resize', () => {
    window.clearTimeout(waiting);
    waiting = window.setTimeout(draw, 180);
  });
})();

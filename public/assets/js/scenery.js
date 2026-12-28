// The quiet picture in the empty sides of the signed-in pages, on wide screens only. Loaded with "defer".
//   Left: where the power comes from (sun or moon, a solar panel, a battery, the grid). Right: the building that uses it.
//   One cable leaves the left picture and enters the right one, behind the page.
//   It is decoration: hidden from screen readers, never clickable, never behind text, not printed. The styles are in
//   app.css (.scenery); the motion rules of the [data-motion-loop] elements apply.
(() => {
  const NS = 'http://www.w3.org/2000/svg';
  const wide = window.matchMedia('(min-width: 1400px)');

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
  const cloud = (x, y) => shape('g', { transform: `translate(${x} ${y})` }, [path('sc-cloud', 'M14 30a12 12 0 0 1 2-24 18 18 0 0 1 33-3 13 13 0 0 1 9 27z')]);

  const source = () => [
    group('sc-sun', dot('sc-sun-core', 62, 66, 26), path('sc-rays', 'M62 22v-12M62 122v-12M18 66H6M118 66h-12M31 35l-8-8M101 105l-8-8M31 97l-8 8M101 27l-8 8')),
    group('sc-moon', path('sc-moon-core', 'M78 88A32 32 0 1 1 58 34a26 26 0 0 0 20 54z'), dot('sc-star', 120, 40, 2.5), dot('sc-star s2', 150, 96, 2), dot('sc-star s3', 104, 128, 2), dot('sc-star s2', 24, 140, 2)),
    cloud(116, 118),
    path('sc-light', 'M64 140L58 398'),
    path('sc-line', 'M0 606H200'),
    // solar panel
    path('sc-body', 'M18 460l22-52h72l-22 52z'),
    path('sc-line', 'M29 434h72M42 460l22-52M66 460l22-52M62 460v146M46 606h32'),
    // the grid
    path('sc-line', 'M126 606l24-300 24 300M132 530h36M137 468h26M141 414h18M116 336h68M124 366h52M132 530l31-62M168 530l-31-62M137 468l22-54M163 468l-22-54'),
    // battery
    box('sc-cap', 22, 540, 14, 5), box('sc-body', 14, 545, 30, 61, 5), box('sc-level', 19, 551, 20, 50, 3),
    path('sc-wire', 'M62 520H29v20'), path('sc-flow', 'M62 520H29v20'),
    path('sc-wire', 'M184 336c30 26 80 34 176 34'), path('sc-flow', 'M184 336c30 26 80 34 176 34'), // cut off at the page
  ];

  function building() {
    const windows = [];
    for (let row = 0; row < 9; row += 1) {
      for (let column = 0; column < 4; column += 1) windows.push(box(`as-win d${(row * 3 + column * 5) % 7}`, 70 + column * 28, 214 + row * 38, 16, 20));
    }
    return [
      cloud(18, 60),
      group('sc-signal', path('sc-line', 'M124 190v-46'), dot('sc-sensor', 124, 140, 5), path('sc-arc', 'M112 128a17 17 0 0 1 24 0'), path('sc-arc a2', 'M104 120a28 28 0 0 1 40 0'), path('sc-arc a3', 'M96 112a40 40 0 0 1 56 0')),
      path('sc-line', 'M0 606H200'),
      box('sc-body', 58, 190, 124, 416, 5),
      ...windows,
      box('sc-door', 108, 566, 24, 40),
      group('sc-fan', dot('sc-line', 82, 176, 11), path('sc-line', 'M82 167v18M73 176h18')),
      path('sc-panel', 'M146 188l8-16h26l-8 16z'),
      path('sc-line', 'M26 606V500h16'), dot('sc-lamp', 45, 504, 6),
      path('sc-wire', 'M-160 370c120 0 180-20 218-80'), path('sc-flow', 'M-160 370c120 0 180-20 218-80'),
      group('sc-walker', dot('', 8, 568, 6), path('', 'M8 575v14M8 589l-5 15M8 589l5 15')),
    ];
  }

  function draw() {
    if (!wide.matches || document.querySelector('.scenery')) return;
    const layer = document.createElement('div');
    layer.className = 'scenery';
    layer.setAttribute('aria-hidden', 'true');
    layer.dataset.motionLoop = '';
    [['sc-left', source()], ['sc-right', building()]].forEach(([side, parts]) => {
      const half = document.createElement('div');
      half.className = side;
      half.append(shape('svg', { viewBox: '0 0 200 612', preserveAspectRatio: 'xMidYMax meet', focusable: 'false' }, parts));
      layer.append(half);
    });
    document.body.append(layer);
  }

  // After the page itself: the picture never competes with the data.
  window.addEventListener('load', () => (window.requestIdleCallback ?? window.setTimeout)(draw));
  wide.addEventListener('change', draw); // app.css hides it again on a narrower window
})();

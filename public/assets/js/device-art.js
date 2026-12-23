'use strict';

// The device switch on the dashboard: the device itself is the switch. A picture of what it is (from its category)
// comes alive while the device is on, a live wire leads into it, and the green ring shows its share of the room's power. The control is a real
// checkbox on top of the picture, so keyboard and screen readers work (dashboard.js makes it).
// Each picture has a still part and a live part. The live part is an <svg> of its own, so the browser moves it
// (transform and opacity, app.css) without drawing the page again.
const DeviceArt = (() => {
  const BLADE = 'M12 12C9.700 8.300 10.200 4.700 13 4.700c2.800.5 1.800 5.100-1 7.300Z';
  const BLADES = [[BLADE], [BLADE, 'rotate(120 12 12)'], [BLADE, 'rotate(240 12 12)']];
  const ART = {
    HVAC: { move: 'spin', solid: true, base: [], live: BLADES },
    FAN: { move: 'spin', solid: true, base: [], live: BLADES },
    LIGHTING: { move: 'glow', base: [['M12 5.500a5.500 5.500 0 0 0-3 10.100V18h6v-2.400a5.500 5.500 0 0 0-3-10.100Z'], ['M10.500 21h3']], live: [['M12 1v1.500M3 11h1.500M19.500 11H21M5.600 4.600l1 1M18.400 4.600l-1 1']] },
    EV_CHARGER: { move: 'glow', solid: true, base: [['M4.500 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16M3 21h13M14.500 12h1.500a1.500 1.500 0 0 1 1.500 1.500V16a1.500 1.500 0 0 0 3 0V9l-3-3']], live: [['M10.200 5.500 7 11.500h2.300L8.600 16 12 10H9.600Z']] },
    IT_LOAD: { move: 'blink', base: [['M5 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM12 16v4M8.500 20h7']], live: [['M7 8.500h5M7 11.500h8']] },
    SERVER: { move: 'blink', base: [['M5 4h14a1.500 1.500 0 0 1 1.500 1.500v4A1.500 1.500 0 0 1 19 11H5a1.500 1.500 0 0 1-1.500-1.500v-4A1.500 1.500 0 0 1 5 4ZM5 13h14a1.500 1.500 0 0 1 1.500 1.500v4A1.500 1.500 0 0 1 19 20H5a1.500 1.500 0 0 1-1.500-1.500v-4A1.500 1.500 0 0 1 5 13ZM12 7.500h5M12 16.500h5']], live: [['M7.500 7.500h.01M7.500 16.500h.01']] },
    REFRIGERATION: { move: 'blink', base: [['M8 2.500h8a2 2 0 0 1 2 2v15a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2v-15a2 2 0 0 1 2-2ZM6 10h12M9 5.500V7M9 13v3']], live: [['M14.500 6.200h.01']] },
    ENTERTAINMENT: { move: 'glow', base: [['M5 5h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM9 20.500h6']], live: [['M8.500 13.500v-2M12 13.500v-5M15.500 13.500v-3']] },
    KITCHEN: { move: 'rise', base: [['M5 11h14v6a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3ZM2.500 13H5M19 13h2.500']], live: [['M9.500 8c-1-1.500 1-2.500 0-4M14 8c-1-1.500 1-2.500 0-4']] },
    WATER_PUMP: { move: 'glow', base: [['M12 3C8.200 8 6 11 6 14.300a6 6 0 0 0 12 0C18 11 15.800 8 12 3Z']], live: [['M8.700 14.500c1.100-1 2.200-1 3.300 0s2.200 1 3.300 0']] },
    HEATER: { move: 'rise', base: [['M4 20h16M6 16.500h12']], live: [['M8 13c-1.500-2 1.500-3.500 0-6M12 13c-1.500-2 1.500-3.500 0-6M16 13c-1.500-2 1.500-3.500 0-6']] },
    OTHER: { move: 'glow', solid: true, base: [], live: [['M13 2.500 5 13.500h5.500L9.500 21.500l9-12H12.500Z']] },
  };

  function svg(className, box, shapes) {
    const NS = 'http://www.w3.org/2000/svg';
    const node = document.createElementNS(NS, 'svg');
    node.setAttribute('class', className);
    node.setAttribute('viewBox', box);
    shapes.forEach(([tag, attrs]) => {
      const shape = document.createElementNS(NS, tag);
      Object.entries(attrs).forEach(([name, value]) => shape.setAttribute(name, value));
      node.append(shape);
    });
    return node;
  }
  const paths = (list) => list.map(([d, transform]) => ['path', transform ? { d, transform } : { d }]);

  // share: 0 to 1, the device's part of the room's power now.
  function face(device, share) {
    const kind = device.category === 'IT_LOAD' && device.safety_critical ? 'SERVER' : device.category;
    const art = ART[kind] ?? ART.OTHER;
    const node = document.createElement('span');
    node.className = `slider face ${art.move}${art.solid ? ' solid' : ''}${kind === 'LIGHTING' ? ' bulb' : ''}`;
    node.setAttribute('aria-hidden', 'true');
    // The page draws its cards again while the clock runs: starting from the page's own time keeps a fan turning
    // instead of jumping back.
    node.style.setProperty('--now', `${-Math.round(performance.now())}ms`);
    const circle = { cx: 24, cy: 24, r: 22, pathLength: 100 };
    const arc = share > 0 ? Math.max(2, Math.round(share * 100)) : 0;
    node.append(
      svg('ring', '0 0 48 48', [['circle', { ...circle, class: 'track' }], ...(arc ? [['circle', { ...circle, class: 'arc', 'stroke-dasharray': `${arc} 100` }]] : [])]),
      svg('base', '0 0 24 24', paths(art.base)),
      svg('live', '0 0 24 24', paths(art.live)),
    );
    return node;
  }

  // The live wire: length is the whole wire in pixels; the contact sits near its start.
  function wire(length) {
    const node = document.createElement('span');
    node.className = 'wire';
    node.setAttribute('aria-hidden', 'true');
    node.style.setProperty('--now', `${-Math.round(performance.now())}ms`);
    node.append(svg('', `0 0 ${length} 20`, [
      ['path', { d: `M1 10H12M34 10H${length - 1}` }],
      ['path', { class: 'arm', d: 'M14 10H32' }],
      ['circle', { class: 'contact', cx: 14, cy: 10, r: 3 }],
      ['circle', { class: 'contact', cx: 33, cy: 10, r: 3 }],
    ]), document.createElement('i'));
    return node;
  }
  return { face, wire };
})();

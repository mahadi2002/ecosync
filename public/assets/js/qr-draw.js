'use strict';

// Draws a text as a QR code (SVG) with the vendored qrcode-generator, in the browser.
function drawQr(text, label) {
  const SVG = 'http://www.w3.org/2000/svg';
  const quiet = 4; // the white border a scanner needs, in modules
  const code = qrcode(0, 'M');
  code.addData(text);
  code.make();
  const n = code.getModuleCount();
  let path = '';
  for (let y = 0; y < n; y += 1) {
    for (let x = 0; x < n; x += 1) {
      if (code.isDark(y, x)) path += `M${x + quiet} ${y + quiet}h1v1h-1z`;
    }
  }
  const node = document.createElementNS(SVG, 'svg');
  node.setAttribute('viewBox', `0 0 ${n + quiet * 2} ${n + quiet * 2}`);
  node.setAttribute('role', 'img');
  node.setAttribute('aria-label', label);
  node.setAttribute('shape-rendering', 'crispEdges');
  const paper = document.createElementNS(SVG, 'rect');
  paper.setAttribute('width', '100%');
  paper.setAttribute('height', '100%');
  paper.setAttribute('fill', '#fff'); // black on white in both themes, or phones do not read it
  const dots = document.createElementNS(SVG, 'path');
  dots.setAttribute('d', path);
  dots.setAttribute('fill', '#000');
  node.append(paper, dots);
  return node;
}

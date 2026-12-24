'use strict';

// What the weekly, monthly and yearly reports share: the net electricity bill (CALC-2), the placeholders while a
// report loads (D-23) and the short printed summary of a large building (D-12). Loaded before the page's own
// script and uses its helpers ($, el, cell, fmt).

// Dates as "21 Dec 2026, 22 Dec 2026 and 3 more".
function dateList(dates) {
  const longDate = (ymd) => {
    const [y, m, d] = ymd.split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  };
  const shown = dates.slice(0, 5).map(longDate).join(', ');
  return dates.length > 5 ? `${shown} and ${dates.length - 5} more` : shown;
}

// net: the report's "net" block. Missing in the recorded demo: the card and the column then stay away.
function renderNet(report, period) {
  const net = report.net;
  $('kpi-net-card').hidden = !net;
  $('report').classList.toggle('has-net', Boolean(net));
  $('report').classList.toggle('net-column', Boolean(net && net.solar));
  $('net-note').hidden = true;
  if (!net) return;
  if (!net.solar) {
    $('kpi-net').textContent = `BDT ${fmt(net.bdt, 2)}`;
    $('kpi-net-sub').textContent = 'No solar panels or battery here, so it is the cost of all energy used';
    return;
  }
  const missing = net.days_missing.length;
  if (net.bdt === null) {
    $('kpi-net').textContent = 'Not known';
    $('kpi-net-sub').textContent = `No day of this ${period} has energy flow data, so only the cost before solar is known`;
    return;
  }
  $('kpi-net').textContent = `BDT ${fmt(net.bdt, 2)}`;
  $('kpi-net-sub').textContent = `After solar and battery: BDT ${fmt(net.import_bdt, 2)} bought from the grid, BDT ${fmt(net.export_bdt, 2)} of solar sold`
    + (net.bdt < 0 ? '. A minus means the grid owes you' : '');
  if (missing > 0) {
    $('net-note').textContent = `${missing} ${missing === 1 ? 'day has' : 'days have'} no energy flow data, so ${missing === 1 ? 'it counts' : 'they count'} `
      + `in the net bill with all their energy, before solar: ${dateList(net.days_missing)}.`;
    $('net-note').hidden = false;
  }
}

// The net bill of one day or month in a table; the column shows only for a place with solar or a battery.
function netCell(row) {
  if (row.net_bdt === null || row.net_bdt === undefined) return cell('num net-col', row.kwh > 0 ? 'No flow data' : '-', 'Net bill BDT');
  return cell('num net-col', fmt(row.net_bdt, 2), 'Net bill BDT');
}

// Rows of the final size, so nothing moves when the figures arrive. Only before the first report.
function placeholderRows(id, count, columns) {
  $(id).replaceChildren(...Array.from({ length: count }, () => {
    const row = el('tr');
    row.append(...Array.from({ length: columns }, () => el('td', '', '\u00a0')));
    return row;
  }));
}

// A report's figures as a CSV file, made in the browser. A leading =, +, - or @ in a device's name is kept as text,
// so a spreadsheet never runs it as a formula.
function csvField(value) {
  if (typeof value === 'number') return String(value);
  const text = /^[=+\-@\t\r]/.test(value) ? `'${value}` : value;
  return `"${text.replaceAll('"', '""')}"`;
}

function downloadCsv(name, rows) {
  const link = document.createElement('a');
  // The first mark tells Excel that the file is UTF-8.
  link.href = URL.createObjectURL(new Blob([`\uFEFF${rows.map((row) => row.map(csvField).join(',')).join('\r\n')}\r\n`], { type: 'text/csv;charset=utf-8' }));
  link.download = name;
  link.click();
  setTimeout(() => URL.revokeObjectURL(link.href), 10000);
  showMessage(`Your report is saved as ${name}. Look in your Downloads folder.`, false);
}

// The button never sits grey without a reason: with nothing to save it says so.
function csvButton(period, report, rows) {
  $('csv').addEventListener('click', () => {
    const now = report();
    if (!now) return;
    if (!now.has_data) showMessage(`There is nothing to download: no energy is recorded for this ${period} yet.`, false);
    else downloadCsv(`ecosync-${now[period]}.csv`, rows(now));
  });
}

const csvTotals = (report) => [
  ['Energy used (kWh)', report.totals.kwh],
  ['CO2 (kg)', report.totals.co2_kg],
  ['Cost of all energy used (BDT)', report.totals.bdt],
  ...(report.net ? [['Net bill (BDT)', report.net.bdt ?? 'Not known']] : []),
];
const csvNet = (row) => row.net_bdt ?? (row.kwh > 0 ? 'No flow data' : '');

// The savings comparison belongs to the UIU building: for everyone else the first link is the list of reports.
function nameSavingsLink(me) {
  if (me.operator === false) $('savings-link').textContent = 'All reports';
}

function setBusy(busy) {
  document.querySelectorAll('.report-sheet, .budget').forEach((node) => node.setAttribute('aria-busy', String(busy)));
}

// Paper: a home prints every device; a large building prints its floors and its largest rooms instead.
const PRINT_DEVICES = 60;
const PRINT_ROOMS = 20;
function renderPrintSummary(report, allIsWhere) {
  const devices = (report.by_device || []).length;
  const short = devices > PRINT_DEVICES && Boolean(report.by_room);
  $('device-section').classList.toggle('print-short', short);
  if (!short) return;
  const places = new Set(report.by_floor.map((f) => f.place)).size;
  const floorName = (r) => (places > 1 ? `${r.place}, ` : '') + (/^-?\d+$/.test(r.floor) ? `Floor ${r.floor}` : r.floor);
  const line = (first, r) => {
    const row = el('tr');
    row.append(...first.map((text) => el('td', '', text)), el('td', 'num', String(r.devices)), el('td', 'num', fmt(r.kwh, 3)));
    return row;
  };
  const rooms = report.by_room.slice(0, PRINT_ROOMS);
  $('print-floors').replaceChildren(...report.by_floor.map((f) => line([floorName(f)], f)));
  $('print-rooms').replaceChildren(...rooms.map((r) => line([r.room, floorName(r)], r)));
  const left = report.by_room.length - rooms.length;
  $('print-left').textContent = (left > 0 ? `${left} smaller rooms are left out here. ` : '')
    + `${allIsWhere} has all ${devices.toLocaleString('en-US')} devices.`;
}

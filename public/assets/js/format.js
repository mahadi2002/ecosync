'use strict';

// One way to write dates and numbers on every page. Load it before the page's own script.
//   Format.date('2026-12-23 14:05:00')      '23 Dec 2026'
//   Format.dateTime('2026-12-23 14:05:00')  '23 Dec 2026, 14:05'
//   Format.time('2026-12-23 14:05:00')      '14:05'
//   Format.number(4094.5, 1)                '4,094.5'
//   Format.kwh(12.3456), Format.taka(987.4), Format.watts(1480)
// The server sends the building's own clock with no zone ("Y-m-d H:i:s"), so the text is read as it is and never
// moved to the browser's time zone. Anything that is not a date comes back as the fallback.
const Format = (() => {
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  function parts(stamp) {
    const m = /^(\d{4})-(\d\d)-(\d\d)(?:[T ](\d\d):(\d\d))?/.exec(String(stamp ?? ''));
    if (!m || !MONTHS[Number(m[2]) - 1]) return null;
    return { date: `${Number(m[3])} ${MONTHS[Number(m[2]) - 1]} ${m[1]}`, time: m[4] === undefined ? null : `${m[4]}:${m[5]}` };
  }

  const date = (stamp, fallback = '-') => parts(stamp)?.date ?? fallback;
  const time = (stamp, fallback = '-') => parts(stamp)?.time ?? fallback;
  function dateTime(stamp, fallback = '-') {
    const p = parts(stamp);
    if (p === null) return fallback;
    return p.time === null ? p.date : `${p.date}, ${p.time}`;
  }

  // Always the same digits and separators, whatever the browser's language is.
  function number(value, places = 0, fallback = '-') {
    if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) return fallback;
    return Number(value).toLocaleString('en-US', { minimumFractionDigits: places, maximumFractionDigits: places });
  }

  return {
    // Charge a rule held back from a car: shown on its own, because it is not energy saved.
    HELD_BACK: '(charge held back, not a saving)',
    // CR-007: for an owner of the UIU building and another place
    TWO_CLOCKS: "The totals add the UIU building's simulated days to the real days of your other places.",
    heldBack: (part) => (part?.kwh > 0
      ? `Not counted as saved: ${number(part.kwh, 2)} kWh of car charging that the rules held back. The car left with less charge.` : ''),
    date,
    time,
    dateTime,
    number,
    watts: (value, fallback = '-') => (number(value, 0, '') === '' ? fallback : `${number(value)} W`),
    kwh: (value, fallback = '-') => (number(value, 2, '') === '' ? fallback : `${number(value, 2)} kWh`),
    taka: (value, fallback = '-') => (number(value, 0, '') === '' ? fallback : `${number(value)} BDT`),
  };
})();

// The charts use the font of the page, not the chart library's Arial.
if (typeof Chart !== 'undefined') {
  Chart.defaults.font.family = '"Inter", system-ui, sans-serif';
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) Chart.defaults.animation = false;
}

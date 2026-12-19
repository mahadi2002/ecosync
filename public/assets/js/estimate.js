'use strict';

// The set-up wizard's estimate (SCRUM-112), the same arithmetic as src/Devices/EnergyEstimate.php:
// kWh a day = watts x hours x count / 1000, so a 75 W fan for 8 hours a day is 0.6 kWh. A month is 30 days.
// A label that shows only amps gives about 220 x A watts (src/Devices/RatedWatts.php).
const Estimate = (() => {
  const VOLTS = 220;
  const DAYS_PER_MONTH = 30;

  const kwhPerDay = (watts, hours, count = 1) => (watts * hours * count) / 1000;
  const monthlyKwh = (dailyKwh) => dailyKwh * DAYS_PER_MONTH;
  const wattsFromAmps = (amps) => Math.round(VOLTS * amps);
  const round = (value, places) => Math.round(value * 10 ** places) / 10 ** places;

  return { VOLTS, DAYS_PER_MONTH, kwhPerDay, monthlyKwh, wattsFromAmps, round };
})();

if (typeof module === 'object' && module.exports) module.exports = Estimate; // for the Node check in tests

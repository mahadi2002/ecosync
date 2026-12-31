'use strict';

// The words for each rule's condition and action (SCRUM-79), shared by the Rules page and the
// Planner (SCRUM-84). A key the server knows but this map does not reads as an unknown setting.
const CONDITIONS = {
  CARBON_HIGH: 'grid carbon is high',
  ZONE_EMPTY: 'a room is empty',
  SOLAR_HIGH: 'solar output is high',
  ZONE_OCCUPIED: 'a room is in use',
  CARBON_NOT_HIGH: 'grid carbon is not high',
  ZONE_OCCUPIED_AND_HOT: 'a room is in use and it is 28 °C or more outside',
  SOLAR_SURPLUS: 'the place\'s own solar is enough to run its EV chargers',
  PEAK_OVER_LIMIT: 'in the peak hours the place would take more from the grid than its limit',
};
const ACTIONS = {
  PAUSE_EV_CHARGERS: 'pause the EV chargers',
  RAISE_AC_SETPOINT_2C: 'raise the AC setpoint by 2 °C',
  LIGHTS_OFF: 'switch the lights off',
  START_DEFERRED_LOADS: 'start the delayed heavy loads',
  LIGHTS_ON_OCCUPIED: 'switch back on the lights a rule switched off',
  RESUME_EV_CHARGERS: 'restart the EV chargers a rule paused',
  RESTORE_AC_SETPOINT: 'put back to 24 °C the AC setpoints a rule raised',
  AC_ON_OCCUPIED: 'switch on the room\'s ACs',
  RUN_ON_SURPLUS_SOLAR: 'run the EV chargers a rule paused on the surplus solar',
  PAUSE_EV_AT_PEAK: 'pause the EV chargers until the peak is over',
  AC_OFF_EMPTY: 'switch the room\'s ACs off, unless they cool a running server',
  AC_ON_RETURN: 'switch back on the ACs a rule switched off',
  TURN_OFF: 'switch off',
  TURN_ON: 'switch on',
};

const ruleWords = (labels, key) => labels[key] ?? 'an unknown setting (contact the developers)';

// "When <condition>[ for at least N minutes], then <action>." as plain text.
function ruleSentenceText(rule) {
  const grace = rule.grace_minutes > 0 ? ` for at least ${rule.grace_minutes} ${rule.grace_minutes === 1 ? 'minute' : 'minutes'}` : '';
  return `When ${ruleWords(CONDITIONS, rule.condition_key)}${grace}, then ${ruleWords(ACTIONS, rule.action_key)}.`;
}

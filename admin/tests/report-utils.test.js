const assert = require('node:assert/strict');
const test = require('node:test');
const utils = require('../public/js/lib/report-utils.js');

test('formats and parses local dates without timezone drift', () => {
  const date = utils.parseYMD('2026-09-25');
  assert.ok(date instanceof Date);
  assert.equal(utils.toYMD(date), '2026-09-25');
  assert.equal(utils.parseYMD('2026-02-30'), null);
});

test('validates date ranges', () => {
  assert.equal(utils.validDateRange('2026-09-01', '2026-09-25'), true);
  assert.equal(utils.validDateRange('2026-09-25', '2026-09-01'), false);
  assert.equal(utils.validDateRange('09/01/2026', '2026-09-25'), false);
});

test('builds current month and previous month presets', () => {
  const now = new Date(2026, 8, 27);
  assert.deepEqual(utils.presetRange(now, 'current_month'), {
    preset: 'current_month', start: '2026-09-01', end: '2026-09-27'
  });
  assert.deepEqual(utils.presetRange(now, 'previous_month'), {
    preset: 'previous_month', start: '2026-08-01', end: '2026-08-31'
  });
});

test('builds year presets and falls back to current month', () => {
  const now = new Date(2026, 8, 27);
  assert.deepEqual(utils.presetRange(now, 'current_year'), {
    preset: 'current_year', start: '2026-01-01', end: '2026-09-27'
  });
  assert.deepEqual(utils.presetRange(now, 'previous_year'), {
    preset: 'previous_year', start: '2025-01-01', end: '2025-12-31'
  });
  assert.equal(utils.presetRange(now, 'unknown').preset, 'current_month');
});

test('returns a stable daily motivation with a character and message', () => {
  const date = new Date(2026, 8, 27);
  const first = utils.dailyMotivation(date);
  const second = utils.dailyMotivation(new Date(2026, 8, 27));
  assert.deepEqual(first, second);
  assert.match(first.emoji, /[()^*_\\/✧✦✧]/);
  assert.match(first.text, /\S/);
});

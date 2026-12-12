const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const context = vm.createContext({ window: {} });
vm.runInContext(fs.readFileSync(path.join(__dirname, '../../public/js/company-time.js'), 'utf8'), context);
const clock = context.window.CompanyClock;

for (const [input, mode, period, expected] of [
    ['12:00', '12', 'AM', '00:00'], ['12:00', '12', 'PM', '12:00'],
    ['1:05', '12', 'PM', '13:05'], ['08:00', '12', 'PM', '20:00'],
    ['04:00', '12', 'AM', '04:00'], ['11:59', '12', 'PM', '23:59'],
    ['', '12', undefined, ''], ['00:00', '24', undefined, '00:00'],
    ['23:59', '24', undefined, '23:59'], ['00:00', '12', 'AM', null],
    ['13:00', '12', 'PM', null], ['09:60', '12', 'AM', null],
    ['09:00', '12', undefined, null], ['24:00', '24', undefined, null],
    ['09:00', 'invalid', undefined, null]
]) {
    test(`convert ${input}/${mode}/${period}`, () => assert.equal(clock.parse(input, mode, period), expected));
}
test('saved midnight and noon reopen correctly', () => {
    assert.equal(clock.parts('00:00:00', '12').text, '12:00');
    assert.equal(clock.parts('00:00:00', '12').period, 'AM');
    assert.equal(clock.parts('12:00:00', '12').text, '12:00');
    assert.equal(clock.parts('12:00:00', '12').period, 'PM');
    assert.equal(clock.parts('20:00:00', '12').text, '08:00');
    assert.equal(clock.parts('20:00:00', '24').text, '20:00');
    assert.equal(clock.parts('', '12').text, '');
});
test('live clock follows company timezone and format', () => {
    const instant = new Date('2026-10-11T14:30:00Z');
    assert.equal(clock.live(instant, '12', 'Asia/Kolkata'), '08:00:00 PM');
    assert.equal(clock.live(instant, '24', 'Asia/Kolkata'), '20:00:00');
    assert.equal(clock.live(new Date('2026-10-11T18:30:00Z'), '24', 'Asia/Kolkata'), '00:00:00');
});
test('manual review formats saved schedule times consistently', () => {
    assert.equal(clock.format('09:00:00', '12'), '09:00 AM');
    assert.equal(clock.format('20:00:00', '12'), '08:00 PM');
    assert.equal(clock.format('00:00', '12'), '12:00 AM');
    assert.equal(clock.format('20:00', '24'), '20:00');
    assert.equal(clock.format(null, '12'), '—');
});

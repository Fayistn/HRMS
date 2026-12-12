const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const sandbox = { module: { exports: {} } };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/overtime-review.js'), 'utf8'), sandbox);
const { compareRows, matchesFilters, allowedMinutes } = sandbox.module.exports;
const rows = [
    { id: 1, employee: 'Zara', employeeId: 202, date: '2026-09-01', confirmed: 1 },
    { id: 2, employee: 'Amal', employeeId: 101, date: '2026-09-02', confirmed: 0 },
    { id: 3, employee: 'Amal', employeeId: 101, date: '2026-09-01', confirmed: 1 },
];
test('entries remain grouped by employee and chronological within each employee', () => {
    assert.deepEqual([...rows].sort(compareRows).map(row => row.id), [3, 2, 1]);
});
test('employee selection combines with confirmation and All employees restores all matching rows', () => {
    for (const [employeeId, confirmation, expected] of [
        ['101', 'all', [2, 3]], ['101', 'pending', [2]], ['101', 'confirmed', [3]],
        ['202', 'pending', []], ['', 'all', [1, 2, 3]], ['', 'confirmed', [1, 3]], ['999', 'all', []],
    ]) {
        assert.deepEqual(rows.filter(row => matchesFilters(row, employeeId, confirmation)).map(row => row.id), expected);
    }
});
test('employees sharing a name remain distinct by employee ID', () => {
    const sameName = [{ ...rows[1], employeeId: 101 }, { ...rows[1], id: 4, employeeId: 303 }];
    assert.deepEqual(sameName.filter(row => matchesFilters(row, '101', 'all')).map(row => row.id), [2]);
    assert.deepEqual(sameName.filter(row => matchesFilters(row, '303', 'all')).map(row => row.id), [4]);
});
test('confirmation validation distinguishes valid zero from empty or invalid minutes', () => {
    for (const [input, expected] of [['0', 0], ['60', 60], ['90', 90], ['', null], [' ', null], ['-1', null], ['91', null], ['1.5', null], ['bad', null]]) {
        assert.equal(allowedMinutes(input, 90), expected);
    }
});

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/js/verified-attendance.js'), 'utf8');

function runtime(options = {}) {
    const window = { isSecureContext: true, navigator: {}, ...options };
    vm.runInNewContext(source, { window });
    return window.AttendanceLocation;
}

test('insecure pages cannot request location', async () => {
    await assert.rejects(runtime({ isSecureContext: false }).position(), /secure connection/);
});
test('unsupported devices provide a clear error', async () => {
    await assert.rejects(runtime().position(), /browser location support/);
});
test('fresh high accuracy capture includes timestamp and uncertainty', async () => {
    let settings;
    const result = await runtime({ navigator: { geolocation: { getCurrentPosition(success, failure, options) {
        settings = options;
        success({ coords: { latitude: 11.8, longitude: 75.5, accuracy: 12 }, timestamp: 1234567 });
    } } } }).position();
    assert.equal(result.latitude, 11.8);
    assert.equal(result.longitude, 75.5);
    assert.equal(result.accuracy, 12);
    assert.equal(result.captured_at, 1234567);
    assert.equal(settings.maximumAge, 0);
    assert.equal(settings.enableHighAccuracy, true);
    assert.equal(settings.timeout, 15000);
});
test('denied permission offers a correction rather than silently claiming verification', async () => {
    const location = runtime({ navigator: { geolocation: { getCurrentPosition(success, failure) { failure({ code: 1 }); } } } });
    await assert.rejects(location.position(), /permission was denied.*correction/);
});
test('timeout and unavailable position remain failures', async () => {
    for (const code of [2, 3]) {
        const location = runtime({ navigator: { geolocation: { getCurrentPosition(success, failure) { failure({ code }); } } } });
        await assert.rejects(location.position(), /could not be obtained/);
    }
});

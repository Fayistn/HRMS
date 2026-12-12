(function (window, $) {
    'use strict';
    function position() {
        return new Promise(function (resolve, reject) {
            if (!window.isSecureContext || !window.navigator.geolocation) {
                reject(new Error('Location requires a secure connection and browser location support.'));
                return;
            }
            window.navigator.geolocation.getCurrentPosition(function (result) {
                resolve({ latitude: result.coords.latitude, longitude: result.coords.longitude, accuracy: result.coords.accuracy, captured_at: result.timestamp });
            }, function (error) {
                const failure = new Error(error.code === 1 ? 'Location permission was denied. Allow location access or request a correction.' : 'Your location could not be obtained. Please retry or request a correction.');
                failure.locationCode = error.code === 1 ? 'denied' : (error.code === 3 ? 'timeout' : 'unavailable');
                reject(failure);
            }, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
        });
    }
    window.AttendanceLocation = { position: position };
    if (!$) return;
    $(function () {
        const $config = $('#attendance-verification-config');
        const csrf = $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').first().val();
        const inUrl = $config.attr('data-in-url'), outUrl = $config.attr('data-out-url');
        const $punchForms = $('form').filter(function () { return this.action === inUrl || this.action === outUrl; });
        let punching = false;
        function notice(message) {
            return window.Swal.fire({ icon: 'warning', title: 'Attendance verification', text: message, showCancelButton: true, confirmButtonText: 'Request correction', cancelButtonText: 'Close' }).then(function (result) {
                if (result.isConfirmed) window.location.assign($config.attr('data-corrections-url'));
            });
        }
        $punchForms.on('submit', async function (event) {
            event.preventDefault();
            if (punching) return;
            punching = true;
            const form = this, $buttons = $punchForms.find('button[type="submit"], button:not([type])');
            const labels = $buttons.map(function () { return $(this).html(); }).get();
            $buttons.prop('disabled', true).text('Verifying…');
            let submitted = false;
            try {
                const challenge = await $.ajax({ url: $config.attr('data-challenge-url'), method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, data: { action: form.action === inUrl ? 'clock_in' : 'clock_out' } });
                let coordinates = {};
                if (challenge.requires_location) {
                    try { coordinates = await position(); }
                    catch (error) {
                        // Submit without coordinates: the server rejects and records the failed attempt.
                        coordinates = { location_error: error.locationCode || 'unavailable' };
                    }
                }
                const values = Object.assign({ challenge: challenge.challenge }, coordinates);
                $(form).find('[data-punch-proof]').remove();
                Object.keys(values).forEach(function (key) {
                    $('<input>', { type: 'hidden', name: key, value: values[key], 'data-punch-proof': '1' }).appendTo(form);
                });
                submitted = true;
                window.HTMLFormElement.prototype.submit.call(form);
            } catch (error) {
                await notice(error.responseJSON && error.responseJSON.message ? error.responseJSON.message : 'Verification could not be completed. Check your connection and retry.');
            } finally {
                if (!submitted) {
                    punching = false;
                    $buttons.each(function (index) { $(this).prop('disabled', false).html(labels[index]); });
                }
            }
        });
        const failure = document.getElementById('attendance-verification-failure');
        if (failure) window.bootstrap.Modal.getOrCreateInstance(failure).show();
        $('[data-test-verification]').on('click', async function () {
            const $button = $(this), $result = $('#verification-test-result');
            $button.prop('disabled', true);
            try {
                const coordinates = $button.attr('data-requires-location') === '1' ? await position() : {};
                const response = await $.ajax({ url: $button.attr('data-test-verification'), method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, data: coordinates });
                $result.removeClass('d-none alert-danger').addClass('alert-success').text(response.message + ' Reload to see the updated test status.');
            } catch (error) {
                $result.removeClass('d-none alert-success').addClass('alert-danger').text(error.responseJSON ? error.responseJSON.message : error.message || 'Verification failed.');
            } finally { $button.prop('disabled', false); }
            $result[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
        $('[data-office-position]').on('click', async function () {
            const $button = $(this), id = $button.attr('data-office-position');
            $button.prop('disabled', true);
            try {
                const location = await position();
                $('#office-lat-' + id).val(location.latitude);
                $('#office-lon-' + id).val(location.longitude);
            } catch (error) {
                window.Swal.fire({ icon: 'warning', title: 'Location unavailable', text: error.message });
            } finally { $button.prop('disabled', false); }
        });
    });
})(window, window.jQuery);

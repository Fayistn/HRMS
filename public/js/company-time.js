(function (window) {
    'use strict';
    function parse(value, mode, period) {
        value = String(value || '').trim();
        if (!['12', '24'].includes(mode)) return null;
        if (value === '') return '';
        const match = value.match(mode === '12' ? /^(0?[1-9]|1[0-2]):([0-5]\d)$/ : /^([01]?\d|2[0-3]):([0-5]\d)$/);
        if (!match || (mode === '12' && !['AM', 'PM'].includes(period))) return null;
        let hour = Number(match[1]);
        if (mode === '12') hour = hour % 12 + (period === 'PM' ? 12 : 0);
        return String(hour).padStart(2, '0') + ':' + match[2];
    }
    function parts(value, mode) {
        const match = String(value || '').match(/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/);
        if (!match) return { text: '', period: 'AM' };
        const hour = Number(match[1]);
        return { text: mode === '12' ? String(hour % 12 || 12).padStart(2, '0') + ':' + match[2] : match[1] + ':' + match[2], period: hour >= 12 ? 'PM' : 'AM' };
    }
    function live(date, mode, timezone) {
        return new Intl.DateTimeFormat(mode === '12' ? 'en-US' : 'en-GB', {
            hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: mode === '12', timeZone: timezone
        }).format(date);
    }
    function format(value, mode) {
        if (!value) return '—';
        const display = parts(value, mode);
        return display.text ? display.text + (mode === '12' ? ' ' + display.period : '') : '—';
    }
    window.CompanyClock = { parse: parse, parts: parts, live: live, format: format };
    if (!window.jQuery) return;
    const $ = window.jQuery;
    $(function () {
        $('[data-clock-input]').each(function () {
            const $control = $(this), mode = $control.attr('data-clock-format');
            const $canonical = $control.find('[data-clock-value]');
            const $text = $control.find('[data-clock-text]');
            const $period = $control.find('[data-clock-period]');
            let editing = false;
            function fromCanonical() {
                if (editing) return;
                const display = parts($canonical.val(), mode);
                $text.val(display.text);
                $period.val(display.period);
                $text[0].setCustomValidity('');
            }
            function fromVisible() {
                const canonical = parse($text.val(), mode, $period.val());
                $text[0].setCustomValidity(canonical === null ? (mode === '12' ? 'Enter a valid time and choose AM or PM.' : 'Enter a valid time from 00:00 to 23:59.') : '');
                editing = true;
                $canonical.val(canonical === null ? '' : canonical).trigger('change');
                editing = false;
            }
            $text.add($period).on('input change', fromVisible);
            $canonical.on('change', fromCanonical);
            // The form's modal handler supplies the saved canonical values before this bubbles.
            $(document).on('show.bs.modal', function (event) {
                if (!$(event.target).find($control).length) return;
                if ($control.attr('data-clock-retain') === '1') {
                    $control.attr('data-clock-retain', '0');
                    return;
                }
                fromCanonical();
            });
            // Validate retained raw input without overwriting it, including validation retries.
            const initial = parse($text.val(), mode, $period.val());
            $canonical.val(initial === null ? '' : initial);
            if (initial === null) $text[0].setCustomValidity('Enter a valid time.');
        });
    });
})(window);

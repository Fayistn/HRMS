(function (root) {
    'use strict';
    const compareText = (left, right) => String(left).localeCompare(String(right), undefined, { numeric: true, sensitivity: 'base' });
    function compareRows(left, right) {
        return compareText(left.employee, right.employee) || left.employeeId - right.employeeId || compareText(left.date, right.date) || left.id - right.id;
    }
    function matchesFilters(row, employeeId, confirmation) {
        const employeeMatches = employeeId === '' || String(row.employeeId) === String(employeeId);
        const confirmationMatches = confirmation === 'all' || (confirmation === 'confirmed' ? row.confirmed === 1 : row.confirmed !== 1);
        return employeeMatches && confirmationMatches;
    }
    function allowedMinutes(value, maximum) {
        if (String(value).trim() === '') return null;
        const minutes = Number(value);
        return Number.isInteger(minutes) && minutes >= 0 && minutes <= maximum ? minutes : null;
    }
    const helpers = { compareRows, matchesFilters, allowedMinutes };
    if (typeof module !== 'undefined' && module.exports) module.exports = helpers;
    if (!root.jQuery) return;
    const $ = root.jQuery;
    $(function () {
        const $panel = $('#overtimeReview');
        const $rows = $panel.find('.ot-review-row');
        function values(row) {
            return { employee: row.attr('data-employee'), employeeId: Number(row.attr('data-employee-id')), date: row.attr('data-date'), id: Number(row.attr('data-id')),
                confirmed: Number(row.attr('data-confirmed')) };
        }
        function updateReason(row) {
            const input = row.find('.ot-minutes');
            const reduced = Number(input.val()) < Number(input.attr('max'));
            row.find('.ot-reason').prop('required', reduced);
            row.find('.ot-reason-marker').toggleClass('d-none', !reduced);
        }
        function updateSelection() {
            let valid = true;
            $rows.not('.d-none').each(function () {
                const row = $(this);
                const input = row.find('.ot-minutes');
                let invalid = false;
                if (row.find('.ot-select').prop('checked')) {
                    invalid = allowedMinutes(input.val(), Number(input.attr('max'))) === null;
                    valid = valid && !invalid;
                }
                input.toggleClass('is-invalid', invalid).attr('aria-invalid', String(invalid));
            });
            const choices = $rows.not('.d-none').find('.ot-select:not(:disabled)');
            const checked = choices.filter(':checked').length;
            $panel.find('.ot-submit').prop('disabled', checked === 0 || checked > 200 || !valid);
            $panel.find('.ot-select-all').prop('checked', choices.length > 0 && checked === choices.length)
                .prop('indeterminate', checked > 0 && checked < choices.length);
        }
        function arrange() {
            const filter = $panel.find('.ot-review-filter').val();
            const employeeId = $panel.find('.ot-review-employee').val() || '';
            const sorted = $rows.get().sort((left, right) => compareRows(values($(left)), values($(right))));
            $panel.find('tbody').append(sorted);
            $rows.each(function () {
                const row = $(this);
                const hidden = !matchesFilters(values(row), employeeId, filter);
                row.toggleClass('d-none', hidden);
                if (hidden) {
                    row.find('.ot-select').prop('checked', false);
                    row.find('.ot-entry').prop('disabled', true);
                }
            });
            const shown = $rows.not('.d-none').length;
            $panel.find('.ot-visible-count').text(shown);
            $panel.find('.ot-empty-row').toggleClass('d-none', shown > 0);
            updateSelection();
        }
        $rows.each(function () { updateReason($(this)); });
        $panel.on('input change', '.ot-minutes', function () { updateReason($(this).closest('.ot-review-row')); updateSelection(); });
        $panel.on('change', '.ot-select', function () {
            $(this).closest('.ot-review-row').find('.ot-entry').prop('disabled', !this.checked);
            updateSelection();
        });
        $panel.on('change', '.ot-select-all', function () {
            const selectAll = this.checked;
            const choices = $rows.not('.d-none').find('.ot-select:not(:disabled)');
            choices.prop('checked', false).trigger('change');
            if (selectAll) choices.slice(0, 200).prop('checked', true).trigger('change');
        });
        $panel.on('change', '.ot-review-filter, .ot-review-employee', arrange);
        $('#payrollApprovalReview').on('click', '[data-review-overtime]', function () {
            if (!$panel.length) return;
            root.bootstrap.Collapse.getOrCreateInstance($panel[0], { toggle: false }).show();
            $panel[0].closest('section').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        arrange();
    });
})(typeof window !== 'undefined' ? window : globalThis);

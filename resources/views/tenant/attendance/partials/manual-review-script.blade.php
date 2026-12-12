<script>
$(function () {
    const labels = { present: 'Present', late: 'Late Arrival', half_day: 'Half Day', absent: 'Absent', on_leave: 'On Leave', holiday: 'Holiday' };
    $('.manual-attendance-form').each(function () {
        const $form = $(this);
        const $panel = $form.find('.attendance-review');
        const $confirm = $form.find('[name="override_confirmed"][type="checkbox"]');
        const $reason = $form.find('[name="override_reason"]');
        const $save = $form.find('[type="submit"]');
        const $timeSummary = $form.find('.attendance-time-summary');
        let request = null, version = 0, timer = null, review = null, busy = false;
        function updateSelectedStatus() {
            const selectedLabel = $form.find('[name="status"] option:selected').text().trim();
            $timeSummary.find('[data-selected-status]').text(selectedLabel || '—');
        }
        function formatMinutes(minutes) {
            if (!Number.isInteger(minutes) || minutes < 0) return '—';
            const hours = Math.floor(minutes / 60);
            const remainder = minutes % 60;
            return hours > 0 ? hours + 'h' + (remainder > 0 ? ' ' + remainder + 'm' : '') : remainder + 'm';
        }
        function resetTimeSummary(pending = false) {
            updateSelectedStatus();
            $timeSummary.attr('aria-busy', String(pending));
            $timeSummary.find('[data-duration]').text('—');
        }
        function list(selector, messages) {
            const $list = $panel.find(selector).empty().toggleClass('d-none', messages.length === 0);
            messages.forEach(message => $('<li>').text(message).appendTo($list));
        }
        function render(data) {
            review = data;
            $timeSummary.attr('aria-busy', 'false');
            $timeSummary.find('[data-duration="worked"]').text(formatMinutes(data.duration.worked_minutes));
            $timeSummary.find('[data-duration="break"]').text(formatMinutes(data.duration.break_minutes));
            $form.find('[name="break_minutes"]').attr('max', data.max_break_minutes);
            $form.find('.break-limit').text('Maximum for this entry: ' + data.max_break_minutes + ' min.');
            $form.find('[name="break_minutes"]').attr('placeholder', data.duration.break_minutes === null ? 'Scheduled break' : data.duration.break_minutes + ' (scheduled default)');
            $panel.find('.review-retry').addClass('d-none');
            list('.review-errors', data.errors);
            list('.review-warnings', data.warnings);
            $panel.toggleClass('bg-warning-subtle', data.warnings.length > 0);
            const context = data.context;
            const parts = [context.schedule_name || 'No work schedule'];
            if (context.shift_start) parts.push('Starts ' + window.CompanyClock.format(context.shift_start, @json(\App\Support\CompanyTime::mode())) + ' · Grace ' + context.grace_minutes + ' min');
            $panel.find('.review-context').text(parts.join(' · '));
            const different = data.suggested_status && data.suggested_status !== $form.find('[name="status"]').val();
            $panel.find('.review-suggestion').toggleClass('d-none', !different);
            $panel.find('.review-suggestion span').text(different ? 'Suggested: ' + labels[data.suggested_status] : '');
            const override = data.warnings.length > 0 && data.errors.length === 0;
            $panel.find('.review-override').toggleClass('d-none', !override);
            const savedReason = $panel.attr('data-saved-reason') || '';
            $panel.find('.saved-exception-text').text(savedReason);
            $panel.find('.saved-exception').toggleClass('d-none', override || !savedReason);
            $reason.prop('disabled', !override).prop('required', override && $confirm.prop('checked'));
            $save.prop('disabled', busy || data.errors.length > 0);
        }
        function check() {
            resetTimeSummary();
            const startDate = $form.find('[name="date"]').val();
            if (startDate) {
                const nextDate = new Date(startDate + 'T00:00:00Z');
                nextDate.setUTCDate(nextDate.getUTCDate() + 1);
                $form.find('[name="clock_out_date"]').attr({ min: startDate, max: nextDate.toISOString().slice(0, 10) });
            }
            if (request) request.abort();
            const savedReason = $panel.attr('data-saved-reason') || '';
            $panel.find('.saved-exception-text').text(savedReason);
            $panel.find('.saved-exception').toggleClass('d-none', !savedReason);
            const current = ++version;
            const data = $form.serializeArray().filter(field => field.name !== '_method');
            if (!$form.find('[name="employee_id"]').val() || !$form.find('[name="date"]').val()) {
                review = null;
                list('.review-errors', []);
                list('.review-warnings', []);
                $panel.find('.review-context').text('Select an employee and date to check this entry.');
                $panel.find('.review-override, .review-suggestion').addClass('d-none');
                $panel.find('.review-retry').addClass('d-none');
                $reason.prop('disabled', true).prop('required', false);
                $save.prop('disabled', false);
                return $.Deferred().reject().promise();
            }
            $panel.find('.review-context').text('Checking attendance…');
            $panel.find('.review-retry').addClass('d-none');
            $timeSummary.attr('aria-busy', 'true');
            request = $.ajax({ url: $form.attr('data-review-url'), method: 'POST', data, headers: { Accept: 'application/json' } });
            request.done(response => { if (current === version) render(response); });
            request.fail((xhr, status) => {
                if (status === 'abort' || current !== version) return;
                review = null;
                resetTimeSummary();
                const response = xhr.responseJSON || {};
                const errors = response.errors ? Object.values(response.errors).flat() : [response.message || 'Attendance could not be checked. Please try again.'];
                list('.review-errors', errors);
                list('.review-warnings', []);
                $panel.find('.review-context').text('Correct the entry before saving.');
                $panel.find('.review-override, .review-suggestion').addClass('d-none');
                $panel.find('.review-retry').removeClass('d-none');
                $reason.prop('disabled', true).prop('required', false);
                $save.prop('disabled', true);
            });
            return request;
        }
        function changed() {
            resetTimeSummary(true);
            $confirm.prop('checked', false);
            $reason.prop('disabled', true).prop('required', false);
            $panel.find('.review-override, .review-suggestion, .review-retry').addClass('d-none');
            list('.review-errors', []);
            list('.review-warnings', []);
            $panel.find('.review-context').text('Checking attendance…');
            review = null;
            clearTimeout(timer);
            // Invalidate an in-flight review as soon as a field changes.
            version++;
            if (request) request.abort();
            $save.prop('disabled', false);
            timer = setTimeout(check, 250);
        }
        $form.find('[name="employee_id"], [name="date"], [name="clock_in"], [name="clock_out"], [name="clock_out_date"], [name="status"], [name="break_minutes"]').on('input change', changed);
        $form.find('[name="date"]').on('change', function () {
            $form.find('[name="clock_out_date"]').val($(this).val());
        });
        $form.find('[name="status"]').on('change' , function () {
            if (['absent', 'on_leave', 'holiday'].includes($(this).val())) {
                $form.find('[name="clock_in"], [name="clock_out"]').val('').trigger('change');
            }
        });
        $confirm.on('change', function () { $reason.prop('required', $(this).prop('checked')); });
        $panel.find('.review-retry').on('click', check);
        $panel.find('.apply-suggestion').on('click', function () {
            if (review && review.suggested_status) $form.find('[name="status"]').val(review.suggested_status).trigger('change');
        });
        updateSelectedStatus();
        $form.closest('.modal').on('show.bs.modal', updateSelectedStatus).on('hidden.bs.modal', function () {
            clearTimeout(timer);
            version++;
            if (request) request.abort();
            resetTimeSummary();
        }).on('shown.bs.modal', check);
        if (!$form.closest('.modal').length || $form.closest('.modal').hasClass('show')) check();
        $form.on('submit', function (event) {
            event.preventDefault();
            if (busy) return;
            clearTimeout(timer);
            busy = true;
            $save.prop('disabled', true);
            check().done(function (response) {
                if (response.errors.length) return;
                if (response.warnings.length && (!$confirm.prop('checked') || !$reason.val().trim())) {
                    $panel.find('.review-override').removeClass('d-none');
                    (!$confirm.prop('checked') ? $confirm : $reason).trigger('focus');
                    return;
                }
                $form[0].submit();
            }).always(function () {
                busy = false;
                if (review) render(review);
            });
        });
    });
});
</script>

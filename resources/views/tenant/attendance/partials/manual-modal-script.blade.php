@if(auth()->user()->hasPermission('manage_attendance'))
<script>
$(function () {
    $('#manualAttendanceModal').on('show.bs.modal', function(event) {
        if (!event.relatedTarget) return;
        const employeeId = $(event.relatedTarget).attr('data-employee-id');
        if (employeeId) $(this).find('[name="employee_id"]').val(employeeId);
    });
    @if(auth()->user()->hasPermission('manage_attendance') && (old('attendance_form') === 'create' || request()->boolean('log')))
        bootstrap.Modal.getOrCreateInstance(document.getElementById('manualAttendanceModal')).show();
    @endif
});
</script>
@endif

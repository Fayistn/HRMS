<script>
    $(function () {
        const panel = document.getElementById('attendanceTimeDetails');
        let activeCell = null;

        function closeDetails(restoreFocus = false) {
            const previousCell = activeCell;
            if (previousCell) previousCell.setAttribute('aria-expanded', 'false');
            activeCell = null;
            panel.hidden = true;
            if (restoreFocus && previousCell) previousCell.focus({preventScroll: true});
        }

        function positionDetails() {
            if (!activeCell || panel.hidden) return;
            if (window.innerWidth <= 600) return;
            const cell = activeCell.getBoundingClientRect();
            const table = activeCell.closest('.table-responsive').getBoundingClientRect();
            if (cell.right <= Math.max(0, table.left) || cell.left >= Math.min(window.innerWidth, table.right) || cell.bottom <= Math.max(0, table.top) || cell.top >= Math.min(window.innerHeight, table.bottom)) {
                closeDetails();
                return;
            }
            const width = panel.offsetWidth;
            const height = panel.offsetHeight;
            const top = cell.bottom + height + 10 < window.innerHeight ? cell.bottom + 8 : cell.top - height - 8;
            panel.style.left = Math.max(12, Math.min(cell.left + cell.width / 2 - width / 2, window.innerWidth - width - 12)) + 'px';
            panel.style.top = Math.max(12, Math.min(top, window.innerHeight - height - 12)) + 'px';
        }

        $('#attendanceSheetToggle').on('click', function () {
            closeDetails();
            const sheet = $('#attendanceMonthlySheet');
            sheet.toggleClass('attendance-sheet-compact');
            const compact = sheet.hasClass('attendance-sheet-compact');
            $(this).attr({
                'aria-expanded': String(!compact),
                'aria-label': compact ? 'Expand sheet to show daily time details' : 'Minimise sheet to show attendance status only',
                'title': compact ? 'Expand sheet' : 'Minimise sheet'
            });
            $(this).find('i').toggleClass('bi-arrows-fullscreen', compact).toggleClass('bi-fullscreen-exit', !compact);
            $('#attendanceSheetViewState').text(compact ? 'Compact view' : 'Detailed view');
            $('#attendanceMonthlyTable').attr('aria-label', 'Monthly attendance — ' + (compact ? 'compact view' : 'detailed view'));
            sheet.find('.table-responsive').scrollLeft(0);
        });

        $(document).on('click', '.attendance-day-details', function () {
            if (activeCell === this) {
                closeDetails(true);
                return;
            }
            closeDetails();
            activeCell = this;
            $('#attendanceDetailsEmployee').text(this.getAttribute('data-employee'));
            $('#attendanceDetailsDate').text(this.getAttribute('data-date'));
            $(panel).find('[data-detail]').each(function () {
                $(this).text(activeCell.getAttribute('data-' + this.getAttribute('data-detail')));
            });
            this.setAttribute('aria-expanded', 'true');
            panel.hidden = false;
            positionDetails();
            $(panel).find('.attendance-details-close')[0].focus({preventScroll: true});
        });

        $(panel).on('click', '.attendance-details-close', function () { closeDetails(true); });
        $(document).on('click', function (event) {
            if (activeCell && !panel.contains(event.target) && !activeCell.contains(event.target)) closeDetails();
        });
        $(document).on('keydown', function (event) {
            if (event.key === 'Escape' && activeCell) { event.preventDefault(); closeDetails(true); }
        });
        $(document).on('focusin', function (event) {
            if (activeCell && !panel.contains(event.target) && !activeCell.contains(event.target)) closeDetails();
        });
        $(document).on('show.bs.modal', function () { closeDetails(); });
        window.addEventListener('resize', positionDetails);
        window.addEventListener('scroll', positionDetails, true);
    });
</script>

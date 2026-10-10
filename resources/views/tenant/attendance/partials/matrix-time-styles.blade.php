<style>
    .attendance-matrix .attendance-day-heading { min-width: 88px; }
    .attendance-matrix .attendance-employee { position: sticky; left: 0; z-index: 1; }
    .attendance-matrix thead .attendance-employee { z-index: 3; }
    .attendance-day-details { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 7px; width: 100%; min-height: 52px; padding: 6px 3px; border: 1px solid transparent; border-radius: 6px; background: transparent; color: #24364a; font-variant-numeric: tabular-nums; }
    .attendance-day-details:hover, .attendance-day-details:focus-visible, .attendance-day-details[aria-expanded="true"] { background: #eff6ff; border-color: #8ab7f9; outline: 2px solid transparent; }
    .attendance-day-details:focus-visible { outline-color: #0d6efd; }
    .attendance-cell-top, .attendance-cell-secondary, .attendance-cell-secondary > span { display: flex; align-items: center; justify-content: center; }
    .attendance-cell-top { gap: 4px; white-space: nowrap; font-size: 11px; }
    .attendance-cell-status { font-size: 9px; padding: 3px 4px; }
    .attendance-cell-clock { font-size: 10px; color: #93a1b2; }
    .attendance-cell-secondary { gap: 8px; font-size: 10px; color: #748295; white-space: nowrap; }
    .attendance-cell-secondary > span { gap: 3px; }
    .attendance-cell-overtime { color: #6382a8; }
    .attendance-time-legend { color: #748295; font-size: 12px; }
    .attendance-time-details { position: fixed; z-index: 1040; width: 316px; max-width: calc(100vw - 24px); max-height: calc(100vh - 24px); overflow-y: auto; padding: 18px; background: #fff; border: 1px solid #dce5ef; border-radius: 12px; box-shadow: 0 12px 40px rgba(23, 43, 72, .18); }
    .attendance-time-details[hidden] { display: none !important; }
    #attendanceDetailsEmployee { overflow-wrap: anywhere; }
    .attendance-details-close { min-width: 36px; min-height: 36px; }
    .attendance-details-punch { padding: 8px 10px; background: #f5f7fa; border-radius: 7px; font-size: 13px; }
    .attendance-details-punch small { font-size: 10px; }
    .attendance-details-durations > div { display: flex; justify-content: space-between; gap: 8px; padding: 8px 0; border-top: 1px solid #edf0f4; font-size: 12px; }
    .attendance-details-durations dt { font-weight: 400; }
    .attendance-details-durations dd { margin: 0; font-weight: 600; white-space: nowrap; }
    .attendance-details-working { color: #198754; }
    .attendance-details-overtime { color: #547da5; }
    .attendance-sheet-toggle { display: grid; place-items: center; width: 40px; height: 40px; padding: 0; color: #51657d; border-radius: 7px; }
    .attendance-sheet-toggle:hover, .attendance-sheet-toggle[aria-expanded="true"] { background: #eff6ff; color: #0d6efd; }
    .attendance-sheet-toggle:focus-visible { outline: 2px solid #0d6efd; outline-offset: 3px; }
    .attendance-sheet-view-state { padding: 5px 9px; border-radius: 5px; background: #eef2f7; color: #65758a; font-size: 11px; }
    .attendance-sheet-compact .attendance-day-heading { min-width: 34px; }
    .attendance-sheet-compact .attendance-day-cell { height: 43px; }
    .attendance-sheet-compact .attendance-day-details { min-height: 33px; padding: 2px; gap: 0; }
    .attendance-sheet-compact .attendance-cell-top strong,
    .attendance-sheet-compact .attendance-cell-clock,
    .attendance-sheet-compact .attendance-cell-secondary,
    .attendance-sheet-compact .attendance-time-legend { display: none !important; }
    .attendance-sheet-compact .attendance-day-cell .badge { font-size: 10px; padding: 3px 4px; }
    @media (max-width: 600px) {
        .attendance-sheet-toggle { width: 44px; height: 44px; }
        .attendance-matrix .attendance-employee { position: static; }
        .attendance-time-details { left: 12px !important; right: 12px; top: auto !important; bottom: 12px; width: auto; max-width: none; max-height: 55vh; }
        .attendance-details-close { min-width: 44px; min-height: 44px; }
    }
</style>

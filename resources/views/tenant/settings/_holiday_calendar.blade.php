@php
    $oldHolidayValue = old('holidays');
    $selectedHolidays = $oldHolidayValue !== null
        ? preg_split('/[\r\n,]+/', (string) $oldHolidayValue)
        : ($settings->holidays ?? []);
    $selectedHolidays = array_values(array_unique(array_filter(array_map('trim', $selectedHolidays))));
    sort($selectedHolidays);
@endphp

<div class="col-12">
    <div class="holiday-calendar" id="company-holiday-calendar" data-holidays='@json($selectedHolidays)'>
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
            <div>
                <h5 class="mb-1">Company holiday calendar</h5>
                <p class="small text-secondary mb-0">Select a date to mark or unmark it as a company holiday. Holidays are excluded when leave uses working-day counting.</p>
            </div>
            <button type="button" class="btn btn-sm btn-light border" data-calendar-today>Today</button>
        </div>

        <input type="hidden" id="holidays" name="holidays" value="{{ implode("\n", $selectedHolidays) }}">

        <div class="holiday-calendar__body">
            <div class="holiday-calendar__month">
                <div class="holiday-calendar__toolbar">
                    <button type="button" class="btn btn-sm btn-light border" data-calendar-previous aria-label="Previous month">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    </button>
                    <div class="fw-semibold text-center small" data-calendar-heading aria-live="polite"></div>
                    <button type="button" class="btn btn-sm btn-light border" data-calendar-next aria-label="Next month">
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="holiday-calendar__weekdays" aria-hidden="true">
                    @foreach(['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $weekday)
                        <span>{{ $weekday }}</span>
                    @endforeach
                </div>
                <div class="holiday-calendar__grid" data-calendar-grid role="grid" aria-label="Company holiday dates"></div>
            </div>

            <div class="holiday-calendar__details">
                <div>
                    <div class="small fw-semibold mb-2">Selected holidays (<span data-calendar-count>0</span>/100)</div>
                    <div class="holiday-calendar__selected" data-calendar-selected></div>
                    <p class="small text-secondary mb-0" data-calendar-empty>No company holidays selected.</p>
                    <p class="small text-danger mb-0 d-none" data-calendar-limit role="alert">A maximum of 100 company holidays can be saved.</p>
                </div>
            </div>
        </div>

        @error('holidays')
            <div class="text-danger small mt-2">{{ $message }}</div>
        @enderror
        @error('dates')
            <div class="text-danger small mt-2">{{ $message }}</div>
        @enderror
    </div>
</div>

@once
    @push('styles')
        <style>
            .holiday-calendar { width: 100%; max-width: 46rem; border: 1px solid #e5e7eb; border-radius: .85rem; padding: .85rem; background: #fff; }
            .holiday-calendar__body { display: grid; grid-template-columns: 17.5rem minmax(14rem, 1fr); gap: 1rem; align-items: start; }
            .holiday-calendar__month { width: 100%; max-width: 17.5rem; }
            .holiday-calendar__details { min-width: 0; padding-left: 1rem; border-left: 1px solid #eef0f3; }
            .holiday-calendar__toolbar { display: grid; grid-template-columns: 2rem 1fr 2rem; align-items: center; gap: .4rem; margin-bottom: .5rem; }
            .holiday-calendar__toolbar .btn { width: 2rem; height: 2rem; padding: 0; }
            .holiday-calendar__weekdays, .holiday-calendar__grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .2rem; }
            .holiday-calendar__weekdays { margin-bottom: .2rem; color: #6b7280; font-size: .65rem; font-weight: 700; text-align: center; }
            .holiday-calendar__day, .holiday-calendar__blank { aspect-ratio: 1 / 1; min-height: 1.8rem; }
            .holiday-calendar__day { border: 1px solid #e5e7eb; border-radius: .4rem; background: #fff; color: #1f2937; font-size: .76rem; font-weight: 600; transition: border-color .15s ease, background-color .15s ease, color .15s ease; }
            .holiday-calendar__day:hover { border-color: var(--bs-primary); color: var(--bs-primary); }
            .holiday-calendar__day.is-today { box-shadow: inset 0 0 0 1px var(--bs-primary); }
            .holiday-calendar__day.is-holiday { border-color: var(--bs-primary); background: var(--bs-primary); color: #fff; }
            .holiday-calendar__selected { display: flex; flex-wrap: wrap; gap: .35rem; }
            .holiday-calendar__chip { display: inline-flex; align-items: center; gap: .25rem; padding: .25rem .35rem .25rem .55rem; border: 1px solid #dbeafe; border-radius: 999px; background: #eff6ff; color: #1e40af; font-size: .75rem; font-weight: 600; }
            .holiday-calendar__chip button { border: 0; background: transparent; color: inherit; line-height: 1; padding: .1rem .2rem; }
            @media (max-width: 767.98px) {
                .holiday-calendar { max-width: 20rem; }
                .holiday-calendar__body { grid-template-columns: 1fr; gap: .85rem; }
                .holiday-calendar__month { max-width: none; }
                .holiday-calendar__details { padding: .85rem 0 0; border-left: 0; border-top: 1px solid #eef0f3; }
            }
            @media (max-width: 420px) {
                .holiday-calendar { padding: .7rem; }
                .holiday-calendar__day, .holiday-calendar__blank { min-height: 1.7rem; }
            }
        </style>
    @endpush

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const calendar = document.getElementById('company-holiday-calendar');
                if (!calendar) return;

                const hiddenInput = calendar.querySelector('#holidays');
                const grid = calendar.querySelector('[data-calendar-grid]');
                const heading = calendar.querySelector('[data-calendar-heading]');
                const selectedList = calendar.querySelector('[data-calendar-selected]');
                const emptyMessage = calendar.querySelector('[data-calendar-empty]');
                const limitMessage = calendar.querySelector('[data-calendar-limit]');
                const count = calendar.querySelector('[data-calendar-count]');
                const selected = new Set(JSON.parse(calendar.dataset.holidays || '[]'));
                const today = new Date();
                let visibleMonth = new Date(today.getFullYear(), today.getMonth(), 1);

                const dateKey = (year, month, day) => {
                    const pad = value => String(value).padStart(2, '0');
                    return `${year}-${pad(month + 1)}-${pad(day)}`;
                };

                const displayDate = value => new Intl.DateTimeFormat('en-IN', {
                    day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC'
                }).format(new Date(`${value}T00:00:00Z`));

                const sync = () => {
                    const dates = Array.from(selected).sort();
                    hiddenInput.value = dates.join('\n');
                    count.textContent = dates.length;
                    selectedList.replaceChildren();
                    emptyMessage.classList.toggle('d-none', dates.length > 0);

                    dates.forEach(value => {
                        const chip = document.createElement('span');
                        chip.className = 'holiday-calendar__chip';
                        chip.append(document.createTextNode(displayDate(value)));

                        const remove = document.createElement('button');
                        remove.type = 'button';
                        remove.setAttribute('aria-label', `Remove holiday ${displayDate(value)}`);
                        remove.innerHTML = '<i class="bi bi-x" aria-hidden="true"></i>';
                        remove.addEventListener('click', () => {
                            selected.delete(value);
                            limitMessage.classList.add('d-none');
                            render();
                        });
                        chip.append(remove);
                        selectedList.append(chip);
                    });
                };

                const toggleDate = value => {
                    if (selected.has(value)) {
                        selected.delete(value);
                        limitMessage.classList.add('d-none');
                    } else if (selected.size >= 100) {
                        limitMessage.classList.remove('d-none');
                        return;
                    } else {
                        selected.add(value);
                    }
                    render();
                };

                const render = () => {
                    const year = visibleMonth.getFullYear();
                    const month = visibleMonth.getMonth();
                    const firstWeekday = (new Date(year, month, 1).getDay() + 6) % 7;
                    const daysInMonth = new Date(year, month + 1, 0).getDate();
                    const todayKey = dateKey(today.getFullYear(), today.getMonth(), today.getDate());

                    heading.textContent = new Intl.DateTimeFormat('en-IN', { month: 'long', year: 'numeric' }).format(visibleMonth);
                    grid.replaceChildren();

                    for (let index = 0; index < firstWeekday; index += 1) {
                        const blank = document.createElement('span');
                        blank.className = 'holiday-calendar__blank';
                        grid.append(blank);
                    }

                    for (let day = 1; day <= daysInMonth; day += 1) {
                        const value = dateKey(year, month, day);
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'holiday-calendar__day';
                        button.textContent = day;
                        button.setAttribute('role', 'gridcell');
                        button.setAttribute('aria-label', displayDate(value));
                        button.setAttribute('aria-pressed', selected.has(value) ? 'true' : 'false');
                        button.classList.toggle('is-holiday', selected.has(value));
                        button.classList.toggle('is-today', value === todayKey);
                        button.addEventListener('click', () => toggleDate(value));
                        grid.append(button);
                    }

                    sync();
                };

                calendar.querySelector('[data-calendar-previous]').addEventListener('click', () => {
                    visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() - 1, 1);
                    render();
                });
                calendar.querySelector('[data-calendar-next]').addEventListener('click', () => {
                    visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + 1, 1);
                    render();
                });
                calendar.querySelector('[data-calendar-today]').addEventListener('click', () => {
                    visibleMonth = new Date(today.getFullYear(), today.getMonth(), 1);
                    render();
                });

                render();
            });
        </script>
    @endpush
@endonce

// shifts section behaviour. Imported from app.js.

function parseMinutes(hhmm) {
    if (!hhmm || !hhmm.includes(':')) {
        return null;
    }
    const [hours, minutes] = hhmm.split(':').map(Number);
    if (Number.isNaN(hours) || Number.isNaN(minutes)) {
        return null;
    }
    return hours * 60 + minutes;
}

function formatDuration(totalMinutes) {
    const hours = Math.floor(totalMinutes / 60);
    const mins = totalMinutes % 60;
    if (hours > 0 && mins > 0) {
        return `${hours}h ${mins}m`;
    }
    if (hours > 0) {
        return `${hours}h`;
    }
    return `${mins}m`;
}

// Live schedule summary and branch-department filtering for create/edit/duplicate drawers.
document.querySelectorAll('form[data-shift-form]').forEach((form) => {
    const summary = form.querySelector('[data-shift-summary]');
    const startInput = form.querySelector('[data-shift-start]');
    const endInput = form.querySelector('[data-shift-end]');
    const overnightInput = form.querySelector('[data-shift-overnight]');
    const breakInput = form.querySelector('[data-shift-break]');
    const graceInput = form.querySelector('[data-shift-grace]');
    const branchSelect = form.querySelector('[data-shift-branch]');
    const deptSelect = form.querySelector('[data-shift-department]');

    const updateSummary = () => {
        if (!summary || !startInput || !endInput) {
            return;
        }
        const start = parseMinutes(startInput.value);
        const endRaw = parseMinutes(endInput.value);
        if (start === null || endRaw === null) {
            summary.textContent = 'Enter start and end times to preview schedule.';
            return;
        }

        const overnight = Boolean(overnightInput?.checked);
        const end = overnight ? endRaw + 1440 : endRaw;
        const gross = Math.max(0, end - start);
        const breakMin = Math.max(0, Number.parseInt(breakInput?.value || '0', 10) || 0);
        const graceMin = graceInput?.value !== '' && graceInput?.value !== undefined
            ? Math.max(0, Number.parseInt(graceInput.value, 10) || 0)
            : null;
        const net = Math.max(0, gross - breakMin);

        const parts = [
            `${startInput.value}–${endInput.value}${overnight ? ' (+1d)' : ''}`,
            breakMin > 0
                ? `${formatDuration(net)} work after ${breakMin}m break`
                : `${formatDuration(net)} work`,
        ];

        if (graceMin !== null) {
            parts.push(`${graceMin}m grace`);
        }

        const days = [...form.querySelectorAll('[data-shift-day]:checked')]
            .map((box) => box.dataset.dayLabel)
            .filter(Boolean);
        if (days.length > 0) {
            parts.push(days.join(', '));
        }

        summary.textContent = parts.join(' · ');
    };

    const filterDepartments = () => {
        if (!branchSelect || !deptSelect) {
            return;
        }
        const branchId = branchSelect.value;
        let selectedStillValid = false;
        [...deptSelect.options].forEach((option) => {
            if (!option.value) {
                option.hidden = false;
                return;
            }
            const matches = option.dataset.branchId === branchId;
            option.hidden = !matches;
            if (matches && option.selected) {
                selectedStillValid = true;
            }
        });
        if (!selectedStillValid && deptSelect.value !== '') {
            deptSelect.value = '';
        }
    };

    form.addEventListener('input', updateSummary);
    form.addEventListener('change', (event) => {
        if (event.target === branchSelect) {
            filterDepartments();
        }
        updateSummary();
    });

    filterDepartments();
    updateSummary();
});

// Pre-select a shift when opening the bulk-assign drawer from a shift's action menu.
document.querySelectorAll('[data-bulk-shift-id]').forEach((button) => {
    button.addEventListener('click', () => {
        const select = document.querySelector('#bulk-shift-id');
        if (!select) {
            return;
        }
        select.value = button.dataset.bulkShiftId || '';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
});

// Bulk-assign picker: filter employees by target shift compatibility, branch, department, and search.
document.querySelectorAll('form[data-shift-bulk-picker]').forEach((form) => {
    const shiftSelect = form.querySelector('[data-shift-picker-target]');
    const branchFilter = form.querySelector('[data-shift-picker-branch]');
    const deptFilter = form.querySelector('[data-shift-picker-dept]');
    const searchInput = form.querySelector('[data-picker-search]');
    const selectAll = form.querySelector('[data-picker-all]');
    const scopeLabel = form.querySelector('[data-shift-picker-scope]');
    const emptyState = form.querySelector('[data-picker-empty]');
    const countLabel = form.querySelector('[data-picker-count]');
    const submitButton = form.querySelector('[data-picker-submit]');
    const rows = [...form.querySelectorAll('[data-picker-row]')];

    const filterRows = () => {
        const selectedOption = shiftSelect?.selectedOptions[0];
        const shiftBranch = selectedOption?.dataset.branchId || '';
        const shiftDept = selectedOption?.dataset.departmentId || '';
        const chosenBranch = branchFilter?.value || '';
        const chosenDept = deptFilter?.value || '';
        const term = (searchInput?.value || '').trim().toLowerCase();

        if (scopeLabel && selectedOption) {
            scopeLabel.textContent = shiftDept ? 'Filtered to shift branch & dept' : 'Filtered to shift branch';
        }

        let visibleCount = 0;
        rows.forEach((row) => {
            const rowBranch = row.dataset.branchId || '';
            const rowDept = row.dataset.departmentId || '';
            const matchesShift = (!shiftBranch || rowBranch === shiftBranch)
                && (!shiftDept || rowDept === shiftDept);
            const matchesBranch = !chosenBranch || rowBranch === chosenBranch;
            const matchesDept = !chosenDept || rowDept === chosenDept;
            const matchesSearch = term === '' || (row.dataset.search || '').includes(term);

            const visible = matchesShift && matchesBranch && matchesDept && matchesSearch;
            row.hidden = !visible;
            if (!visible) {
                const checkbox = row.querySelector('input[type="checkbox"]');
                if (checkbox?.checked) {
                    checkbox.checked = false;
                }
            } else {
                visibleCount++;
            }
        });

        if (emptyState) {
            emptyState.hidden = visibleCount > 0 || rows.length === 0;
        }

        const visibleBoxes = rows
            .filter((row) => !row.hidden)
            .map((row) => row.querySelector('input[type="checkbox"]'))
            .filter((box) => box && !box.disabled);
        const checkedCount = visibleBoxes.filter((box) => box.checked).length;

        if (countLabel) {
            countLabel.textContent = checkedCount === 0 ? 'None selected' : `${checkedCount} selected`;
        }
        if (submitButton) {
            submitButton.disabled = checkedCount === 0;
            submitButton.textContent = checkedCount === 0 ? 'Assign' : `Assign ${checkedCount}`;
        }
        if (selectAll) {
            selectAll.checked = visibleBoxes.length > 0 && visibleBoxes.every((box) => box.checked);
            selectAll.indeterminate = !selectAll.checked && visibleBoxes.some((box) => box.checked);
        }
    };

    const filterDeptOptions = () => {
        if (!branchFilter || !deptFilter) {
            return;
        }
        const branchId = branchFilter.value;
        [...deptFilter.options].forEach((option) => {
            if (!option.value) {
                option.hidden = false;
                return;
            }
            option.hidden = branchId !== '' && option.dataset.branchId !== branchId;
        });
        if (deptFilter.selectedOptions[0]?.hidden) {
            deptFilter.value = '';
        }
    };

    shiftSelect?.addEventListener('change', filterRows);
    branchFilter?.addEventListener('change', () => {
        filterDeptOptions();
        filterRows();
    });
    deptFilter?.addEventListener('change', filterRows);
    searchInput?.addEventListener('input', () => window.setTimeout(filterRows, 0));

    filterDeptOptions();
    filterRows();
});

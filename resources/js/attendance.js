// Attendance section behaviour. Imported from app.js.

// 1. Manual adjustment drawer (works from daily index, monthly log, and employee card).
const adjustDialog = document.querySelector('[data-adjust-dialog]');
if (adjustDialog) {
    const form = adjustDialog.querySelector('[data-adjust-form]');
    const subtitle = adjustDialog.querySelector('[data-adjust-subtitle]');
    const statusSelect = adjustDialog.querySelector('[data-adjust-status]');
    const inInput = adjustDialog.querySelector('[data-adjust-in]');
    const outInput = adjustDialog.querySelector('[data-adjust-out]');
    const noteInput = adjustDialog.querySelector('[data-adjust-note]');
    const reasonInput = adjustDialog.querySelector('[data-adjust-reason]');

    const openAdjustDrawer = (btn) => {
        if (!form) return;
        form.action = btn.dataset.action || '#';
        if (subtitle) subtitle.textContent = btn.dataset.subtitle || '';
        const branchId = btn.dataset.branch || '';
        if (statusSelect) {
            [...statusSelect.options].forEach((opt) => {
                opt.hidden = branchId !== '' && opt.dataset.branch !== branchId;
            });
            statusSelect.value = btn.dataset.status || '';
        }
        if (inInput) inInput.value = btn.dataset.in || '';
        if (outInput) outInput.value = btn.dataset.out || '';
        if (noteInput) noteInput.value = btn.dataset.note || '';
        if (reasonInput) reasonInput.value = '';
        adjustDialog.showModal();
        reasonInput?.focus();
    };

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-adjust-open]');
        if (btn) openAdjustDrawer(btn);
    });

    adjustDialog.querySelectorAll('[data-adjust-preset]').forEach((chip) => {
        chip.addEventListener('click', () => {
            if (!reasonInput) return;
            reasonInput.value = chip.dataset.adjustPreset || '';
            reasonInput.focus();
        });
    });
}

// 2. Daily register bulk selection.
const selectAllBox = document.querySelector('[data-att-select-all]');
const rowBoxes = [...document.querySelectorAll('[data-att-check]')];
const bulkBar = document.querySelector('[data-att-bulk-bar]');
const bulkCount = document.querySelector('[data-att-bulk-count]');
const bulkForms = [...document.querySelectorAll('form[data-att-bulk-form]')];

if (rowBoxes.length > 0 && bulkBar) {
    const syncBulk = () => {
        const selected = rowBoxes.filter((b) => b.checked).map((b) => b.value);
        bulkBar.hidden = selected.length === 0;
        if (bulkCount) bulkCount.textContent = String(selected.length);
        if (selectAllBox) {
            selectAllBox.checked = selected.length === rowBoxes.length;
            selectAllBox.indeterminate = selected.length > 0 && selected.length < rowBoxes.length;
        }
        bulkForms.forEach((form) => {
            const container = form.querySelector('[data-att-bulk-inputs]');
            if (!container) return;
            container.innerHTML = '';
            selected.forEach((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'record_ids[]';
                input.value = id;
                container.appendChild(input);
            });
        });
    };

    selectAllBox?.addEventListener('change', () => {
        rowBoxes.forEach((b) => { b.checked = selectAllBox.checked; });
        syncBulk();
    });
    rowBoxes.forEach((b) => b.addEventListener('change', syncBulk));
    syncBulk();
}

// 3. Employee Attendance Card drawer on Analytics & Reports.
const empDrawer = document.getElementById('employee-attendance-drawer');
const empDrawerBody = empDrawer?.querySelector('[data-emp-card-body]');
if (empDrawer && empDrawerBody) {
    document.querySelectorAll('[data-emp-card-url]').forEach((row) => {
        row.addEventListener('click', (e) => {
            if (e.target.closest('a, button, input, select')) return;
            const url = row.dataset.empCardUrl;
            if (!url) return;
            empDrawerBody.innerHTML = '<p class="py-12 text-center text-sm text-ink-soft">Loading employee attendance card…</p>';
            empDrawer.showModal();
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then((res) => {
                    if (!res.ok) throw new Error('Could not load attendance card.');
                    return res.text();
                })
                .then((html) => {
                    empDrawerBody.innerHTML = html;
                })
                .catch((err) => {
                    empDrawerBody.innerHTML = `<p class="py-12 text-center text-sm text-red-700">${err.message}</p>`;
                });
        });
    });
}

// Employees section behaviour. Imported from app.js.

// 1. Auto-submit checkboxes in filter bars (selects & search are handled in app.js).
document.querySelectorAll('form[data-auto-submit] input[type="checkbox"][data-auto-submit-check]').forEach((checkbox) => {
    checkbox.addEventListener('change', () => checkbox.form?.requestSubmit());
});

// 2. In-page employee detail drawer (click any row or link to open in the same tab).
const employeeDrawer = document.getElementById('employee-drawer');
const employeeDrawerBody = employeeDrawer?.querySelector('[data-employee-drawer-body]');

function wireDrawerTabs(container) {
    const tabs = [...container.querySelectorAll('[data-drawer-tab]')];
    const panels = [...container.querySelectorAll('[data-drawer-panel]')];
    if (tabs.length === 0) {
        return;
    }

    const activate = (key) => {
        tabs.forEach((tab) => {
            const active = tab.dataset.drawerTab === key;
            tab.setAttribute('aria-selected', String(active));
            tab.classList.toggle('border-hazri-700', active);
            tab.classList.toggle('text-ink', active);
            tab.classList.toggle('border-transparent', !active);
            tab.classList.toggle('text-ink-soft', !active);
        });
        panels.forEach((panel) => {
            panel.hidden = panel.dataset.drawerPanel !== key;
        });
    };

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => activate(tab.dataset.drawerTab));
    });
}

let activeFetchController = null;

async function openEmployeeDrawer(url, employeeId) {
    if (!employeeDrawer || !employeeDrawerBody) {
        return;
    }

    activeFetchController?.abort();
    activeFetchController = new AbortController();

    employeeDrawerBody.innerHTML = `
        <div class="flex h-full flex-col">
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <p class="text-sm font-semibold text-ink-soft">Loading employee record…</p>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                </button>
            </header>
            <div class="space-y-3 p-5">
                <div class="h-5 w-48 animate-pulse rounded bg-slate-200"></div>
                <div class="h-4 w-72 animate-pulse rounded bg-slate-100"></div>
                <div class="mt-6 h-40 w-full animate-pulse rounded-xl bg-slate-100"></div>
            </div>
        </div>
    `;
    employeeDrawerBody.querySelector('[data-dialog-close]')?.addEventListener('click', () => employeeDrawer.close());

    if (!employeeDrawer.open) {
        employeeDrawer.showModal();
    }

    if (employeeId) {
        const hash = `#employee-${employeeId}`;
        if (window.location.hash !== hash) {
            history.replaceState(null, '', hash);
        }
    }

    try {
        const response = await fetch(url, {
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: activeFetchController.signal,
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        employeeDrawerBody.innerHTML = await response.text();
        employeeDrawerBody.querySelectorAll('[data-dialog-close]').forEach((button) => {
            button.addEventListener('click', () => employeeDrawer.close());
        });
        wireDrawerTabs(employeeDrawerBody);
        employeeDrawerBody.querySelector('[data-dialog-close]')?.focus({ preventScroll: true });
    } catch (error) {
        if (error.name === 'AbortError') {
            return;
        }
        employeeDrawerBody.innerHTML = `
            <div class="flex h-full flex-col">
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <h2 class="text-base font-semibold text-ink">Unable to load employee</h2>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>
                <div class="p-5 text-sm text-ink-soft">
                    Could not load this employee record. Please refresh the page and try again.
                </div>
            </div>
        `;
        employeeDrawerBody.querySelector('[data-dialog-close]')?.addEventListener('click', () => employeeDrawer.close());
    }
}

if (employeeDrawer) {
    employeeDrawer.addEventListener('close', () => {
        if (/^#employee-\d+$/.test(window.location.hash)) {
            history.replaceState(null, '', window.location.pathname + window.location.search);
        }
    });

    document.querySelectorAll('[data-employee-row]').forEach((row) => {
        row.addEventListener('click', (event) => {
            if (event.target.closest('[data-row-ignore], input, button, label')) {
                return;
            }
            const link = event.target.closest('a[data-employee-open]');
            if (link && (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0)) {
                return;
            }
            event.preventDefault();
            openEmployeeDrawer(row.dataset.drawerUrl, row.dataset.employeeId);
        });
    });

    const hashMatch = window.location.hash.match(/^#employee-(\d+)$/);
    if (hashMatch) {
        const id = hashMatch[1];
        const row = document.querySelector(`[data-employee-row][data-employee-id="${id}"]`);
        const url = row ? row.dataset.drawerUrl : `/employees/${id}/drawer`;
        openEmployeeDrawer(url, id);
    }
}

// 3. Bulk selection and sticky action bar.
const bulkBar = document.querySelector('[data-bulk-bar]');
const bulkAll = document.querySelector('[data-bulk-all]');
const bulkCheckboxes = [...document.querySelectorAll('[data-bulk-checkbox]')];
const bulkCount = document.querySelector('[data-bulk-count]');
const bulkClear = document.querySelector('[data-bulk-clear]');

function selectedEmployeeIds() {
    return bulkCheckboxes.filter((box) => box.checked).map((box) => box.value);
}

function refreshBulkBar() {
    if (!bulkBar || bulkCheckboxes.length === 0) {
        return;
    }
    const ids = selectedEmployeeIds();
    const count = ids.length;
    if (bulkCount) {
        bulkCount.textContent = String(count);
    }
    bulkBar.hidden = count === 0;

    if (bulkAll) {
        bulkAll.checked = count > 0 && count === bulkCheckboxes.length;
        bulkAll.indeterminate = count > 0 && count < bulkCheckboxes.length;
    }
}

function populateBulkInputs(form, paramName) {
    const container = form.querySelector('[data-bulk-inputs]');
    if (!container) {
        return;
    }
    container.innerHTML = '';
    selectedEmployeeIds().forEach((id) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = paramName;
        input.value = id;
        container.appendChild(input);
    });
}

if (bulkBar && bulkCheckboxes.length > 0) {
    bulkAll?.addEventListener('change', () => {
        bulkCheckboxes.forEach((box) => {
            box.checked = bulkAll.checked;
        });
        refreshBulkBar();
    });

    bulkCheckboxes.forEach((box) => {
        box.addEventListener('change', refreshBulkBar);
    });

    bulkClear?.addEventListener('click', () => {
        bulkCheckboxes.forEach((box) => {
            box.checked = false;
        });
        refreshBulkBar();
    });

    document.querySelectorAll('[data-bulk-action-form]').forEach((form) => {
        form.addEventListener('submit', () => populateBulkInputs(form, 'employee_ids[]'));
    });

    document.querySelectorAll('[data-bulk-export-form]').forEach((form) => {
        form.addEventListener('submit', () => populateBulkInputs(form, 'ids[]'));
    });

    refreshBulkBar();
}

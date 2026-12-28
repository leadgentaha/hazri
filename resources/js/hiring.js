// Hiring section behaviour: bulk select, candidate detail drawer, branch-department filtering, budget expense drawer.

function wireBranchDepartmentScope(root = document) {
    root.querySelectorAll('[data-branch-dept-scope]').forEach((scope) => {
        if (scope.dataset.branchDeptWired !== undefined) {
            return;
        }
        scope.dataset.branchDeptWired = '';

        const branchSelect = scope.querySelector('[data-branch-select]');
        const deptSelect = scope.querySelector('[data-department-select]');
        if (!branchSelect || !deptSelect) {
            return;
        }

        const sync = () => {
            const branchId = branchSelect.value;
            let selectedStillValid = deptSelect.value === '';

            [...deptSelect.options].forEach((option) => {
                if (!option.value) {
                    option.hidden = false;
                    option.disabled = false;
                    return;
                }
                const matches = !option.dataset.branch || !branchId || option.dataset.branch === branchId;
                option.hidden = !matches;
                option.disabled = !matches;
                if (matches && option.value === deptSelect.value) {
                    selectedStillValid = true;
                }
            });

            if (!selectedStillValid) {
                deptSelect.value = '';
            }
        };

        branchSelect.addEventListener('change', sync);
        sync();
    });
}

function wireCandidateDrawerBody(drawer, container) {
    container.querySelectorAll('[data-dialog-close]').forEach((btn) => {
        btn.addEventListener('click', () => drawer.close());
    });

    const toggleEdit = container.querySelector('[data-toggle-edit]');
    const editPanel = container.querySelector('[data-candidate-edit-panel]');
    if (toggleEdit && editPanel) {
        toggleEdit.addEventListener('click', () => {
            const isHidden = editPanel.hidden;
            editPanel.hidden = !isHidden;
            toggleEdit.textContent = isHidden ? 'Hide edit' : 'Edit details';
        });
    }

    wireBranchDepartmentScope(container);
}

// Bulk select & sticky action bar.
const bulkScope = document.querySelector('[data-hiring-bulk-scope]');
const bulkBar = document.querySelector('[data-bulk-bar]');

if (bulkScope && bulkBar) {
    const selectAll = bulkScope.querySelector('[data-bulk-all]');
    const items = [...bulkScope.querySelectorAll('[data-bulk-item]')];
    const countEl = bulkBar.querySelector('[data-bulk-count]');
    const clearBtn = bulkBar.querySelector('[data-bulk-clear]');
    const exportLink = bulkBar.querySelector('[data-bulk-export]');
    const bulkForms = [...bulkBar.querySelectorAll('[data-bulk-form]')];

    const refreshBulk = () => {
        const selected = items.filter((box) => box.checked).map((box) => box.value);
        const total = selected.length;

        bulkBar.hidden = total === 0;
        if (countEl) {
            countEl.textContent = String(total);
        }

        if (selectAll) {
            selectAll.checked = items.length > 0 && total === items.length;
            selectAll.indeterminate = total > 0 && total < items.length;
        }

        bulkForms.forEach((form) => {
            const holder = form.querySelector('[data-bulk-inputs]');
            if (!holder) {
                return;
            }
            holder.innerHTML = '';
            selected.forEach((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'candidate_ids[]';
                input.value = id;
                holder.appendChild(input);
            });
        });

        if (exportLink) {
            const base = new URL(exportLink.dataset.bulkExport, window.location.origin);
            if (selected.length > 0) {
                base.searchParams.set('ids', selected.join(','));
            } else {
                base.searchParams.delete('ids');
            }
            exportLink.href = base.pathname + base.search;
        }
    };

    selectAll?.addEventListener('change', () => {
        items.forEach((box) => {
            box.checked = selectAll.checked;
        });
        refreshBulk();
    });

    items.forEach((box) => box.addEventListener('change', refreshBulk));

    clearBtn?.addEventListener('click', () => {
        items.forEach((box) => {
            box.checked = false;
        });
        refreshBulk();
    });

    refreshBulk();
}

// Candidate detail drawer (fetchable partial).
const detailDrawer = document.getElementById('candidate-detail-drawer');
const detailContainer = detailDrawer?.querySelector('[data-candidate-drawer-content]');

if (detailDrawer && detailContainer) {
    wireCandidateDrawerBody(detailDrawer, detailContainer);

    document.querySelectorAll('[data-candidate-open]').forEach((trigger) => {
        trigger.addEventListener('click', async () => {
            const url = trigger.dataset.candidateOpen;
            if (!url) {
                return;
            }
            detailContainer.innerHTML = '<div class="flex h-full items-center justify-center p-6 text-sm text-ink-soft">Loading candidate details…</div>';
            detailDrawer.showModal();

            try {
                const response = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                detailContainer.innerHTML = await response.text();
                wireCandidateDrawerBody(detailDrawer, detailContainer);
                detailContainer.querySelector('button, select, input, a')?.focus();
            } catch {
                detailContainer.innerHTML = '<div class="flex h-full flex-col items-center justify-center gap-3 p-6 text-center text-sm text-ink-soft"><p>Could not load candidate details.</p><button type="button" data-dialog-close class="btn btn-quiet">Close</button></div>';
                wireCandidateDrawerBody(detailDrawer, detailContainer);
            }
        });
    });
}

// Budget expense drawer.
const expenseDrawer = document.getElementById('budget-expense-drawer');
const expenseForm = expenseDrawer?.querySelector('[data-budget-expense-form]');
const expenseSubtitle = expenseDrawer?.querySelector('[data-budget-expense-subtitle]');
const expenseDate = expenseForm?.querySelector('input[name="incurred_on"]');

if (expenseDrawer && expenseForm) {
    document.querySelectorAll('[data-budget-expense-open]').forEach((button) => {
        button.addEventListener('click', () => {
            expenseForm.action = button.dataset.budgetAction || '';
            if (expenseSubtitle) {
                expenseSubtitle.textContent = button.dataset.budgetTitle || '';
            }
            if (expenseDate) {
                expenseDate.min = button.dataset.budgetMin || '';
                expenseDate.max = button.dataset.budgetMax || '';
                expenseDate.value = button.dataset.budgetMin || '';
            }
            expenseDrawer.showModal();
            expenseForm.querySelector('select, input:not([type="hidden"])')?.focus();
        });
    });
}

wireBranchDepartmentScope(document);

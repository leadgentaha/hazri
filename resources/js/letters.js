// HR letters section behaviour. Imported from app.js.

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

// 1. Issue letter drawer: employee search, live preview, document number hint.
document.querySelectorAll('form[data-issue-form]').forEach((form) => {
    const empSearch = form.querySelector('[data-emp-search]');
    const empRows = [...form.querySelectorAll('[data-emp-row]')];
    const empCount = form.querySelector('[data-emp-count]');
    const empEmpty = form.querySelector('[data-emp-empty]');
    const numberInput = form.querySelector('[data-number-input]');
    const numberHint = form.querySelector('[data-number-hint]');
    const summary = form.querySelector('[data-issue-summary]');

    const previewEmpty = form.querySelector('[data-preview-empty]');
    const previewContent = form.querySelector('[data-preview-content]');
    const previewStatus = form.querySelector('[data-preview-status]');
    const previewWarnings = form.querySelector('[data-preview-warnings]');
    const previewMessage = form.querySelector('[data-preview-message]');
    const pvFields = Object.fromEntries([...form.querySelectorAll('[data-pv]')].map((el) => [el.dataset.pv, el]));

    let nextNumbers = {};
    try {
        nextNumbers = JSON.parse(form.dataset.nextNumbers || '{}');
    } catch {
        nextNumbers = {};
    }

    empSearch?.addEventListener('input', () => {
        const term = empSearch.value.trim().toLowerCase();
        let visible = 0;
        empRows.forEach((row) => {
            const match = term === '' || (row.dataset.search || '').includes(term);
            row.hidden = !match;
            if (match) visible++;
        });
        if (empEmpty) empEmpty.hidden = visible > 0 || empRows.length === 0;
        if (empCount) empCount.textContent = `${visible} ${visible === 1 ? 'person' : 'people'}`;
    });

    const selectedEmp = () => form.querySelector('input[name="employee_id"]:checked');
    const selectedTpl = () => form.querySelector('input[name="template_id"]:checked');

    const updateNumberHint = () => {
        const tpl = selectedTpl();
        const type = tpl?.dataset.type;
        const suggested = type && nextNumbers[type] ? nextNumbers[type] : '';
        if (numberInput && suggested) {
            numberInput.placeholder = suggested + ' (automatic)';
        }
        if (numberHint) {
            numberHint.textContent = suggested
                ? `Leave blank to use ${suggested} automatically.`
                : 'Leave blank to use the next number in sequence.';
        }
    };

    const updateSummary = () => {
        if (!summary) return;
        const emp = selectedEmp()?.dataset.label;
        const tpl = selectedTpl()?.dataset.label;
        summary.textContent = emp && tpl ? `${tpl} for ${emp}` : 'Select an employee and a template to preview.';
    };

    let previewTimer = null;
    let controller = null;

    const refreshPreview = () => {
        updateNumberHint();
        updateSummary();
        const emp = selectedEmp()?.value;
        const tpl = selectedTpl()?.value;
        const date = form.querySelector('input[name="issued_on"]')?.value;
        const num = numberInput?.value?.trim() || '';

        if (!emp || !tpl || !date) {
            if (previewEmpty) previewEmpty.hidden = false;
            if (previewContent) previewContent.hidden = true;
            if (previewWarnings) previewWarnings.hidden = true;
            if (previewStatus) previewStatus.textContent = '';
            return;
        }

        if (previewStatus) previewStatus.textContent = 'Updating…';
        controller?.abort();
        controller = new AbortController();

        fetch(form.dataset.previewUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                employee_id: Number(emp),
                template_id: Number(tpl),
                issued_on: date,
                document_number: num || null,
            }),
            signal: controller.signal,
        })
            .then(async (res) => {
                const payload = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const msg = payload?.errors?.template_id?.[0] || payload?.message || 'Could not render preview.';
                    throw new Error(msg);
                }
                return payload;
            })
            .then((data) => {
                if (previewEmpty) previewEmpty.hidden = true;
                if (previewContent) previewContent.hidden = false;
                if (previewStatus) previewStatus.textContent = 'Ready';

                Object.entries(pvFields).forEach(([key, el]) => {
                    el.textContent = data[key] || '';
                });

                if (previewWarnings) {
                    previewWarnings.innerHTML = '';
                    if (Array.isArray(data.previous) && data.previous.length > 0) {
                        const box = document.createElement('p');
                        box.className = 'rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900';
                        box.textContent = `Previously issued for this employee: ${data.previous.join(', ')}.`;
                        previewWarnings.appendChild(box);
                        previewWarnings.hidden = false;
                    } else {
                        previewWarnings.hidden = true;
                    }
                }
            })
            .catch((err) => {
                if (err.name === 'AbortError') return;
                if (previewEmpty) previewEmpty.hidden = false;
                if (previewContent) previewContent.hidden = true;
                if (previewStatus) previewStatus.textContent = 'Attention needed';
                if (previewMessage) previewMessage.textContent = err.message;
            });
    };

    form.addEventListener('change', (e) => {
        if (e.target.matches('input[name="employee_id"], input[name="template_id"], input[name="issued_on"]')) {
            refreshPreview();
        }
    });
    numberInput?.addEventListener('input', () => {
        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(refreshPreview, 250);
    });

    if (selectedEmp() && selectedTpl()) {
        refreshPreview();
    } else {
        updateNumberHint();
        updateSummary();
    }
});

// 2. Revoke letter modal: populate target URL, letter ID, label & quick reasons.
const revokeDialog = document.querySelector('[data-revoke-dialog]');
if (revokeDialog) {
    const revokeForm = revokeDialog.querySelector('form');
    const idInput = revokeDialog.querySelector('[data-revoke-id-input]');
    const labelEl = revokeDialog.querySelector('[data-revoke-label]');
    const reasonEl = revokeDialog.querySelector('textarea[name="reason"]');

    document.querySelectorAll('[data-revoke]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (revokeForm) revokeForm.action = btn.dataset.revoke;
            if (idInput) idInput.value = btn.dataset.revokeId || '';
            if (labelEl) labelEl.textContent = btn.dataset.revokeLabel || '';
            if (reasonEl) reasonEl.value = '';
            revokeDialog.showModal();
            reasonEl?.focus();
        });
    });

    revokeDialog.querySelectorAll('[data-reason]').forEach((chip) => {
        chip.addEventListener('click', () => {
            if (!reasonEl) return;
            reasonEl.value = chip.dataset.reason || '';
            reasonEl.focus();
        });
    });
}

// 3. Templates page: editor drawer, starter wording, placeholder chips & live sample preview.
const templateDialog = document.getElementById('template-editor');
const templateForm = document.querySelector('form[data-template-form]');
if (templateDialog && templateForm) {
    let starters = {};
    let samples = {};
    try {
        starters = JSON.parse(templateForm.dataset.starters || '{}');
        samples = JSON.parse(templateForm.dataset.samples || '{}');
    } catch {
        starters = {};
        samples = {};
    }

    const heading = templateDialog.querySelector('[data-tpl-heading]');
    const nameInput = templateForm.querySelector('input[name="name"]');
    const typeSelect = templateForm.querySelector('select[name="letter_type"]');
    const sigNameInput = templateForm.querySelector('input[name="signatory_name"]');
    const sigTitleInput = templateForm.querySelector('input[name="signatory_title"]');
    const bodyInput = templateForm.querySelector('textarea[name="body"]');
    const pvName = templateForm.querySelector('[data-tpl-pv="name"]');
    const pvBody = templateForm.querySelector('[data-tpl-pv="body"]');
    const pvSigName = templateForm.querySelector('[data-tpl-pv="signatory_name"]');
    const pvSigTitle = templateForm.querySelector('[data-tpl-pv="signatory_title"]');

    const renderSample = () => {
        if (pvName) pvName.textContent = nameInput?.value.trim() || 'Template title';
        if (pvSigName) pvSigName.textContent = sigNameInput?.value.trim() || '';
        if (pvSigTitle) pvSigTitle.textContent = sigTitleInput?.value.trim() || '';
        if (pvBody && bodyInput) {
            pvBody.textContent = bodyInput.value.replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (match, key) =>
                Object.prototype.hasOwnProperty.call(samples, key) ? samples[key] : match
            );
        }
    };

    document.querySelectorAll('[data-template-new]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (heading) heading.textContent = 'Create letter template';
            if (nameInput) nameInput.value = '';
            if (typeSelect) typeSelect.value = 'experience';
            if (sigNameInput) sigNameInput.value = '';
            if (sigTitleInput) sigTitleInput.value = '';
            if (bodyInput) bodyInput.value = starters.experience?.body || '';
            renderSample();
            templateDialog.showModal();
            nameInput?.focus();
        });
    });

    document.querySelectorAll('[data-template-edit]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (heading) heading.textContent = `New version of ${btn.dataset.name || 'template'}`;
            if (nameInput) nameInput.value = btn.dataset.name || '';
            if (typeSelect) typeSelect.value = btn.dataset.type || 'experience';
            if (sigNameInput) sigNameInput.value = btn.dataset.signatoryName || '';
            if (sigTitleInput) sigTitleInput.value = btn.dataset.signatoryTitle || '';
            if (bodyInput) bodyInput.value = btn.dataset.body || '';
            renderSample();
            templateDialog.showModal();
            bodyInput?.focus();
        });
    });

    templateForm.querySelector('[data-load-starter]')?.addEventListener('click', () => {
        const starter = starters[typeSelect?.value || 'other'];
        if (!starter || !bodyInput) return;
        if (nameInput && nameInput.value.trim() === '' && starter.name) {
            nameInput.value = starter.name;
        }
        bodyInput.value = starter.body || '';
        renderSample();
        bodyInput.focus();
    });

    templateForm.querySelectorAll('[data-insert-placeholder]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!bodyInput) return;
            const token = btn.dataset.insertPlaceholder || '';
            const start = bodyInput.selectionStart ?? bodyInput.value.length;
            const end = bodyInput.selectionEnd ?? start;
            bodyInput.value = bodyInput.value.slice(0, start) + token + bodyInput.value.slice(end);
            bodyInput.setSelectionRange(start + token.length, start + token.length);
            bodyInput.focus();
            renderSample();
        });
    });

    templateForm.addEventListener('input', renderSample);
    renderSample();
}

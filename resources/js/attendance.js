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
                opt.hidden = Boolean(opt.dataset.branch && branchId !== '' && opt.dataset.branch !== branchId);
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

// 4. ZKTeco Devices: PC Ethernet Bridge detection, test connection, pull & drawer.
const bridgeStatusEl = document.querySelector('[data-bridge-status]');
if (bridgeStatusEl) {
    const BRIDGE_URL = 'http://127.0.0.1:4375';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const bridgePayloadWrap = document.querySelector('[data-bridge-devices]');
    const checkBridge = () => {
        fetch(`${BRIDGE_URL}/health`)
            .then((r) => (r.ok ? r.json() : Promise.reject()))
            .then(() => {
                bridgeStatusEl.textContent = 'PC Bridge connected · Auto-sync 1h';
                bridgeStatusEl.className = 'stamp stamp-done shrink-0';
                if (bridgePayloadWrap) {
                    const devices = JSON.parse(bridgePayloadWrap.dataset.bridgeDevices || '[]');
                    if (devices.length) {
                        fetch(`${BRIDGE_URL}/register`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ devices }),
                        }).catch(() => {});
                    }
                }
            })
            .catch(() => {
                bridgeStatusEl.textContent = 'PC Bridge not running';
                bridgeStatusEl.className = 'stamp stamp-waiting shrink-0';
            });
    };
    checkBridge();

    const showFeedback = (id, text, ok) => {
        const el = document.querySelector(`[data-device-feedback="${id}"]`);
        if (!el) return;
        el.textContent = text;
        el.className = `mt-2 rounded-lg px-3 py-2 text-xs ${ok ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800'}`;
        el.classList.remove('hidden');
    };

    document.querySelectorAll('[data-device-test]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            const orig = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Testing…';
            try {
                const useBridge = btn.dataset.mode === 'bridge';
                const res = await fetch(useBridge ? `${BRIDGE_URL}/test` : btn.dataset.testUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', ...(useBridge ? {} : { 'X-CSRF-TOKEN': csrfToken }) },
                    body: useBridge ? JSON.stringify({ ip: btn.dataset.ip, port: Number(btn.dataset.port), comm_key: Number(btn.dataset.commKey || 0) }) : '{}',
                });
                const data = await res.json().catch(() => ({}));
                showFeedback(id, data.message || (res.ok ? 'Connected.' : 'Could not connect.'), res.ok && data.ok !== false);
            } catch {
                showFeedback(id, btn.dataset.mode === 'bridge' ? 'PC Bridge is not running on this PC. Download and run hazri-zkteco-bridge.mjs first.' : 'Network error.', false);
            } finally {
                btn.disabled = false;
                btn.textContent = orig;
            }
        });
    });

    const pullSingleDevice = async (btn) => {
        const id = btn.dataset.id;
        const orig = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Pulling…';
        try {
            if (btn.dataset.mode === 'bridge') {
                const bRes = await fetch(`${BRIDGE_URL}/pull`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ ip: btn.dataset.ip, port: Number(btn.dataset.port), comm_key: Number(btn.dataset.commKey || 0) }),
                });
                const bData = await bRes.json().catch(() => ({}));
                if (!bRes.ok || !bData.ok) throw new Error(bData.message || 'Could not pull from ZKTeco device via PC Bridge.');

                const filteredPunches = (bData.punches || []).filter((p) => String(p.punched_at || '') >= '2026-12-01');
                const chunkSize = 2000;
                const batches = filteredPunches.length
                    ? Array.from({ length: Math.ceil(filteredPunches.length / chunkSize) }, (_, idx) => filteredPunches.slice(idx * chunkSize, (idx + 1) * chunkSize))
                    : [[]];

                let totalReceived = 0;
                let totalCreated = 0;
                let totalUpdated = 0;

                for (let idx = 0; idx < batches.length; idx++) {
                    if (batches.length > 1) {
                        btn.textContent = `Syncing ${idx + 1}/${batches.length}…`;
                    }
                    const iRes = await fetch(btn.dataset.ingestUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                        body: JSON.stringify({ serial_number: bData.serial_number, punches: batches[idx] }),
                    });
                    const iData = await iRes.json().catch(() => ({}));
                    if (!iRes.ok || !iData.ok) throw new Error(iData.message || 'Failed to save punches to Hazri.');
                    totalReceived += Number(iData.summary?.received || 0);
                    totalCreated += Number(iData.summary?.attendance_created || 0);
                    totalUpdated += Number(iData.summary?.attendance_updated || 0);
                }

                showFeedback(id, `${totalReceived} punch(es) synced · ${totalCreated} created, ${totalUpdated} updated.`, true);
                return true;
            } else {
                const res = await fetch(btn.dataset.pullUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) throw new Error(data.message || 'Could not reach ZKTeco device.');
                showFeedback(id, `${data.summary.received} punch(es) pulled · ${data.summary.attendance_created} created, ${data.summary.attendance_updated} updated.`, true);
                return true;
            }
        } catch (err) {
            showFeedback(id, err.message, false);
            return false;
        } finally {
            btn.disabled = false;
            btn.textContent = orig;
        }
    };

    document.querySelectorAll('[data-device-pull]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (await pullSingleDevice(btn)) {
                window.setTimeout(() => window.location.reload(), 900);
            }
        });
    });

    const pullAllBtn = document.querySelector('[data-device-pull-all]');
    if (pullAllBtn) {
        pullAllBtn.addEventListener('click', async () => {
            const buttons = Array.from(document.querySelectorAll('[data-device-pull]'));
            if (!buttons.length) return;
            const orig = pullAllBtn.textContent;
            pullAllBtn.disabled = true;
            let okCount = 0;
            for (let i = 0; i < buttons.length; i++) {
                pullAllBtn.textContent = `Pulling ${i + 1}/${buttons.length}…`;
                if (await pullSingleDevice(buttons[i])) okCount++;
            }
            pullAllBtn.disabled = false;
            pullAllBtn.textContent = orig;
            if (okCount > 0) {
                window.setTimeout(() => window.location.reload(), 1000);
            }
        });
    }

    const devDialog = document.getElementById('device-drawer');
    const devForm = devDialog?.querySelector('[data-device-form]');
    if (devDialog && devForm) {
        const heading = devDialog.querySelector('[data-device-heading]');
        const methodInput = devDialog.querySelector('[data-device-method]');
        const activeWrap = devDialog.querySelector('[data-device-active-wrap]');

        document.querySelectorAll('[data-device-new]').forEach((btn) => {
            btn.addEventListener('click', () => {
                devForm.action = devForm.dataset.storeUrl;
                if (methodInput) methodInput.value = 'POST';
                if (heading) heading.textContent = 'Add ZKTeco device';
                devForm.querySelector('[name="name"]').value = '';
                const serialEl = devForm.querySelector('[name="serial_number"]');
                if (serialEl) serialEl.value = '';
                devForm.querySelector('[name="ip_address"]').value = '192.168.1.201';
                devForm.querySelector('[name="port"]').value = '4370';
                devForm.querySelector('[name="protocol"]').value = 'tcp';
                devForm.querySelector('[name="comm_key"]').value = '0';
                devForm.querySelector('[name="connection_mode"]').value = 'bridge';
                devForm.querySelector('[name="default_shift_id"]').value = '';
                devForm.querySelector('[name="auto_create_attendance"]').checked = true;
                if (activeWrap) activeWrap.hidden = true;
                devDialog.showModal();
            });
        });

        document.querySelectorAll('[data-device-edit]').forEach((btn) => {
            btn.addEventListener('click', () => {
                devForm.action = btn.dataset.action;
                if (methodInput) methodInput.value = 'PATCH';
                if (heading) heading.textContent = `Edit ${btn.dataset.name}`;
                devForm.querySelector('[name="branch_id"]').value = btn.dataset.branch || '';
                devForm.querySelector('[name="name"]').value = btn.dataset.name || '';
                const serialEl = devForm.querySelector('[name="serial_number"]');
                if (serialEl) serialEl.value = btn.dataset.serial || '';
                devForm.querySelector('[name="ip_address"]').value = btn.dataset.ip || '';
                devForm.querySelector('[name="port"]').value = btn.dataset.port || '4370';
                devForm.querySelector('[name="protocol"]').value = btn.dataset.protocol || 'tcp';
                devForm.querySelector('[name="comm_key"]').value = btn.dataset.commKey || '0';
                devForm.querySelector('[name="connection_mode"]').value = btn.dataset.mode || 'bridge';
                devForm.querySelector('[name="default_shift_id"]').value = btn.dataset.shift || '';
                devForm.querySelector('[name="auto_create_attendance"]').checked = btn.dataset.auto === '1';
                if (activeWrap) {
                    activeWrap.hidden = false;
                    activeWrap.querySelector('[name="is_active"]').checked = btn.dataset.active === '1';
                }
                devDialog.showModal();
            });
        });
    }
}

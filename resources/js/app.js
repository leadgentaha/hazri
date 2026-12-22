// Mobile navigation drawer. Desktop keeps the sidebar visible, so this only
// matters below the lg breakpoint.
const body = document.body;
const sidebar = document.querySelector('[data-sidebar]');
const openButton = document.querySelector('[data-sidebar-open]');
const backdrop = document.querySelector('[data-sidebar-backdrop]');

function setSidebar(open) {
    if (!sidebar || !openButton) {
        return;
    }
    body.toggleAttribute('data-sidebar-open', open);
    backdrop?.classList.toggle('hidden', !open);
    openButton.setAttribute('aria-expanded', String(open));
    if (open) {
        sidebar.querySelector('a, button')?.focus();
    } else {
        openButton.focus({ preventScroll: true });
    }
}

openButton?.addEventListener('click', () => setSidebar(true));
document.querySelector('[data-sidebar-close]')?.addEventListener('click', () => setSidebar(false));
backdrop?.addEventListener('click', () => setSidebar(false));
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && body.hasAttribute('data-sidebar-open')) {
        setSidebar(false);
    }
});

// Inline status messages (not toasts) fade out after a few seconds; errors stay.
document.querySelectorAll('[role="status"]:not([data-toast])').forEach((message) => {
    if (message.closest('form') || message.dataset.persist !== undefined) {
        return;
    }
    window.setTimeout(() => {
        message.style.transition = 'opacity 300ms ease';
        message.style.opacity = '0';
        window.setTimeout(() => message.remove(), 320);
    }, 6000);
});

// Toasts live in a manual popover so they can sit above modal dialogs; both are
// in the browser's top layer, where the most recently shown element is on top.
const toastRegion = document.querySelector('[data-toast-region]');
function raiseToasts() {
    if (!toastRegion || typeof toastRegion.showPopover !== 'function' || !toastRegion.querySelector('[data-toast]')) {
        return;
    }
    if (toastRegion.matches(':popover-open')) {
        toastRegion.hidePopover();
    }
    toastRegion.showPopover();
}
const nativeShowModal = HTMLDialogElement.prototype.showModal;
HTMLDialogElement.prototype.showModal = function showModalAndRaiseToasts() {
    nativeShowModal.call(this);
    raiseToasts();
};
raiseToasts();

// Toasts: close button, and auto-hide for success/info that pauses on hover or focus.
function dismissToast(toast) {
    if (toast.dataset.leaving !== undefined) {
        return;
    }
    toast.dataset.leaving = '';
    window.setTimeout(() => toast.remove(), 220);
}

document.querySelectorAll('[data-toast]').forEach((toast) => {
    toast.querySelector('[data-toast-close]')?.addEventListener('click', () => dismissToast(toast));
    if (toast.dataset.autohide === undefined) {
        return;
    }
    let remaining = 5000;
    let started = Date.now();
    let timer = window.setTimeout(() => dismissToast(toast), remaining);
    const pause = () => {
        window.clearTimeout(timer);
        remaining -= Date.now() - started;
    };
    const resume = () => {
        started = Date.now();
        timer = window.setTimeout(() => dismissToast(toast), Math.max(remaining, 1500));
    };
    toast.addEventListener('mouseenter', pause);
    toast.addEventListener('mouseleave', resume);
    toast.addEventListener('focusin', pause);
    toast.addEventListener('focusout', resume);
});

// Confirmation dialog for forms marked with data-confirm, then a busy state
// on the submit button so a slow request is not posted twice.
const confirmDialog = document.querySelector('[data-confirm-dialog]');

function markBusy(form, submitter) {
    // Deferred so the clicked button's name/value is still part of the post.
    window.setTimeout(() => {
        const button = submitter ?? form.querySelector('button:not([type="button"]), input[type="submit"]');
        if (button) {
            button.setAttribute('aria-busy', 'true');
            button.disabled = true;
        }
    }, 0);
}

function askToConfirm(form, submitter) {
    if (!confirmDialog || typeof confirmDialog.showModal !== 'function') {
        return Promise.resolve(window.confirm(form.dataset.confirm));
    }
    confirmDialog.querySelector('[data-confirm-title]').textContent = form.dataset.confirmTitle || 'Are you sure?';
    confirmDialog.querySelector('[data-confirm-body]').textContent = form.dataset.confirm;
    const accept = confirmDialog.querySelector('[data-confirm-accept]');
    accept.textContent = form.dataset.confirmButton || 'Confirm';
    accept.classList.toggle('btn-danger', form.dataset.confirmTone === 'danger');
    accept.classList.toggle('btn-primary', form.dataset.confirmTone !== 'danger');
    confirmDialog.returnValue = '';
    confirmDialog.showModal();

    return new Promise((resolve) => {
        confirmDialog.addEventListener('close', () => {
            resolve(confirmDialog.returnValue === 'confirm');
            (submitter ?? form.querySelector('button'))?.focus({ preventScroll: true });
        }, { once: true });
    });
}

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() === 'dialog') {
        return;
    }
    const submitter = event.submitter ?? null;
    if (form.dataset.confirm && form.dataset.confirmed === undefined) {
        event.preventDefault();
        askToConfirm(form, submitter).then((ok) => {
            if (!ok) {
                return;
            }
            form.dataset.confirmed = '';
            form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
        });
        return;
    }
    delete form.dataset.confirmed;
    if (form.method.toLowerCase() === 'post' && form.dataset.noBusy === undefined && form.target !== '_blank') {
        markBusy(form, submitter);
    }
});

// Pages restored from the back/forward cache must not keep disabled buttons.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('button[aria-busy="true"]').forEach((button) => {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        });
    }
});

// Move focus to the first invalid field after a failed save.
document.querySelector('[aria-invalid="true"]')?.focus({ preventScroll: false });

// Side drawers and other <dialog data-dialog> panels.
document.querySelectorAll('[data-dialog-open]').forEach((button) => {
    button.addEventListener('click', () => {
        const dialog = document.getElementById(button.dataset.dialogOpen);
        dialog?.showModal();
        dialog?.querySelector('select, input:not([type="hidden"]), textarea')?.focus();
    });
});
document.querySelectorAll('dialog[data-dialog]').forEach((dialog) => {
    dialog.querySelectorAll('[data-dialog-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
    // Clicking the dimmed backdrop (the dialog element itself, outside its content) closes it.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
    if (dialog.dataset.openOnLoad !== undefined) {
        dialog.showModal();
        (dialog.querySelector('[aria-invalid="true"]') ?? dialog.querySelector('select, input'))?.focus();
    }
});

// New payroll period: whole month or custom dates.
document.querySelectorAll('[data-period-form]').forEach((form) => {
    const panels = form.querySelectorAll('[data-range-panel]');
    const month = form.querySelector('input[name="period_month"]');
    const summary = form.querySelector('[data-month-summary]');
    const showRange = () => {
        const range = form.querySelector('[data-range]:checked')?.value ?? 'month';
        panels.forEach((panel) => {
            const active = panel.dataset.rangePanel === range;
            panel.hidden = !active;
            panel.querySelectorAll('input').forEach((input) => {
                input.required = active;
            });
        });
    };
    const describeMonth = () => {
        if (!month || !summary) {
            return;
        }
        const [year, monthNumber] = month.value.split('-').map(Number);
        if (!year || !monthNumber) {
            summary.textContent = '';
            return;
        }
        const last = new Date(year, monthNumber, 0);
        const name = last.toLocaleString('en-GB', { month: 'long' });
        summary.textContent = `1 ${name} – ${last.getDate()} ${name} ${year} · ${last.getDate()} days`;
    };
    form.querySelectorAll('[data-range]').forEach((radio) => radio.addEventListener('change', showRange));
    month?.addEventListener('input', describeMonth);
    showRange();
    describeMonth();
});

// Filter bars apply on change; the search box waits for a pause in typing.
document.querySelectorAll('form[data-auto-submit]').forEach((form) => {
    let timer;
    form.querySelectorAll('select').forEach((select) => select.addEventListener('change', () => form.requestSubmit()));
    form.querySelectorAll('input[type="search"]').forEach((input) => {
        if (!input.hasAttribute('data-search-enter')) {
            input.addEventListener('input', () => {
                window.clearTimeout(timer);
                timer = window.setTimeout(() => form.requestSubmit(), 400);
            });
        }
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                window.clearTimeout(timer);
                form.requestSubmit();
            }
        });
    });
});

// Keep the cursor in the search box after a filtered reload.
const activeSearch = document.querySelector('form[data-auto-submit] input[type="search"]');
if (activeSearch && activeSearch.value && new URLSearchParams(window.location.search).has('search')) {
    activeSearch.focus();
    activeSearch.setSelectionRange(activeSearch.value.length, activeSearch.value.length);
}

// Payroll rules: keep the one-line summary in step with the form.
document.querySelectorAll('form[data-rule-form]').forEach((form) => {
    const preview = form.querySelector('[data-rule-preview]');
    const get = (name) => form.querySelector(`[data-rule="${name}"]`);
    const trimDays = (value) => String(value).trim().replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');
    const update = () => {
        const lates = get('lates');
        lates.disabled = !get('late-on').checked;
        preview.textContent = [
            `Day rate = basic ÷ ${get('divisor').value || '?'}`,
            `${trimDays(get('allowed').value || '?')} off day(s) a month allowed`,
            get('late-on').checked ? `every ${lates.value || '?'} late arrival(s) deduct 1 day` : 'no late deduction',
            get('no-entry').checked ? 'a day with no entry counts as an off day' : 'a day with no entry is only flagged',
        ].join(' · ');
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    // A disabled field is not posted; re-enable it so the saved number is kept.
    form.addEventListener('submit', () => {
        get('lates').disabled = false;
    });
    update();
});

// Panels tied to a URL hash (#item-12): open on load, keep the hash while open
// so a refresh or a redirect back lands on the same panel.
document.querySelectorAll('dialog[data-dialog-hash]').forEach((dialog) => {
    const hash = `#${dialog.dataset.dialogHash}`;
    if (window.location.hash === hash && !dialog.open) {
        dialog.showModal();
    }
    const observer = new MutationObserver(() => {
        if (dialog.open && window.location.hash !== hash) {
            history.replaceState(null, '', hash);
        }
    });
    observer.observe(dialog, { attributes: true, attributeFilter: ['open'] });
    dialog.addEventListener('close', () => {
        if (window.location.hash === hash) {
            history.replaceState(null, '', window.location.pathname + window.location.search);
        }
        document.getElementById(dialog.dataset.dialogHash)?.querySelector('button')?.focus({ preventScroll: true });
    });
});

// Drop-down menus built on <details>: close on outside click, Escape or choosing an item.
document.querySelectorAll('details[data-menu]').forEach((menu) => {
    document.addEventListener('click', (event) => {
        if (menu.open && !menu.contains(event.target)) {
            menu.open = false;
        }
    });
    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary')?.focus();
        }
    });
    menu.querySelectorAll('[data-dialog-open]').forEach((item) => item.addEventListener('click', () => {
        menu.open = false;
    }));
});

// Employee picker: search, select all shown, live count.
document.querySelectorAll('form[data-picker]').forEach((form) => {
    const rows = [...form.querySelectorAll('[data-picker-row]')];
    const search = form.querySelector('[data-picker-search]');
    const all = form.querySelector('[data-picker-all]');
    const count = form.querySelector('[data-picker-count]');
    const submit = form.querySelector('[data-picker-submit]');
    const empty = form.querySelector('[data-picker-empty]');
    const boxes = (onlyShown) => rows
        .filter((row) => !onlyShown || !row.hidden)
        .map((row) => row.querySelector('input[type="checkbox"]'))
        .filter((box) => !box.disabled);
    const refresh = () => {
        const chosen = boxes(false).filter((box) => box.checked).length;
        count.textContent = chosen === 0 ? 'None selected' : `${chosen} selected`;
        submit.disabled = chosen === 0;
        submit.textContent = chosen === 0 ? 'Add' : `Add ${chosen}`;
        const shown = boxes(true);
        if (all) {
            all.checked = shown.length > 0 && shown.every((box) => box.checked);
            all.indeterminate = !all.checked && shown.some((box) => box.checked);
        }
    };
    search?.addEventListener('input', () => {
        const term = search.value.trim().toLowerCase();
        let visible = 0;
        rows.forEach((row) => {
            row.hidden = term !== '' && !row.dataset.search.includes(term);
            visible += row.hidden ? 0 : 1;
        });
        if (empty) {
            empty.hidden = visible > 0 || rows.length === 0;
        }
        refresh();
    });
    all?.addEventListener('change', () => {
        boxes(true).forEach((box) => {
            box.checked = all.checked;
        });
        refresh();
    });
    form.addEventListener('change', (event) => {
        if (event.target !== all) {
            refresh();
        }
    });
    refresh();
});

// One-click A4 print for selected rows (or all filtered rows when data-print-allow-all is set).
document.querySelectorAll('[data-print-selected]').forEach((btn) => {
    btn.addEventListener('click', (event) => {
        const selector = btn.dataset.printSelector;
        const paramName = btn.dataset.printParam || 'ids[]';
        const baseUrl = btn.dataset.printUrl || btn.getAttribute('href');
        if (!baseUrl || !selector) return;

        const checked = [...document.querySelectorAll(selector)].map((el) => el.value).filter(Boolean);
        if (checked.length === 0 && !btn.hasAttribute('data-print-allow-all')) return;

        event.preventDefault();
        const url = new URL(baseUrl, window.location.origin);
        checked.forEach((id) => url.searchParams.append(paramName, id));
        window.open(url.toString(), '_blank', 'noopener');
    });
});

import './letters.js';
import './hiring.js';
import './employees.js';
import './shifts.js';
import './attendance.js';

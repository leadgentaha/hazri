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

// Status messages fade out on their own after a few seconds; errors stay.
document.querySelectorAll('[role="status"]').forEach((message) => {
    if (message.closest('form') || message.dataset.persist !== undefined) {
        return;
    }
    window.setTimeout(() => {
        message.style.transition = 'opacity 300ms ease';
        message.style.opacity = '0';
        window.setTimeout(() => message.remove(), 320);
    }, 6000);
});

// Ask before destructive or final actions marked with data-confirm.
document.addEventListener('submit', (event) => {
    const form = event.target;
    const message = form instanceof HTMLFormElement ? form.dataset.confirm : undefined;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

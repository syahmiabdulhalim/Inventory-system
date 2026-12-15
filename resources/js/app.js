

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// One click, one save: a second click while the page is sending would record the change twice.
document.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return; // e.g. the user said no to a confirm() box
    event.target.querySelectorAll('button[type="submit"], button:not([type])').forEach((button) => {
        button.disabled = true;
    });
});
// The back button can show the page with its buttons still off; turn them back on.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form button[disabled]').forEach((button) => {
        button.disabled = false;
    });
});



import Alpine from 'alpinejs';
import offlineStock from './offline-stock';

window.Alpine = Alpine;
document.documentElement.dataset.build = 'SBX-F961A11C1626';

Alpine.data('offlineStock', offlineStock);
Alpine.start();

// Installable app: the page for offline stock changes and the app's files are kept on the phone (public/sw.js).
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
// Signing out: pages kept for offline use go too, so the next person on a shared phone can't see them.
document.addEventListener('submit', (event) => {
    if (!event.target.action?.endsWith('/logout')) return;
    window.caches?.delete('smartbox-pages');
    Object.keys(localStorage).filter((key) => key.startsWith('sbx-catalog-')).forEach((key) => localStorage.removeItem(key));
});

// Pop-out forms (x-popout): a button with data-dialog="id" opens one; data-dialog-close closes it.
// One that came back with an error opens again, so the message and what was typed are in view.
// No close on a backdrop click: a stray click would throw away what was typed.
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-dialog]');
    if (opener) document.getElementById(opener.dataset.dialog)?.showModal();
    event.target.closest('[data-dialog-close]')?.closest('dialog')?.close();
});
document.querySelectorAll('dialog[data-popout][data-open]').forEach((dialog) => dialog.showModal());

// Ask before something that can't be undone: a form with data-confirm="Delete Bricks?" shows the confirm dialog first.
// Optional: data-confirm-detail (what happens), data-confirm-button (the button's words), data-confirm-tone="go" (green, not red).
// Capture phase, so it runs before the double-click guard below disables the buttons.
const confirmDialog = document.getElementById('confirm-dialog');
let confirmed = null;
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!confirmDialog || !form.dataset.confirm) return;
    if (form.dataset.confirmed) {
        delete form.dataset.confirmed;
        return;
    }
    event.preventDefault();
    const ok = confirmDialog.querySelector('[data-confirm-ok]');
    confirmDialog.querySelector('[data-confirm-title]').textContent = form.dataset.confirm;
    confirmDialog.querySelector('[data-confirm-detail]').textContent = form.dataset.confirmDetail ?? '';
    ok.textContent = form.dataset.confirmButton ?? 'Delete';
    ok.dataset.tone = form.dataset.confirmTone ?? 'danger';
    confirmDialog.querySelector('[data-confirm-icon]').hidden = ok.dataset.tone === 'go';
    confirmed = () => {
        form.dataset.confirmed = '1';
        form.requestSubmit(event.submitter);
    };
    confirmDialog.showModal();
}, true);
confirmDialog?.querySelector('[data-confirm-ok]').addEventListener('click', () => {
    const go = confirmed;
    confirmDialog.close();
    go?.();
});
confirmDialog?.addEventListener('close', () => {
    confirmed = null;
});

// Add, view and edit pages (links with data-popout-page) open over the list instead of leaving it.
// The link stays a real page: middle-click, no JavaScript, or a save that fails (the server shows the full page with the errors).
const pagePopout = document.getElementById('page-popout');
pagePopout?.addEventListener('close', () => window.history.replaceState(null, '', pagePopout.dataset.listUrl));
document.addEventListener('click', async (event) => {
    // Inside the pop-out, a link back to the list (like Cancel) just closes it.
    const listLink = pagePopout?.open && event.target.closest('#page-popout a[href]');
    if (listLink && listLink.href === pagePopout.dataset.listUrl.split(/[?#]/)[0]) {
        event.preventDefault();
        pagePopout.close();
        return;
    }
    const link = event.target.closest('a[data-popout-page]');
    if (!link || !pagePopout || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    // X-Popout: the page leaves out its forms when it is only being looked at (a product's view shows no stock forms).
    const response = await fetch(link.href, { headers: { Accept: 'text/html', 'X-Popout': '1' } }).catch(() => null);
    const page = response?.ok && !response.redirected ? new DOMParser().parseFromString(await response.text(), 'text/html') : null;
    const body = page?.querySelector('[data-page-body]');
    if (!body) {
        window.location.href = link.href; // let the page itself say what went wrong
        return;
    }
    pagePopout.querySelector('[data-popout-title]').textContent = page.querySelector('[data-page-title]')?.textContent ?? '';
    pagePopout.querySelector('[data-popout-actions]').replaceChildren(...(page.querySelector('[data-page-actions]')?.childNodes ?? []));
    pagePopout.querySelector('[data-popout-body]').replaceChildren(...body.childNodes); // Alpine starts the new parts by itself
    if (!pagePopout.open) {
        pagePopout.dataset.listUrl = window.location.href;
        pagePopout.showModal();
    }
    // The address is the open page's, so a save that fails comes back to that page (with its errors), not to the list.
    window.history.replaceState(null, '', link.href);
    pagePopout.dataset.size = link.dataset.popoutPage; // "form" is narrower, the width of a form
    pagePopout.scrollTop = 0;
    // A form goes to its first field; a page to look at (data-popout-page="view") keeps the focus on the pop-out, so no phone keyboard pops up.
    const field = link.dataset.popoutPage === 'view' ? null
        : pagePopout.querySelector('[data-popout-body] [autofocus], [data-popout-body] input:not([type="hidden"]), [data-popout-body] select, [data-popout-body] textarea');
    (field ?? pagePopout.querySelector('[data-popout-title]')).focus();
});

// One click, one save: a second click while the page is sending would record the change twice.
document.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return; // e.g. the user said no to a confirm() box
    // A disabled button is left out of what the form sends, so keep the clicked one's value (like "Save and mark as ordered").
    const { submitter } = event;
    if (submitter?.name) {
        const kept = Object.assign(document.createElement('input'), { type: 'hidden', name: submitter.name, value: submitter.value });
        event.target.append(kept);
    }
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

// Scan with the phone camera where the browser can read barcodes (Chrome and Edge on Android, Chrome on Mac).
// Elsewhere the button stays hidden and a USB or Bluetooth scanner types into the search box instead.
const cameraButton = document.querySelector('[data-scan-camera]');
if (cameraButton && 'BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
    cameraButton.hidden = false;
    cameraButton.addEventListener('click', async () => {
        const form = cameraButton.closest('form');
        const dialog = document.createElement('dialog');
        dialog.setAttribute('aria-label', 'Scan a barcode');
        dialog.className = 'w-full max-w-md rounded-2xl p-4 backdrop:bg-ink/60';
        dialog.innerHTML = '<video playsinline muted class="w-full rounded-lg bg-ink"></video>'
            + '<p role="status" class="mt-3 text-sm text-steel">Point the camera at the barcode.</p>'
            + '<button type="button" class="mt-3 rounded-lg border border-steel px-4 py-2 text-sm font-medium">Cancel</button>';
        document.body.append(dialog);
        const video = dialog.querySelector('video');
        const status = dialog.querySelector('p');
        let stream;
        let open = true;
        dialog.addEventListener('close', () => {
            open = false;
            stream?.getTracks().forEach((track) => track.stop());
            dialog.remove();
        });
        dialog.querySelector('button').addEventListener('click', () => dialog.close());
        dialog.showModal();

        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            video.srcObject = stream;
            await video.play();
            const detector = new window.BarcodeDetector({ formats: await window.BarcodeDetector.getSupportedFormats() });
            while (open) {
                const [code] = await detector.detect(video);
                if (code?.rawValue) {
                    form.querySelector('[name="search"]').value = code.rawValue.trim();
                    dialog.close();
                    form.requestSubmit();
                    return;
                }
                await new Promise((resolve) => setTimeout(resolve, 150));
            }
        } catch {
            if (open) status.textContent = 'The camera could not be opened. Allow camera access for this site, or use a scanner.';
        }
    });
}

// The bell checks for new alerts once a minute; a new one pops up briefly in the corner.
const bell = document.querySelector('[data-bell]');
const toastArea = document.querySelector('[data-toast]');
if (bell && toastArea) {
    let known = Number(bell.dataset.count);
    const badge = bell.querySelector('[data-bell-badge]');
    const label = bell.querySelector('[data-bell-label]');
    const tones = { critical: 'border-reorder', warning: 'border-warn', info: 'border-board' };

    const showToast = (alert) => {
        const link = document.createElement('a');
        link.href = `${bell.dataset.openUrl}/${encodeURIComponent(alert.id)}`;
        link.className = `pointer-events-auto block rounded-2xl border-l-4 bg-white p-4 text-sm shadow-lg ring-1 ring-rule ${tones[alert.level] ?? tones.warning}`;
        const title = document.createElement('strong');
        title.className = 'block';
        title.textContent = alert.title; // text only: alerts never become HTML
        const body = document.createElement('span');
        body.className = 'block text-steel';
        body.textContent = alert.body;
        link.append(title, body);
        toastArea.replaceChildren(link);
        setTimeout(() => link.remove(), 8000);
    };

    const check = async () => {
        if (document.hidden) return;
        try {
            const response = await fetch(bell.dataset.unreadUrl, { headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const { count, latest } = await response.json();
            if (count > known && latest) showToast(latest);
            known = count;
            badge.textContent = count > 99 ? '99+' : count;
            badge.classList.toggle('hidden', count === 0);
            label.textContent = `Alerts, ${count} unread`;
        } catch {
            // Offline for a moment; try again next minute.
        }
    };
    setInterval(check, 60000);
}

// Photo inputs (data-photos): big camera photos are made smaller before they are sent, and shown before saving.
// The server still checks every file; this only saves data and stops "too big" errors from phones.
const shrink = (file) => new Promise((resolve) => {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return resolve(file); // PDFs and others go as they are
    const image = new Image();
    image.onload = () => {
        URL.revokeObjectURL(image.src);
        const scale = Math.min(1, 1600 / Math.max(image.width, image.height));
        if (scale === 1 && file.size < 1_500_000) return resolve(file);
        const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(image.width * scale), height: Math.round(image.height * scale) });
        canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
        canvas.toBlob((blob) => resolve(blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file), 'image/jpeg', 0.85);
    };
    image.onerror = () => resolve(file);
    image.src = URL.createObjectURL(file);
});
document.addEventListener('change', async (event) => {
    const input = event.target.closest('input[type=file][data-photos]');
    if (!input?.files.length) return;
    const files = await Promise.all([...input.files].map(shrink));
    const list = new DataTransfer();
    files.forEach((file) => list.items.add(file));
    input.files = list.files;
    let preview = input.parentElement.querySelector('[data-photo-preview]');
    if (!preview) {
        preview = Object.assign(document.createElement('div'), { className: 'mt-2 flex flex-wrap gap-2' });
        preview.dataset.photoPreview = '';
        input.after(preview);
    }
    preview.replaceChildren(...files.map((file) => file.type.startsWith('image/')
        ? Object.assign(document.createElement('img'), { src: URL.createObjectURL(file), alt: 'New: ' + file.name, className: 'h-16 w-16 rounded-md bg-mist object-cover' })
        : Object.assign(document.createElement('span'), { textContent: file.name, className: 'rounded-md bg-mist px-2 py-1 text-sm' })));
});

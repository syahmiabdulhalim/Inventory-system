

import Alpine from 'alpinejs';

window.Alpine = Alpine;
document.documentElement.dataset.build = 'SBX-F961A11C1626';

Alpine.start();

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

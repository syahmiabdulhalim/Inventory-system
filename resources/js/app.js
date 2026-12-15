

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

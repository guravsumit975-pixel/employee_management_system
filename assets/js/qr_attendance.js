// QR attendance: scan ID-card QR codes with html5-qrcode (bundled locally)
(function () {
    let last = '', lastAt = 0;
    async function handle(text) {
        const now = Date.now();
        if (Kiosk.busy || (text === last && now - lastAt < 5000)) return;   // ignore repeated frames of the same card
        last = text; lastAt = now; Kiosk.busy = true;
        try { Kiosk.show(await Kiosk.mark({ mode: 'qr', code: text })); }
        catch (e) { Kiosk.show({ ok: false, message: 'Network error – is the server running?' }); }
        finally { setTimeout(() => Kiosk.busy = false, 1500); }
    }
    if (window.Html5QrcodeScanner) {
        const scanner = new Html5QrcodeScanner('reader', { fps: 10, qrbox: { width: 240, height: 240 }, rememberLastUsedCamera: true }, false);
        scanner.render(handle, () => {});
    } else {
        document.getElementById('reader').innerHTML = '<div class="text-danger p-3">QR scanner library failed to load.</div>';
    }
    document.getElementById('manualForm').addEventListener('submit', e => {
        e.preventDefault(); const v = document.getElementById('manualCode').value.trim(); if (v) { last = ''; handle(v); }
    });
})();

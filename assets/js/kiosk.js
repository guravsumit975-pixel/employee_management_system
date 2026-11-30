// Shared helpers for QR / face attendance kiosks
const Kiosk = {
    busy: false,
    async mark(data) {
        const body = new URLSearchParams(data);
        const res = await fetch('attendance_api.php', { method: 'POST', body, headers: { 'X-CSRF-Token': CSRF } });
        return res.json();
    },
    esc: s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])),
    show(r) {
        const box = document.getElementById('scanResult');
        if (!r.ok) {
            box.className = 'card p-4 text-center scan-result mb-3 border-danger';
            box.innerHTML = `<i class="bi bi-x-circle display-4 text-danger"></i><div class="fw-semibold mt-2">${Kiosk.esc(r.message)}</div>`;
            Kiosk.beep(220);
            return;
        }
        const color = r.action === 'in' ? 'success' : (r.action === 'out' ? 'primary' : 'warning');
        const icon = r.action === 'in' ? 'box-arrow-in-right' : (r.action === 'out' ? 'box-arrow-right' : 'info-circle');
        const photo = r.photo ? `<img src="${Kiosk.esc(r.photo)}" class="avatar mb-2" style="width:96px;height:96px">`
                              : `<i class="bi bi-person-circle display-3 text-${color}"></i>`;
        box.className = `card p-4 text-center scan-result mb-3 border-${color}`;
        box.innerHTML = `${photo}<h4 class="mb-0">${Kiosk.esc(r.name)}</h4><div class="text-muted small">${Kiosk.esc(r.code)}</div>
            <div class="mt-2 fs-5 text-${color}"><i class="bi bi-${icon}"></i> ${Kiosk.esc(r.message)}</div><div class="small text-muted">${Kiosk.esc(r.time)}</div>`;
        Kiosk.beep(r.action === 'done' ? 440 : 880);
        if (r.action !== 'done') Kiosk.addRow(r);
    },
    addRow(r) {
        const tb = document.querySelector('#todayTable tbody'); if (!tb) return;
        tb.querySelector('.empty-row')?.remove();
        const tr = document.createElement('tr');
        tr.innerHTML = `<td>${Kiosk.esc(r.name)}</td><td>${r.action === 'in' ? Kiosk.esc(r.time) : '—'}</td><td>${r.action === 'out' ? Kiosk.esc(r.time) : '—'}</td>`;
        tb.prepend(tr);
    },
    beep(freq) {
        try { const a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(), g = a.createGain();
              o.frequency.value = freq; o.connect(g); g.connect(a.destination); g.gain.value = .08; o.start(); o.stop(a.currentTime + .15); } catch (e) {}
    }
};

// Face recognition attendance (face-api.js by vladmandic, bundled locally with its models)
(async function () {
    const MODELS = 'assets/vendor/face-api/model';
    const video = document.getElementById('video'), overlay = document.getElementById('overlay');
    const statusEl = document.getElementById('status'), loader = document.getElementById('loader'), loaderText = document.getElementById('loaderText');
    const thInput = document.getElementById('threshold'), thVal = document.getElementById('thVal');
    const setStatus = t => statusEl.textContent = t;
    const fail = msg => { loader.innerHTML = `<i class="bi bi-exclamation-triangle text-danger fs-2"></i><div class="mt-2 small">${Kiosk.esc(msg)}</div>`; setStatus(msg); };

    if (typeof faceapi === 'undefined') return fail('Face recognition library failed to load.');
    if (!KNOWN.length) return fail('No employee photos to compare with.');
    if (!navigator.mediaDevices?.getUserMedia) return fail('Camera not available. Open this page on http://localhost or HTTPS.');

    const detectorOpts = new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 });
    try {
        await faceapi.tf.ready();
        await Promise.all([
            faceapi.nets.tinyFaceDetector.loadFromUri(MODELS),
            faceapi.nets.faceLandmark68Net.loadFromUri(MODELS),
            faceapi.nets.faceRecognitionNet.loadFromUri(MODELS),
        ]);
    } catch (e) { return fail('Could not load face models: ' + e.message); }

    // 1) Learn each employee's face from their profile photo
    const labeled = [], list = document.getElementById('faceList');
    for (let i = 0; i < KNOWN.length; i++) {
        const k = KNOWN[i];
        loaderText.textContent = `Learning faces… ${i + 1}/${KNOWN.length}`;
        let ok = false;
        try {
            const img = await faceapi.fetchImage(k.photo);
            const det = await faceapi.detectSingleFace(img, new faceapi.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.3 }))
                                     .withFaceLandmarks().withFaceDescriptor();
            if (det) { labeled.push(new faceapi.LabeledFaceDescriptors(String(k.id), [det.descriptor])); ok = true; }
        } catch (e) { /* unreadable photo */ }
        list.insertAdjacentHTML('beforeend', `<span class="badge ${ok ? 'bg-success' : 'bg-secondary'}" title="${ok ? 'Face learned' : 'No clear face found in photo'}">${Kiosk.esc(k.name)}${ok ? '' : ' ✕'}</span>`);
    }
    document.getElementById('faceCount').textContent = labeled.length + '/' + KNOWN.length;
    if (!labeled.length) return fail('No clear faces found in employee photos. Use front-facing photos.');
    const byId = Object.fromEntries(KNOWN.map(k => [String(k.id), k]));

    // 2) Start the webcam
    try {
        video.srcObject = await navigator.mediaDevices.getUserMedia({ video: { width: 640, height: 480, facingMode: 'user' }, audio: false });
        await new Promise(r => video.onloadedmetadata = r);
    } catch (e) { return fail('Camera permission denied or no camera found.'); }
    loader.remove();
    setStatus(`Ready – ${labeled.length} face(s) registered`);
    thInput.addEventListener('input', () => thVal.textContent = (+thInput.value).toFixed(2));

    // 3) Detect → match → confirm over 3 frames → mark attendance
    const streak = { id: null, count: 0 }, cooldown = {};
    async function loop() {
        if (video.readyState >= 2 && !Kiosk.busy) {
            const dims = faceapi.matchDimensions(overlay, video, true);
            const det = await faceapi.detectSingleFace(video, detectorOpts).withFaceLandmarks().withFaceDescriptor();
            const ctx = overlay.getContext('2d'); ctx.clearRect(0, 0, overlay.width, overlay.height);
            if (det) {
                const matcher = new faceapi.FaceMatcher(labeled, +thInput.value);
                const best = matcher.findBestMatch(det.descriptor);
                const known = best.label !== 'unknown' ? byId[best.label] : null;
                const box = faceapi.resizeResults(det, dims).detection.box;
                new faceapi.draw.DrawBox(box, { label: known ? `${known.name} (${(1 - best.distance).toFixed(2)})` : 'Unknown face',
                                                 boxColor: known ? '#10b981' : '#ef4444' }).draw(overlay);
                if (known) {
                    streak.count = streak.id === known.id ? streak.count + 1 : 1; streak.id = known.id;
                    setStatus(`Recognising ${known.name}… ${Math.min(streak.count, 3)}/3`);
                    if (streak.count >= 3 && !(cooldown[known.id] > Date.now())) {
                        Kiosk.busy = true; cooldown[known.id] = Date.now() + 70000; streak.count = 0;
                        try { Kiosk.show(await Kiosk.mark({ mode: 'face', emp_id: known.id })); }
                        catch (e) { Kiosk.show({ ok: false, message: 'Network error – is the server running?' }); }
                        setTimeout(() => { Kiosk.busy = false; setStatus('Ready'); }, 2500);
                    }
                } else { streak.count = 0; setStatus('Face not recognised'); }
            } else { streak.count = 0; }
        }
        setTimeout(loop, 400);
    }
    loop();
})();

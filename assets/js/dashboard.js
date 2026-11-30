// Dashboard charts (Chart.js, bundled locally)
(function () {
    const charts = [];
    const css = v => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
    function draw() {
        charts.forEach(c => c.destroy()); charts.length = 0;
        const dark = document.documentElement.dataset.bsTheme === 'dark';
        Chart.defaults.color = dark ? '#cbd5e1' : '#4b5563';
        Chart.defaults.borderColor = dark ? 'rgba(255,255,255,.08)' : '#eef0f4';
        Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
        const palette = ['#6366f1', '#10b981', '#0ea5e9', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'];

        charts.push(new Chart(document.getElementById('attChart'), {
            type: 'bar',
            data: { labels: CHART.att.labels, datasets: [
                { label: 'Present', data: CHART.att.p, backgroundColor: '#10b981', borderRadius: 4 },
                { label: 'Half Day', data: CHART.att.h, backgroundColor: '#f59e0b', borderRadius: 4 },
                { label: 'Leave', data: CHART.att.l, backgroundColor: '#0ea5e9', borderRadius: 4 },
                { label: 'Absent', data: CHART.att.a, backgroundColor: '#ef4444', borderRadius: 4 } ] },
            options: { maintainAspectRatio: false, scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } },
                       plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } } }
        }));
        charts.push(new Chart(document.getElementById('payChart'), {
            type: 'line',
            data: { labels: CHART.pay.labels, datasets: [{ label: 'Net payroll (₹)', data: CHART.pay.data, borderColor: '#6366f1',
                    backgroundColor: 'rgba(99,102,241,.15)', fill: true, tension: .35, pointRadius: 4 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false },
                       tooltip: { callbacks: { label: c => '₹' + c.parsed.y.toLocaleString('en-IN') } } },
                       scales: { y: { beginAtZero: true, ticks: { callback: v => '₹' + (v / 1000) + 'k' } }, x: { grid: { display: false } } } }
        }));
        charts.push(new Chart(document.getElementById('deptChart'), {
            type: 'doughnut',
            data: { labels: CHART.dept.labels, datasets: [{ data: CHART.dept.data, backgroundColor: palette, borderWidth: 2,
                    borderColor: dark ? '#1f2937' : '#fff' }] },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'right', labels: { boxWidth: 12 } } } }
        }));
    }
    draw();
    document.addEventListener('themechange', draw);
})();

document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') {
        console.error('Chart.js is unavailable; clinic report charts could not be rendered.');
        return;
    }

    document.querySelectorAll('.cr-report-chart').forEach((canvas) => {
        const labels = JSON.parse(canvas.dataset.chartLabels || '[]');
        const values = JSON.parse(canvas.dataset.chartValues || '[]');
        const color = canvas.dataset.chartColor || '#2878b8';

        new Chart(canvas, {
            type: 'line',
            data: {
                labels,
                datasets: [{
                    label: canvas.getAttribute('aria-label') || 'Daily total',
                    data: values,
                    borderColor: color,
                    backgroundColor: `${color}22`,
                    fill: true,
                    tension: 0.3,
                    pointRadius: 3,
                    pointHoverRadius: 5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { mode: 'index', intersect: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 },
                        grid: { color: '#e8eee9' }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    });
});

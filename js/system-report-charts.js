document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('system-overview-chart');
    if (!canvas) return;
    if (typeof Chart === 'undefined') {
        console.error('Chart.js is unavailable; the system overview chart could not be rendered.');
        return;
    }

    const labels = JSON.parse(canvas.dataset.labels || '[]');
    const values = JSON.parse(canvas.dataset.values || '[]');

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Total records',
                data: values,
                backgroundColor: ['#2878b8', '#159e9a', '#10283b', '#73b8d8'],
                borderRadius: 6,
                maxBarThickness: 54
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
                    grid: { color: '#e8eef5' }
                },
                x: { grid: { display: false } }
            }
        }
    });
});

(() => {
    const dataElement = document.getElementById('student-dashboard-chart-data');
    const canvas = document.getElementById('student-activity-chart');

    if (!dataElement || !canvas) {
        return;
    }

    const emptyMessage = canvas.parentElement.querySelector('.student-dashboard-chart-empty');
    const showEmptyState = (message) => {
        canvas.hidden = true;
        emptyMessage.hidden = false;
        emptyMessage.textContent = message;
    };

    if (typeof Chart === 'undefined') {
        console.error('Chart.js is unavailable; Student Dashboard charts could not be rendered.');
        showEmptyState('Clinic activity charts are currently unavailable.');
        return;
    }

    const data = JSON.parse(dataElement.textContent || '{}');
    if (data.error) {
        showEmptyState(data.error);
        return;
    }

    if (
        !Array.isArray(data.labels) ||
        !Array.isArray(data.visits) ||
        !Array.isArray(data.healthRecords) ||
        data.labels.length === 0 ||
        data.labels.length !== data.visits.length ||
        data.labels.length !== data.healthRecords.length
    ) {
        throw new Error('Student Dashboard chart data is malformed.');
    }

    if (![...data.visits, ...data.healthRecords].some((value) => Number(value) > 0)) {
        showEmptyState('No clinic activity is recorded for the last 12 months.');
        return;
    }

    Chart.defaults.color = '#718096';
    Chart.defaults.borderColor = '#edf2f7';
    Chart.defaults.font.family = 'Segoe UI, Roboto, Helvetica, Arial, sans-serif';
    Chart.defaults.font.size = 11;
    Chart.defaults.animation.duration = 500;
    Chart.defaults.plugins.legend.labels.color = '#526579';
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.tooltip.backgroundColor = '#10283b';
    Chart.defaults.plugins.tooltip.cornerRadius = 8;
    Chart.defaults.plugins.tooltip.padding = 10;

    const chart = new Chart(canvas, {
        type: 'line',
        data: {
            labels: data.labels,
            datasets: [
                {
                    label: 'Clinic visits',
                    data: data.visits,
                    borderColor: '#2878b8',
                    borderWidth: 3,
                    backgroundColor: 'rgba(40, 120, 184, 0.12)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#2878b8',
                    pointBorderWidth: 2,
                    pointHitRadius: 8,
                },
                {
                    label: 'Health records',
                    data: data.healthRecords,
                    borderColor: '#159e9a',
                    borderWidth: 3,
                    backgroundColor: 'rgba(21, 158, 154, 0.1)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#159e9a',
                    pointBorderWidth: 2,
                    pointHitRadius: 8,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                intersect: false,
                mode: 'index',
            },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { boxWidth: 8, padding: 14 },
                },
                tooltip: {
                    callbacks: {
                        label: (context) => ` ${context.dataset.label}: ${context.formattedValue}`,
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        autoSkip: true,
                        maxTicksLimit: 8,
                        maxRotation: 0,
                    },
                    border: { display: false },
                },
                y: {
                    beginAtZero: true,
                    grace: '8%',
                    ticks: { precision: 0 },
                    border: { display: false },
                },
            },
        },
    });

    const applyTheme = (isDark) => {
        const textColor = isDark ? '#a4b4c2' : '#718096';
        const gridColor = isDark ? '#294257' : '#edf2f7';
        chart.options.scales.x.ticks.color = textColor;
        chart.options.scales.y.ticks.color = textColor;
        chart.options.scales.y.grid.color = gridColor;
        chart.options.plugins.legend.labels.color = isDark ? '#c1cfdb' : '#526579';
        chart.update();
    };

    applyTheme(document.body.classList.contains('shrcms-theme-dark'));
    document.addEventListener('shrcms-theme-change', (event) => {
        applyTheme(event.detail.dark);
    });
})();

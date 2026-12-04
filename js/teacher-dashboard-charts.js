(() => {
    const dataElement = document.getElementById('teacher-dashboard-chart-data');
    const canvas = document.getElementById('teacher-activity-chart');

    if (!dataElement || !canvas) {
        return;
    }

    const emptyMessage = canvas.parentElement.querySelector('.teacher-dashboard-chart-empty');
    const showEmptyState = (message) => {
        canvas.hidden = true;
        emptyMessage.hidden = false;
        emptyMessage.textContent = message;
    };

    if (typeof Chart === 'undefined') {
        console.error('Chart.js is unavailable; Teacher Dashboard charts could not be rendered.');
        showEmptyState('Clinic pass charts are currently unavailable.');
        return;
    }

    const data = JSON.parse(dataElement.textContent || '{}');
    if (data.error) {
        showEmptyState(data.error);
        return;
    }

    if (
        !Array.isArray(data.labels) ||
        !Array.isArray(data.values) ||
        data.labels.length === 0 ||
        data.labels.length !== data.values.length ||
        data.values.some((value) => !Number.isFinite(Number(value)) || Number(value) < 0)
    ) {
        throw new Error('Teacher Dashboard chart data is malformed.');
    }

    if (!data.values.some((value) => Number(value) > 0)) {
        showEmptyState('No authorized clinic pass activity is available to chart.');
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

    const colors = ['#2878b8', '#f0a35e', '#159e9a', '#7b8be8', '#53a67c', '#9c77c8', '#36a3a0'];

    const chart = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: data.labels,
            datasets: [{
                label: 'Records',
                data: data.values,
                backgroundColor: data.labels.map((_, index) => colors[index % colors.length]),
                borderRadius: 5,
                maxBarThickness: 22,
            }],
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (context) => ` ${context.formattedValue} records`,
                    },
                },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    grace: '8%',
                    grid: { color: '#edf2f7' },
                    ticks: { precision: 0 },
                    border: { display: false },
                },
                y: {
                    grid: { display: false },
                    border: { display: false },
                },
            },
        },
    });

    const applyTheme = (isDark) => {
        const textColor = isDark ? '#a4b4c2' : '#718096';
        const gridColor = isDark ? '#294257' : '#edf2f7';
        chart.options.scales.x.ticks.color = textColor;
        chart.options.scales.x.grid.color = gridColor;
        chart.options.scales.y.ticks.color = textColor;
        chart.options.scales.y.grid.color = gridColor;
        chart.update();
    };

    applyTheme(document.body.classList.contains('shrcms-theme-dark'));
    document.addEventListener('shrcms-theme-change', (event) => {
        applyTheme(event.detail.dark);
    });
})();

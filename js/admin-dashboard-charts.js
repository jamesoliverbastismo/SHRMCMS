(() => {
    const dataElement = document.getElementById('admin-dashboard-chart-data');
    if (!dataElement) {
        return;
    }

    const data = JSON.parse(dataElement.textContent || '{}');
    const colors = ['#2878b8', '#159e9a', '#7b8be8', '#f0a35e', '#53a67c', '#9c77c8'];

    const setChartTheme = (isDark) => {
        const textColor = isDark ? '#c1cfdb' : '#718096';
        const legendColor = isDark ? '#d9e4ed' : '#526579';
        const gridColor = isDark ? '#294257' : '#edf2f7';

        Chart.defaults.color = textColor;
        Chart.defaults.borderColor = gridColor;
        Chart.defaults.font.family = 'Segoe UI, Roboto, Helvetica, Arial, sans-serif';
        Chart.defaults.font.size = 11;
        Chart.defaults.animation.duration = 500;
        Chart.defaults.plugins.legend.labels.color = legendColor;
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
        Chart.defaults.plugins.tooltip.backgroundColor = isDark ? '#071522' : '#10283b';
        Chart.defaults.plugins.tooltip.cornerRadius = 8;
        Chart.defaults.plugins.tooltip.padding = 10;

        document.querySelectorAll('canvas').forEach((canvas) => {
            const chart = Chart.getChart(canvas);
            if (!chart) {
                return;
            }

            Object.values(chart.options.scales || {}).forEach((scale) => {
                if (scale.ticks) {
                    scale.ticks.color = textColor;
                }
                if (scale.grid && scale.grid.display !== false) {
                    scale.grid.color = gridColor;
                }
            });

            if (chart.options.plugins.legend && chart.options.plugins.legend.labels) {
                chart.options.plugins.legend.labels.color = legendColor;
            }
            if (chart.options.plugins.tooltip) {
                chart.options.plugins.tooltip.backgroundColor = isDark ? '#071522' : '#10283b';
            }

            chart.data.datasets.forEach((dataset) => {
                if (Array.isArray(dataset.backgroundColor)) {
                    dataset.borderColor = isDark ? '#10283b' : '#fff';
                }
            });

            chart.update('none');
        });
    };

    setChartTheme(document.body.classList.contains('admin-theme-dark'));
    document.addEventListener('admin-theme-change', (event) => {
        setChartTheme(Boolean(event.detail && event.detail.dark));
    });

    const showEmptyState = (canvas, message) => {
        canvas.hidden = true;
        message.hidden = false;
    };

    const renderChart = (canvasId, labels, datasets, options, requiresValues = true) => {
        const canvas = document.getElementById(canvasId);
        const emptyMessage = canvas.parentElement.querySelector('.admin-chart-empty');
        const hasValues = datasets.some((dataset) => dataset.data.some((value) => value > 0));

        if (labels.length === 0 || (requiresValues && !hasValues)) {
            showEmptyState(canvas, emptyMessage);
            return;
        }

        new Chart(canvas, {
            type: options.type,
            data: { labels, datasets },
            options: options.configuration,
        });
    };

    renderChart(
        'consultation-trend-chart',
        data.months,
        [{
            label: 'Consultations',
            data: data.monthlyConsultations,
            borderColor: '#2878b8',
            borderWidth: 3,
            backgroundColor: 'rgba(40, 120, 184, 0.12)',
            fill: true,
            tension: 0.35,
            pointRadius: 3,
            pointHoverRadius: 5,
            pointBackgroundColor: '#fff',
            pointBorderWidth: 2,
            pointHitRadius: 8,
        }],
        {
            type: 'line',
            configuration: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { intersect: false, mode: 'index' },
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { autoSkip: true, maxTicksLimit: 8, maxRotation: 0 },
                    },
                    y: {
                        beginAtZero: true,
                        grace: '8%',
                        grid: { color: '#edf2f7' },
                        ticks: { precision: 0 },
                        border: { display: false },
                    },
                },
            },
        }
    );

    renderChart(
        'clinic-activity-chart',
        data.months,
        [
            {
                label: 'Consultations',
                data: data.monthlyConsultations,
                backgroundColor: '#2878b8',
                borderRadius: 5,
                maxBarThickness: 18,
            },
            {
                label: 'Health records',
                data: data.monthlyHealthRecords,
                backgroundColor: '#159e9a',
                borderRadius: 5,
                maxBarThickness: 18,
            },
        ],
        {
            type: 'bar',
            configuration: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 8, padding: 14 },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { autoSkip: true, maxTicksLimit: 8, maxRotation: 0 },
                    },
                    y: {
                        beginAtZero: true,
                        grace: '8%',
                        grid: { color: '#edf2f7' },
                        ticks: { precision: 0 },
                        border: { display: false },
                    },
                },
            },
        }
    );

    renderChart(
        'consultation-category-chart',
        data.categories.labels,
        [{
            label: 'Consultations',
            data: data.categories.values,
            backgroundColor: colors,
            borderColor: '#fff',
            borderWidth: 3,
            hoverOffset: 5,
        }],
        {
            type: 'doughnut',
            configuration: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                layout: { padding: 4 },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 8, padding: 13 },
                    },
                },
            },
        }
    );

    renderChart(
        'user-role-chart',
        data.roles.labels,
        [{
            label: 'User accounts',
            data: data.roles.values,
            backgroundColor: colors,
            borderColor: '#fff',
            borderWidth: 3,
            hoverOffset: 5,
        }],
        {
            type: 'doughnut',
            configuration: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                layout: { padding: 4 },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 8, padding: 13 },
                    },
                },
            },
        }
    );
})();

(() => {
    const themeButton = document.getElementById('staff-theme-toggle');
    const themeStorageKey = 'shrcms-staff-theme';

    const applyTheme = (isDark, persist = false) => {
        document.body.classList.toggle('staff-theme-dark', isDark);

        if (themeButton) {
            themeButton.setAttribute('aria-pressed', String(isDark));
            themeButton.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
            themeButton.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
            themeButton.querySelector('svg:first-child').hidden = isDark;
            themeButton.querySelector('.staff-theme-sun').hidden = !isDark;
        }

        if (persist) {
            window.localStorage.setItem(themeStorageKey, isDark ? 'dark' : 'light');
        }

        window.dispatchEvent(new CustomEvent('staff-theme-change', { detail: { isDark } }));
    };

    if (themeButton) {
        applyTheme(window.localStorage.getItem(themeStorageKey) === 'dark');
        themeButton.addEventListener('click', () => {
            applyTheme(!document.body.classList.contains('staff-theme-dark'), true);
        });
    }

    const dataElement = document.getElementById('staff-dashboard-chart-data');
    const canvas = document.getElementById('staff-consultation-trend');

    if (!dataElement || !canvas) {
        return;
    }

    if (typeof Chart === 'undefined') {
        throw new Error('Chart.js is required to render the Staff Dashboard trend.');
    }

    const data = JSON.parse(dataElement.textContent || '{}');
    const emptyMessage = canvas.parentElement.querySelector('.staff-chart-empty');

    if (
        !Array.isArray(data.labels) ||
        !Array.isArray(data.values) ||
        data.labels.length !== data.values.length
    ) {
        throw new Error('Staff Dashboard chart data is malformed.');
    }

    if (!data.values.some((value) => Number(value) > 0)) {
        canvas.hidden = true;
        emptyMessage.hidden = false;
        return;
    }

    const isDarkTheme = document.body.classList.contains('staff-theme-dark');
    const chartTextColor = isDarkTheme ? '#aab8c5' : '#718096';
    const chartGridColor = isDarkTheme ? '#2b3f50' : '#edf2f7';
    Chart.defaults.color = chartTextColor;
    Chart.defaults.borderColor = chartGridColor;
    Chart.defaults.font.family = '"Segoe UI", Roboto, Helvetica, Arial, sans-serif';
    Chart.defaults.font.size = 10;
    Chart.defaults.plugins.legend.labels.color = isDarkTheme ? '#c1ccd6' : '#526579';
    Chart.defaults.plugins.tooltip.backgroundColor = '#10283b';
    Chart.defaults.plugins.tooltip.cornerRadius = 8;
    Chart.defaults.plugins.tooltip.padding = 10;

    const chart = new Chart(canvas, {
        type: 'line',
        data: {
            labels: data.labels,
            datasets: [{
                label: 'Consultations',
                data: data.values,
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
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                intersect: false,
                mode: 'index',
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (context) => ` ${context.formattedValue} consultations`,
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        autoSkip: true,
                        maxTicksLimit: 6,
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

    window.addEventListener('staff-theme-change', (event) => {
        const dark = event.detail.isDark;
        const textColor = dark ? '#aab8c5' : '#718096';

        chart.options.scales.x.ticks.color = textColor;
        chart.options.scales.y.ticks.color = textColor;
        chart.options.scales.y.grid.color = dark ? '#2b3f50' : '#edf2f7';
        chart.update();
    });
})();

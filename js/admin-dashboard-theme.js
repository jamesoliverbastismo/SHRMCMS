(() => {
    const themeButton = document.getElementById('admin-theme-toggle');
    if (!themeButton) {
        return;
    }

    const moonIcon = themeButton.querySelector('svg:not(.admin-theme-sun)');
    const sunIcon = themeButton.querySelector('.admin-theme-sun');

    const applyTheme = (theme, persist = false) => {
        const isDark = theme === 'dark';
        document.body.classList.toggle('admin-theme-dark', isDark);
        themeButton.setAttribute('aria-pressed', String(isDark));
        themeButton.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
        themeButton.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
        moonIcon.hidden = isDark;
        sunIcon.hidden = !isDark;

        if (persist) {
            window.localStorage.setItem('shrcms-admin-theme', isDark ? 'dark' : 'light');
        }

        document.dispatchEvent(new CustomEvent('admin-theme-change', { detail: { dark: isDark } }));
    };

    const savedTheme = window.localStorage.getItem('shrcms-admin-theme');
    applyTheme(savedTheme === 'dark' ? 'dark' : 'light');

    themeButton.addEventListener('click', () => {
        const nextTheme = document.body.classList.contains('admin-theme-dark') ? 'light' : 'dark';
        applyTheme(nextTheme, true);
    });
})();

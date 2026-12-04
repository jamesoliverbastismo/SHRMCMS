(() => {
    const storageKey = 'shrcms-theme';
    const legacyKeys = [
        'shrcms-admin-theme',
        'shrcms-staff-theme',
        'shrcms-login-theme',
    ];
    const themeButtons = document.querySelectorAll(
        '#admin-theme-toggle, #staff-theme-toggle, #portal-theme-toggle, #loginThemeToggle'
    );

    const storedTheme = window.localStorage.getItem(storageKey);
    const legacyThemes = legacyKeys.map((key) => window.localStorage.getItem(key));
    const initialTheme = storedTheme || (legacyThemes.includes('dark') ? 'dark' : 'light');

    const applyTheme = (isDark, persist = false) => {
        document.body.classList.toggle('shrcms-theme-dark', isDark);
        document.body.classList.toggle('admin-theme-dark', isDark);
        document.body.classList.toggle('staff-theme-dark', isDark);
        document.body.classList.toggle('student-theme-dark', isDark);
        document.body.classList.toggle('teacher-theme-dark', isDark);
        document.body.dataset.theme = isDark ? 'dark' : 'light';

        themeButtons.forEach((button) => {
            button.setAttribute('aria-pressed', String(isDark));
            button.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
            button.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';

            const icons = button.querySelectorAll('svg');
            if (icons.length > 1) {
                icons[0].hidden = isDark;
                icons[1].hidden = !isDark;
            }
        });

        if (persist) {
            window.localStorage.setItem(storageKey, isDark ? 'dark' : 'light');
            legacyKeys.forEach((key) => {
                window.localStorage.setItem(key, isDark ? 'dark' : 'light');
            });
        } else if (storedTheme === null) {
            window.localStorage.setItem(storageKey, initialTheme);
        }

        document.dispatchEvent(new CustomEvent('admin-theme-change', { detail: { dark: isDark } }));
        window.dispatchEvent(new CustomEvent('staff-theme-change', { detail: { isDark } }));
        document.dispatchEvent(new CustomEvent('shrcms-theme-change', { detail: { dark: isDark } }));
    };

    applyTheme(initialTheme === 'dark');

    themeButtons.forEach((button) => {
        button.addEventListener('click', () => {
            applyTheme(!document.body.classList.contains('shrcms-theme-dark'), true);
        });
    });

    window.addEventListener('storage', (event) => {
        if (event.key === storageKey && event.newValue !== null) {
            applyTheme(event.newValue === 'dark');
        }
    });
})();


document.addEventListener("DOMContentLoaded", function () {
    const passwordInput = document.getElementById("loginPassword");
    const toggleButton = document.getElementById("togglePassword");
    const toggleIcon = toggleButton ? toggleButton.querySelector("img") : null;

    if (passwordInput && toggleButton && toggleIcon) {
        toggleButton.addEventListener("click", function () {
            const isPasswordHidden = passwordInput.type === "password";

            passwordInput.type = isPasswordHidden ? "text" : "password";

            toggleIcon.src = isPasswordHidden
                ? toggleButton.dataset.hideIcon
                : toggleButton.dataset.showIcon;

            toggleButton.setAttribute(
                "aria-label",
                isPasswordHidden ? "Hide password" : "Show password"
            );

            toggleButton.setAttribute(
                "aria-pressed",
                isPasswordHidden ? "true" : "false"
            );

            passwordInput.focus();
        });
    }

    const themeToggle = document.getElementById("loginThemeToggle");

    if (!themeToggle) {
        return;
    }

    function applyTheme(theme) {
        const isDark = theme === "dark";

        document.body.dataset.theme = isDark ? "dark" : "light";
        themeToggle.setAttribute("aria-pressed", isDark ? "true" : "false");
        themeToggle.setAttribute(
            "aria-label",
            isDark ? "Switch to light mode" : "Switch to dark mode"
        );
        themeToggle.title = isDark ? "Switch to light mode" : "Switch to dark mode";
    }

    applyTheme(window.localStorage.getItem("shrcms-login-theme") === "dark" ? "dark" : "light");

    themeToggle.addEventListener("click", function () {
        const nextTheme = document.body.dataset.theme === "dark" ? "light" : "dark";

        applyTheme(nextTheme);
        window.localStorage.setItem("shrcms-login-theme", nextTheme);
    });
});

document.addEventListener("DOMContentLoaded", function () {
    const form = document.querySelector("[data-public-contact-form]");

    if (!form) {
        return;
    }

    const status = form.querySelector(".contact-form-status");

    form.addEventListener("submit", function (event) {
        event.preventDefault();

        if (!form.reportValidity()) {
            return;
        }

        const formData = new FormData(form);
        const name = String(formData.get("name") || "").trim();
        const email = String(formData.get("email") || "").trim();
        const subject = String(formData.get("subject") || "").replace(/[\r\n]+/g, " ").trim();
        const message = String(formData.get("message") || "").trim();
        const body = [
            `Name: ${name}`,
            `Email: ${email}`,
            "",
            message
        ].join("\n");
        const mailto = `${form.action}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`;

        if (status) {
            status.textContent = "Your email app should open with the message ready to send.";
        }

        window.location.href = mailto;
    });
});

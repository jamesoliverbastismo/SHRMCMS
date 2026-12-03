document.addEventListener('DOMContentLoaded', () => {
    const confirmPattern = /^\s*return\s+confirm\(\s*(['"])([\s\S]*?)\1\s*\)\s*;?\s*$/;

    document.querySelectorAll('a[onclick], form[onsubmit]').forEach((element) => {
        const attribute = element instanceof HTMLAnchorElement ? 'onclick' : 'onsubmit';
        const handler = element.getAttribute(attribute) || '';
        const match = handler.match(confirmPattern);

        if (match) {
            element.dataset.swalConfirm = match[2];
            element.removeAttribute(attribute);
        }
    });

    const askForConfirmation = async (message) => {
        if (window.Swal) {
            const result = await window.Swal.fire({
                title: 'Are you sure?',
                text: message,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Continue',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#1454bd',
                cancelButtonColor: '#64748b',
                reverseButtons: true,
                focusCancel: true
            });
            return result.isConfirmed;
        }

        console.error('SweetAlert2 did not load; falling back to the browser confirmation dialog.');
        return window.confirm(message);
    };

    document.addEventListener('click', async (event) => {
        if (!(event.target instanceof Element)) return;

        const link = event.target.closest('a[data-swal-confirm]');
        if (!(link instanceof HTMLAnchorElement)) return;

        event.preventDefault();
        if (link.dataset.swalPending === 'true') return;
        link.dataset.swalPending = 'true';

        if (await askForConfirmation(link.dataset.swalConfirm || 'Continue with this action?')) {
            window.location.assign(link.href);
        } else {
            delete link.dataset.swalPending;
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-swal-confirm')) return;

        if (form.dataset.swalConfirmed === 'true') {
            delete form.dataset.swalConfirmed;
            return;
        }

        event.preventDefault();
        if (form.dataset.swalPending === 'true') return;
        form.dataset.swalPending = 'true';

        if (await askForConfirmation(form.dataset.swalConfirm || 'Continue with this action?')) {
            form.dataset.swalConfirmed = 'true';
            delete form.dataset.swalPending;
            const submitter = event.submitter instanceof HTMLElement ? event.submitter : undefined;
            if (typeof form.requestSubmit === 'function') {
                submitter ? form.requestSubmit(submitter) : form.requestSubmit();
            } else {
                HTMLFormElement.prototype.submit.call(form);
            }
        } else {
            delete form.dataset.swalPending;
        }
    });
});

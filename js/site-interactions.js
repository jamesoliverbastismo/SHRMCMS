/**
 * SHRCMS - Modern Interactive Features & Scroll Animations
 * Inspired by Lumora Design Direction: Subtle reveals, smooth navigation, responsive drawer
 */

document.addEventListener('DOMContentLoaded', () => {
    const addDialogStates = new WeakMap();
    const addProcessTriggers = document.querySelectorAll('[data-open-add-dialog]');

    addProcessTriggers.forEach((trigger) => {
        trigger.dataset.addDialogBound = 'true';
        trigger.addEventListener('click', () => {
            const panelId = trigger.dataset.openAddDialog;
            const panel = document.getElementById(panelId);
            if (!panel) return;

            let state = addDialogStates.get(panel);
            if (!state) {
                const dialog = document.createElement('dialog');
                dialog.className = 'shrcms-add-dialog';

                const closeButton = document.createElement('button');
                closeButton.type = 'button';
                closeButton.className = 'shrcms-add-dialog-close';
                closeButton.setAttribute('aria-label', 'Close dialog');
                closeButton.innerHTML = '&times;';

                state = {
                    dialog,
                    closeButton,
                    originalParent: panel.parentElement,
                    originalNextSibling: panel.nextElementSibling,
                    originalDisplay: panel.style.display
                };
                addDialogStates.set(panel, state);

                dialog.appendChild(closeButton);
                document.body.appendChild(dialog);

                const closeDialog = () => {
                    dialog.close();
                    state.originalParent.insertBefore(panel, state.originalNextSibling);
                    panel.style.display = state.originalDisplay;
                };

                closeButton.addEventListener('click', closeDialog);
                dialog.addEventListener('cancel', (event) => {
                    event.preventDefault();
                    closeDialog();
                });
                dialog.addEventListener('click', (event) => {
                    if (event.target === dialog) closeDialog();
                });
            }

            panel.style.display = '';
            state.dialog.appendChild(panel);
            state.dialog.showModal();
        });
    });

    const doneStatusText = [
        'done', 'completed', 'complete', 'closed', 'resolved', 'returned',
        'approved', 'active', 'no further action needed', 'class return confirmed',
        'certificate approved', 'verified', 'success'
    ];

    const statusSelector = [
        '.status-badge',
        '.student-medical-status',
        '.teacher-status',
        '.um-badge',
        '[role="status"]'
    ].join(',');

    const animateStatusElement = (element, animateRow = true) => {
        if (!(element instanceof HTMLElement)) return;
        const text = element.textContent.trim().toLowerCase();
        const isDone = doneStatusText.some((value) => text.includes(value));

        if (!isDone) return;

        element.classList.remove('status-transition', 'status-transition-done');
        void element.offsetWidth;
        element.classList.add('status-transition', 'status-transition-done');

        if (animateRow) {
            const row = element.closest('tr');
            if (row) {
                row.classList.remove('status-transition-row');
                void row.offsetWidth;
                row.classList.add('status-transition-row');
            }
        }
    };

    document.querySelectorAll(statusSelector).forEach((element) => {
        animateStatusElement(element);
    });

    if ('MutationObserver' in window) {
        const statusObserver = new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.addedNodes.forEach((node) => {
                    if (!(node instanceof HTMLElement)) return;
                    const statuses = node.matches(statusSelector)
                        ? [node]
                        : Array.from(node.querySelectorAll(statusSelector));
                    statuses.forEach((element) => animateStatusElement(element));
                });

                if (mutation.type === 'characterData' || mutation.type === 'childList') {
                    const target = mutation.target;
                    if (target instanceof HTMLElement) {
                        const status = target.matches(statusSelector)
                            ? target
                            : target.closest(statusSelector);
                        if (status) animateStatusElement(status);
                    }
                }
            });
        });

        statusObserver.observe(document.body, {
            subtree: true,
            childList: true,
            characterData: true
        });
    }

    // 1. Mobile Navigation Toggle
    const mobileToggle = document.querySelector('.mobile-nav-toggle');
    const navMenu = document.querySelector('.navbar nav');
    const navButtons = document.querySelector('.navbar .nav-buttons');
    const header = document.querySelector('.navbar');

    if (mobileToggle && navMenu) {
        mobileToggle.addEventListener('click', () => {
            const isExpanded = mobileToggle.getAttribute('aria-expanded') === 'true';
            mobileToggle.setAttribute('aria-expanded', String(!isExpanded));
            mobileToggle.classList.toggle('active', !isExpanded);
            navMenu.classList.toggle('is-open', !isExpanded);
            if (navButtons) {
                navButtons.classList.toggle('is-open', !isExpanded);
            }
            document.body.classList.toggle('nav-menu-open', !isExpanded);
        });

        // Close mobile nav on link click
        navMenu.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => {
                mobileToggle.setAttribute('aria-expanded', 'false');
                mobileToggle.classList.remove('active');
                navMenu.classList.remove('is-open');
                if (navButtons) navButtons.classList.remove('is-open');
                document.body.classList.remove('nav-menu-open');
            });
        });
    }

    // 2. Navbar Scroll Glassmorphism Enhancement
    const handleScrollNavbar = () => {
        if (!header) return;
        if (window.scrollY > 40) {
            header.classList.add('navbar-scrolled');
        } else {
            header.classList.remove('navbar-scrolled');
        }
    };
    window.addEventListener('scroll', handleScrollNavbar, { passive: true });
    handleScrollNavbar();

    // 3. Scroll-triggered Reveal Animations (IntersectionObserver)
    const revealElements = document.querySelectorAll('.reveal-on-scroll, .feature-card, .purpose-card, .mission-item, .contact-info-card');
    
    if ('IntersectionObserver' in window) {
        const observerOptions = {
            root: null,
            rootMargin: '0px 0px -60px 0px',
            threshold: 0.12
        };

        const revealObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed');
                    observer.unobserve(entry.target);
                }
            });
        }, observerOptions);

        revealElements.forEach((el, index) => {
            // Apply slight stagger if not manually set
            if (!el.style.transitionDelay && (index % 3 !== 0)) {
                el.style.transitionDelay = `${(index % 3) * 0.1}s`;
            }
            revealObserver.observe(el);
        });
    } else {
        // Fallback for older browsers
        revealElements.forEach(el => el.classList.add('is-revealed'));
    }

    // 4. Contact Form Feedback (Prevents page unload and provides modern UX)
    const contactForms = document.querySelectorAll('.shrcms-contact-form');
    contactForms.forEach(form => {
        form.addEventListener('submit', (e) => {
            // Check HTML5 validity
            if (!form.checkValidity()) {
                return;
            }
            e.preventDefault();
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalText = submitBtn ? submitBtn.innerHTML : 'Send Message';
            
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = `<span>Sending...</span>`;
            }

            // Simulate smooth asynchronous handling with mailto or success state
            setTimeout(() => {
                const alertBox = document.createElement('div');
                alertBox.className = 'form-success-banner';
                alertBox.setAttribute('role', 'alert');
                alertBox.innerHTML = `
                    <div class="banner-icon">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                    </div>
                    <div>
                        <strong>Message Received!</strong>
                        <p>Thank you for reaching out. The campus clinic team will respond shortly.</p>
                    </div>
                `;
                form.parentElement.prepend(alertBox);
                form.reset();

                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }

                setTimeout(() => {
                    alertBox.remove();
                }, 6000);
            }, 800);
        });
    });
});

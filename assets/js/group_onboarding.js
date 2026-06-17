(function () {
    const root = document.querySelector('[data-hig-onboarding]');

    if (!root) {
        return;
    }

    const form = root.querySelector('[data-hig-onboarding-form]');
    const steps = Array.from(root.querySelectorAll('[data-hig-step]'));
    const stepLabel = root.querySelector('[data-hig-step-label]');
    const progressText = root.querySelector('[data-hig-progress-text]');
    const progressBar = root.querySelector('[data-hig-progress-bar]');
    const serverErrors = root.querySelector('[data-server-errors]');
    let currentIndex = serverErrors ? 1 : 0;
    let isSubmitting = false;

    function setStep(index) {
        currentIndex = Math.max(0, Math.min(index, steps.length - 1));

        steps.forEach(function (step, stepIndex) {
            step.classList.toggle('is-active', stepIndex === currentIndex);
        });

        const percent = Math.round(((currentIndex + 1) / steps.length) * 100);
        if (stepLabel) {
            stepLabel.textContent = 'Step ' + (currentIndex + 1) + ' of ' + steps.length;
        }
        if (progressText) {
            progressText.textContent = percent + '%';
        }
        if (progressBar) {
            progressBar.style.width = percent + '%';
        }

        root.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }

    function markInvalid(input, invalid) {
        input.classList.toggle('is-invalid', Boolean(invalid));
    }

    function validateAccountStep() {
        const step = root.querySelector('[data-hig-step="account"]');
        const fields = Array.from(step.querySelectorAll('input[required]'));
        let valid = true;

        fields.forEach(function (field) {
            const invalid = !field.checkValidity();
            markInvalid(field, invalid);
            valid = valid && !invalid;
        });

        const password = form.querySelector('[data-hig-password]');
        const confirmPassword = form.querySelector('[data-hig-confirm-password]');
        if (password && confirmPassword && password.value !== confirmPassword.value) {
            markInvalid(confirmPassword, true);
            confirmPassword.setCustomValidity('Passwords do not match.');
            valid = false;
        } else if (confirmPassword) {
            confirmPassword.setCustomValidity('');
        }

        if (!valid) {
            const firstInvalid = step.querySelector('.is-invalid');
            if (firstInvalid) {
                firstInvalid.focus();
            }
        }

        return valid;
    }

    function validateIntentStep() {
        const selected = form.querySelector('input[name="buyer_type"]:checked');
        const options = Array.from(form.querySelectorAll('input[name="buyer_type"]'));

        options.forEach(function (option) {
            markInvalid(option, !selected);
        });

        if (!selected && options[0]) {
            options[0].focus();
        }

        return Boolean(selected);
    }

    function validateCurrentStep() {
        const stepName = steps[currentIndex].dataset.higStep;

        if (stepName === 'account') {
            return validateAccountStep();
        }

        if (stepName === 'intent') {
            return validateIntentStep();
        }

        return true;
    }

    root.querySelectorAll('[data-hig-next]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (validateCurrentStep()) {
                setStep(currentIndex + 1);
            }
        });
    });

    root.querySelectorAll('[data-hig-back]').forEach(function (button) {
        button.addEventListener('click', function () {
            setStep(currentIndex - 1);
        });
    });

    form.addEventListener('input', function (event) {
        if (event.target.matches('input')) {
            markInvalid(event.target, false);
            event.target.setCustomValidity('');
        }
    });

    form.addEventListener('submit', function (event) {
        if (isSubmitting) {
            return;
        }

        if (!validateAccountStep() || !validateIntentStep()) {
            event.preventDefault();
            setStep(!validateAccountStep() ? 1 : 2);
            return;
        }

        event.preventDefault();
        isSubmitting = true;
        setStep(steps.length - 1);

        const submitButton = form.querySelector('[data-hig-submit]');
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Creating account...';
        }

        window.setTimeout(function () {
            form.submit();
        }, 450);
    });

    setStep(currentIndex);
})();

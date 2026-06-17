document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const mobileQuery = window.matchMedia('(max-width: 991.98px)');

    function isMobileViewport() {
        return mobileQuery.matches;
    }

    document.querySelectorAll('[data-group-sidebar-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (isMobileViewport()) {
                body.classList.toggle('group-sidebar-open');
                body.classList.remove('group-sidebar-collapsed');
                return;
            }

            body.classList.toggle('group-sidebar-collapsed');
            body.classList.remove('group-sidebar-open');
        });
    });

    document.querySelectorAll('[data-group-sidebar-close]').forEach(function (element) {
        element.addEventListener('click', function () {
            body.classList.remove('group-sidebar-open');
        });
    });

    document.querySelectorAll('.group-sidebar a').forEach(function (link) {
        link.addEventListener('click', function () {
            if (isMobileViewport()) {
                body.classList.remove('group-sidebar-open');
            }
        });
    });

    window.addEventListener('resize', function () {
        if (!isMobileViewport()) {
            body.classList.remove('group-sidebar-open');
        } else {
            body.classList.remove('group-sidebar-collapsed');
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            body.classList.remove('group-sidebar-open');
        }
    });

    document.querySelectorAll('[data-onboarding-root]').forEach(function (root) {
        const steps = Array.from(root.querySelectorAll('[data-onboarding-step]'));
        const order = ['welcome', 'account', 'verify', 'intent', 'success'];
        const progressText = root.querySelector('.onboarding-progress strong');
        const progressLabel = root.querySelector('.onboarding-progress span');
        const progressBar = root.querySelector('.onboarding-progress-track span');
        let activeStep = root.dataset.initialStep || 'welcome';
        let countdownTimer = null;

        function endpoint(path) {
            const baseUrl = typeof window.HIG_BASE_URL === 'string' ? window.HIG_BASE_URL.replace(/\/$/, '') : '';
            return baseUrl + path;
        }

        function setStep(step) {
            activeStep = step;
            steps.forEach(function (item) {
                item.classList.toggle('is-active', item.dataset.onboardingStep === step);
            });

            const index = Math.max(0, order.indexOf(step));
            const percent = Math.round(((index + 1) / order.length) * 100);
            if (progressText) {
                progressText.textContent = percent + '%';
            }
            if (progressLabel) {
                progressLabel.textContent = 'Step ' + Math.min(index + 1, order.length) + ' of ' + order.length;
            }
            if (progressBar) {
                progressBar.style.width = percent + '%';
            }
        }

        root.querySelectorAll('[data-onboarding-next]').forEach(function (button) {
            button.addEventListener('click', function () {
                setStep(button.dataset.onboardingNext);
            });
        });

        const passwordInput = root.querySelector('[data-password-input]');
        const passwordHint = root.querySelector('[data-password-hint]');
        if (passwordInput && passwordHint) {
            passwordInput.addEventListener('input', function () {
                const value = passwordInput.value;
                const strong = value.length >= 8 && /[A-Za-z]/.test(value) && /\d/.test(value);
                passwordHint.classList.toggle('is-strong', strong);
                passwordHint.textContent = strong
                    ? 'Good password. Keep it private.'
                    : 'Use 8+ characters with letters and numbers.';
            });
        }

        const otpBoxes = Array.from(root.querySelectorAll('[data-otp-box]'));
        const otpValue = root.querySelector('[data-otp-value]');
        const otpMessage = root.querySelector('[data-otp-message]');
        const countdownNode = root.querySelector('[data-otp-countdown]');
        const verifyButton = root.querySelector('[data-verify-otp]');
        const resendButton = root.querySelector('[data-resend-otp]');

        function syncOtpValue() {
            if (!otpValue) {
                return '';
            }
            otpValue.value = otpBoxes.map(function (box) { return box.value; }).join('');
            return otpValue.value;
        }

        function setOtpMessage(message, isError) {
            if (!otpMessage) {
                return;
            }
            otpMessage.innerHTML = message;
            otpMessage.style.color = isError ? '#b42318' : '#0b7a61';
        }

        function startCountdown(seconds) {
            if (!countdownNode && !resendButton) {
                return;
            }

            window.clearInterval(countdownTimer);
            let remaining = seconds;
            if (resendButton) {
                resendButton.disabled = true;
            }

            countdownTimer = window.setInterval(function () {
                remaining -= 1;
                const minutes = Math.floor(Math.max(0, remaining) / 60);
                const secs = Math.max(0, remaining) % 60;
                if (countdownNode) {
                    countdownNode.textContent = String(minutes).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
                }
                if (resendButton && remaining <= 540) {
                    resendButton.disabled = false;
                }
                if (remaining <= 0) {
                    window.clearInterval(countdownTimer);
                    if (resendButton) {
                        resendButton.disabled = false;
                    }
                }
            }, 1000);
        }

        otpBoxes.forEach(function (box, index) {
            box.addEventListener('input', function () {
                box.value = box.value.replace(/\D/g, '').slice(0, 1);
                syncOtpValue();
                if (box.value && otpBoxes[index + 1]) {
                    otpBoxes[index + 1].focus();
                }
            });

            box.addEventListener('keydown', function (event) {
                if (event.key === 'Backspace' && !box.value && otpBoxes[index - 1]) {
                    otpBoxes[index - 1].focus();
                }
            });

            box.addEventListener('paste', function (event) {
                event.preventDefault();
                const pasted = (event.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
                pasted.split('').forEach(function (digit, pasteIndex) {
                    if (otpBoxes[pasteIndex]) {
                        otpBoxes[pasteIndex].value = digit;
                    }
                });
                syncOtpValue();
                if (otpBoxes[Math.min(pasted.length, 5)]) {
                    otpBoxes[Math.min(pasted.length, 5)].focus();
                }
            });
        });

        if (verifyButton) {
            verifyButton.addEventListener('click', function () {
                const otp = syncOtpValue();
                if (otp.length !== 6) {
                    setOtpMessage('Enter the complete 6-digit code.', true);
                    return;
                }

                verifyButton.disabled = true;
                const formData = new FormData();
                formData.append('otp', otp);

                fetch(endpoint('/ajax/group_verify_otp.php'), {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin'
                })
                    .then(function (response) { return response.json(); })
                    .then(function (payload) {
                        if (!payload.success) {
                            setOtpMessage(payload.message || 'Could not verify code.', true);
                            return;
                        }
                        setOtpMessage(payload.message || 'Phone number verified.', false);
                        window.clearInterval(countdownTimer);
                        setStep('intent');
                    })
                    .catch(function () {
                        setOtpMessage('Could not verify code. Please try again.', true);
                    })
                    .finally(function () {
                        verifyButton.disabled = false;
                    });
            });
        }

        if (resendButton) {
            resendButton.addEventListener('click', function () {
                resendButton.disabled = true;
                fetch(endpoint('/ajax/group_send_otp.php'), {
                    method: 'POST',
                    credentials: 'same-origin'
                })
                    .then(function (response) { return response.json(); })
                    .then(function (payload) {
                        if (!payload.success) {
                            setOtpMessage(payload.message || 'Could not send code.', true);
                            return;
                        }
                        const debug = payload.debug_otp ? ' Development OTP: <strong>' + payload.debug_otp + '</strong>' : '';
                        setOtpMessage((payload.message || 'Verification code sent.') + debug, false);
                        otpBoxes.forEach(function (box) { box.value = ''; });
                        syncOtpValue();
                        if (otpBoxes[0]) {
                            otpBoxes[0].focus();
                        }
                        startCountdown(payload.expires_in || 600);
                    })
                    .catch(function () {
                        setOtpMessage('Could not send code. Please try again.', true);
                    });
            });
        }

        if (activeStep === 'verify') {
            startCountdown(600);
            if (otpBoxes[0]) {
                otpBoxes[0].focus();
            }
        }

        setStep(activeStep);
    });

});

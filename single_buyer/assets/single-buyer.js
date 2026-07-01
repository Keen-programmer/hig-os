document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const sidebar = document.querySelector('.single-sidebar');
    const overlay = document.querySelector('[data-sidebar-overlay]');
    const mobileQuery = window.matchMedia('(max-width: 991.98px)');

    function isMobileViewport() {
        return mobileQuery.matches;
    }

    function openSidebar() {
        if (!sidebar) {
            return;
        }
        sidebar.classList.add('open');
        if (overlay) {
            overlay.classList.add('show');
        }
        body.classList.add('single-sidebar-open');
        body.classList.remove('single-sidebar-collapsed');
    }

    function closeSidebar() {
        if (sidebar) {
            sidebar.classList.remove('open');
        }
        if (overlay) {
            overlay.classList.remove('show');
        }
        body.classList.remove('single-sidebar-open');
    }

    document.querySelectorAll('[data-sidebar-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (isMobileViewport()) {
                if (sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                } else {
                    openSidebar();
                }
                return;
            }

            body.classList.toggle('single-sidebar-collapsed');
            body.classList.remove('single-sidebar-open');
        });
    });

    document.querySelectorAll('[data-sidebar-close], [data-sidebar-overlay]').forEach(function (element) {
        element.addEventListener('click', function () {
            closeSidebar();
        });
    });

    document.querySelectorAll('.single-sidebar a').forEach(function (link) {
        link.addEventListener('click', function () {
            if (isMobileViewport()) {
                closeSidebar();
            }
        });
    });

    window.addEventListener('resize', function () {
        if (!isMobileViewport()) {
            closeSidebar();
        } else {
            body.classList.remove('single-sidebar-collapsed');
        }
    });

    const logoutModal = document.querySelector('[data-single-logout-modal]');
    const logoutConfirm = document.querySelector('[data-single-logout-confirm]');
    const logoutCancel = document.querySelector('[data-single-logout-cancel]');
    let pendingLogoutUrl = '';

    function openLogoutModal(url) {
        pendingLogoutUrl = url;
        if (logoutConfirm) {
            logoutConfirm.setAttribute('href', pendingLogoutUrl);
        }
        if (logoutModal) {
            logoutModal.hidden = false;
            body.classList.add('single-logout-open');
            if (logoutCancel) {
                logoutCancel.focus();
            }
            return;
        }
        if (window.confirm('Are you sure you want to log out?')) {
            window.location.href = pendingLogoutUrl;
        }
    }

    function closeLogoutModal() {
        if (!logoutModal) {
            return;
        }
        logoutModal.hidden = true;
        body.classList.remove('single-logout-open');
    }

    document.querySelectorAll('[data-confirm-logout]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            closeSidebar();
            openLogoutModal(link.getAttribute('href'));
        });
    });

    if (logoutCancel) {
        logoutCancel.addEventListener('click', function () {
            closeLogoutModal();
        });
    }

    if (logoutModal) {
        logoutModal.addEventListener('click', function (event) {
            if (event.target === logoutModal) {
                closeLogoutModal();
            }
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
            closeLogoutModal();
        }
    });

    if (!isMobileViewport()) {
        body.classList.remove('single-sidebar-open');
    }

    (function initSingleBuyerProfileDropdown() {
        const toggles = Array.from(document.querySelectorAll('[data-single-profile-toggle]'));
        const dropdown = document.querySelector('[data-single-profile-dropdown]');
        let activeToggle = null;

        if (!toggles.length || !dropdown) {
            return;
        }

        function positionDropdown(toggle) {
            if (!toggle) {
                return;
            }

            const rect = toggle.getBoundingClientRect();
            const width = Math.min(280, window.innerWidth - 24);
            const left = Math.max(12, Math.min(rect.right - width, window.innerWidth - width - 12));
            const top = rect.bottom + window.scrollY + 10;

            dropdown.style.width = width + 'px';
            dropdown.style.left = left + 'px';
            dropdown.style.top = top + 'px';
        }

        function closeProfileDropdown() {
            dropdown.classList.remove('is-open');
            toggles.forEach(function (toggle) {
                toggle.setAttribute('aria-expanded', 'false');
            });
        }

        toggles.forEach(function (toggle) {
            toggle.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();

                if (dropdown.classList.contains('is-open') && activeToggle === toggle) {
                    closeProfileDropdown();
                    return;
                }

                activeToggle = toggle;
                positionDropdown(toggle);
                dropdown.classList.add('is-open');
                toggles.forEach(function (button) {
                    button.setAttribute('aria-expanded', button === toggle ? 'true' : 'false');
                });
            });
        });

        document.addEventListener('click', function (event) {
            if (dropdown.contains(event.target) || event.target.closest('[data-single-profile-toggle]')) {
                return;
            }

            closeProfileDropdown();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeProfileDropdown();
            }
        });

        window.addEventListener('resize', function () {
            if (dropdown.classList.contains('is-open')) {
                positionDropdown(activeToggle);
            }
        });

        window.addEventListener('scroll', function () {
            if (dropdown.classList.contains('is-open')) {
                positionDropdown(activeToggle);
            }
        }, true);
    })();

    document.querySelectorAll('form[data-prevent-double-submit]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.submitting = 'true';
            const button = form.querySelector('button[type="submit"]');

            if (!button) {
                return;
            }

            button.dataset.originalText = button.textContent;
            button.disabled = true;
            button.textContent = 'Saving...';
        });
    });

    (function initSingleBuyerNotifications() {
        const buttons = Array.from(document.querySelectorAll('[data-notification-toggle]'));

        if (!buttons.length) {
            return;
        }

        const dropdown = document.createElement('div');
        dropdown.className = 'notification-dropdown single-notification-dropdown';
        dropdown.setAttribute('role', 'dialog');
        dropdown.setAttribute('aria-label', 'Notifications');
        document.body.appendChild(dropdown);

        let activeButton = null;

        function endpoint() {
            const baseUrl = typeof window.HIG_BASE_URL === 'string' ? window.HIG_BASE_URL.replace(/\/$/, '') : '';
            return baseUrl + '/ajax/notifications.php';
        }

        function escapeHtml(value) {
            const span = document.createElement('span');
            span.textContent = value || '';
            return span.innerHTML;
        }

        function updateBadges(count) {
            document.querySelectorAll('[data-notification-badge]').forEach(function (badge) {
                if (count > 0) {
                    badge.textContent = count > 99 ? '99+' : String(count);
                    badge.classList.add('has-count');
                    badge.hidden = false;
                    return;
                }

                badge.textContent = '';
                badge.classList.remove('has-count');
                badge.hidden = true;
            });
        }

        function positionDropdown(button) {
            if (!button) {
                return;
            }

            const rect = button.getBoundingClientRect();
            const width = Math.min(380, window.innerWidth - 24);
            const left = Math.max(12, Math.min(rect.right - width, window.innerWidth - width - 12));
            const top = rect.bottom + window.scrollY + 10;

            dropdown.style.width = width + 'px';
            dropdown.style.left = left + 'px';
            dropdown.style.top = top + 'px';
        }

        function emptyState(message, icon) {
            return '<div class="notification-empty"><i class="bi ' + (icon || 'bi-bell') + '"></i><span>' + escapeHtml(message) + '</span></div>';
        }

        function renderDropdown(response) {
            const notifications = Array.isArray(response.notifications) ? response.notifications : [];
            const items = notifications.length ? notifications.map(function (item) {
                const itemClass = Number(item.is_read) ? 'notification-item' : 'notification-item is-unread';
                return '<a class="' + itemClass + '" href="' + escapeHtml(item.url || '#') + '" data-notification-id="' + Number(item.id || 0) + '">' +
                    '<span class="notification-dot"></span>' +
                    '<span><strong>' + escapeHtml(item.title) + '</strong><small>' + escapeHtml(item.message) + '</small><em>' + escapeHtml(item.time || item.time_ago || '') + '</em></span>' +
                    '</a>';
            }).join('') : emptyState('No notifications yet.');

            dropdown.innerHTML =
                '<div class="notification-head"><strong>Notifications</strong><button type="button" data-notification-mark-all>Mark all as read</button></div>' +
                '<div class="notification-list">' + items + '</div>' +
                '<a class="notification-view-all" href="' + escapeHtml(response.view_all_url || '#') + '">View all notifications</a>';
        }

        function renderError(message) {
            dropdown.innerHTML =
                '<div class="notification-head"><strong>Notifications</strong></div>' +
                '<div class="notification-list">' + emptyState(message || 'Could not load notifications.', 'bi-exclamation-triangle') + '</div>';
        }

        function fetchNotifications(button) {
            if (button) {
                dropdown.innerHTML = '<div class="notification-empty"><i class="bi bi-arrow-repeat"></i><span>Loading notifications...</span></div>';
                positionDropdown(button);
                dropdown.classList.add('is-open');
            }

            const url = endpoint() + '?action=fetch_recent&context=single_buyer';

            fetch(url, { credentials: 'same-origin' })
                .then(function (response) {
                    return response.json();
                })
                .then(function (response) {
                    if (!response || !(response.ok || response.success)) {
                        if (button) {
                            renderError(response && response.message ? response.message : 'Could not load notifications.');
                            positionDropdown(button);
                        }
                        return;
                    }

                    updateBadges(Number(response.unread_count || 0));
                    if (button) {
                        renderDropdown(response);
                        positionDropdown(button);
                    }
                })
                .catch(function () {
                    if (button) {
                        renderError('Could not load notifications.');
                        positionDropdown(button);
                    }
                });
        }

        function postNotificationAction(params) {
            const bodyParams = new URLSearchParams(params);
            bodyParams.set('context', 'single_buyer');

            return fetch(endpoint(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                },
                body: bodyParams.toString(),
            }).then(function (response) {
                return response.json();
            });
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();

                if (dropdown.classList.contains('is-open') && activeButton === button) {
                    dropdown.classList.remove('is-open');
                    return;
                }

                activeButton = button;
                fetchNotifications(button);
            });
        });

        dropdown.addEventListener('click', function (event) {
            const markAll = event.target.closest('[data-notification-mark-all]');
            if (markAll) {
                event.preventDefault();
                postNotificationAction({ action: 'mark_all_read' })
                    .then(function () {
                        updateBadges(0);
                        fetchNotifications(activeButton);
                    })
                    .catch(function () {
                        renderError('Could not load notifications.');
                    });
                return;
            }

            const item = event.target.closest('.notification-item');
            if (!item) {
                return;
            }

            event.preventDefault();
            const href = item.getAttribute('href') || '#';
            const id = item.getAttribute('data-notification-id') || '0';
            postNotificationAction({ action: 'mark_read', id: id }).finally(function () {
                window.location.href = href;
            });
        });

        document.addEventListener('click', function (event) {
            if (dropdown.contains(event.target) || event.target.closest('[data-notification-toggle]')) {
                return;
            }

            dropdown.classList.remove('is-open');
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                dropdown.classList.remove('is-open');
            }
        });

        window.addEventListener('resize', function () {
            if (dropdown.classList.contains('is-open')) {
                positionDropdown(activeButton);
            }
        });

        window.addEventListener('scroll', function () {
            if (dropdown.classList.contains('is-open')) {
                positionDropdown(activeButton);
            }
        }, true);

        fetchNotifications(null);
    })();
});

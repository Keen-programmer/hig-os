$(function () {
    function isMobileViewport() {
        return window.matchMedia('(max-width: 991.98px)').matches;
    }

    $('[data-sidebar-toggle]').on('click', function () {
        if (isMobileViewport()) {
            $('body').toggleClass('sidebar-open').removeClass('sidebar-collapsed');
            return;
        }

        $('body').toggleClass('sidebar-collapsed').removeClass('sidebar-open');
    });

    $('[data-sidebar-close]').on('click', function () {
        $('body').removeClass('sidebar-open');
    });

    $(window).on('resize', function () {
        if (!isMobileViewport()) {
            $('body').removeClass('sidebar-open');
        }
    });

    $(document).on('click', '[data-confirm-logout]', function (event) {
        var href = $(this).attr('href');
        var modalElement = document.getElementById('logoutConfirmModal');
        var proceed = document.querySelector('[data-confirm-logout-proceed]');

        event.preventDefault();

        if (!modalElement || !proceed || typeof bootstrap === 'undefined') {
            window.location.href = href;
            return;
        }

        proceed.setAttribute('href', href);
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    });

    $('[data-property-image-input]').each(function () {
        var input = this;
        var $input = $(input);
        var $preview = $($input.attr('data-preview-target'));
        var $alert = $($input.attr('data-alert-target'));
        var selectedFiles = [];
        var maxSize = 5 * 1024 * 1024;
        var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        var allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

        function showUploadMessage(messages) {
            if (!$alert.length || messages.length === 0) {
                return;
            }

            $alert
                .removeClass('d-none')
                .html(messages.map(function (message) {
                    return $('<div>').text(message).prop('outerHTML');
                }).join(''));
        }

        function syncInputFiles() {
            if (typeof DataTransfer === 'undefined') {
                return;
            }

            var transfer = new DataTransfer();

            selectedFiles.forEach(function (file) {
                transfer.items.add(file);
            });

            input.files = transfer.files;
        }

        function renderPreviews() {
            if (!$preview.length) {
                return;
            }

            $preview.empty();

            selectedFiles.forEach(function (file, index) {
                var imageUrl = URL.createObjectURL(file);
                var $item = $('<div class="property-upload-preview-item">');
                var $image = $('<img class="property-upload-preview-img">').attr('src', imageUrl).attr('alt', file.name);
                var $button = $('<button class="property-upload-preview-remove" type="button" aria-label="Remove image"><i class="bi bi-x-lg"></i></button>');
                var $name = $('<span>').text(file.name);

                $button.on('click', function () {
                    selectedFiles.splice(index, 1);
                    syncInputFiles();
                    renderPreviews();
                });

                $image.on('load', function () {
                    URL.revokeObjectURL(imageUrl);
                });

                $item.append($image, $button, $name);
                $preview.append($item);
            });
        }

        $input.on('change', function () {
            var messages = [];
            selectedFiles = [];

            Array.from(input.files || []).forEach(function (file) {
                var extension = file.name.split('.').pop().toLowerCase();

                if (!allowedTypes.includes(file.type) || !allowedExtensions.includes(extension)) {
                    messages.push(file.name + ' must be a JPG, PNG, or WebP image.');
                    return;
                }

                if (file.size > maxSize) {
                    messages.push(file.name + ' exceeds the 5MB image limit and was not added.');
                    return;
                }

                selectedFiles.push(file);
            });

            if ($alert.length) {
                $alert.addClass('d-none').empty();
            }

            showUploadMessage(messages);
            syncInputFiles();
            renderPreviews();
        });
    });

    $('[data-global-search]').each(function () {
        var $wrap = $(this);
        var $input = $wrap.find('input[type="search"]');
        var searchUrl = $wrap.data('search-url') || (window.HIG_BASE_URL ? window.HIG_BASE_URL + '/ajax/global_search.php' : '../ajax/global_search.php');
        var timer = null;
        var activeIndex = -1;
        var $dropdown = $('<div class="global-search-dropdown" id="globalSearchDropdown" role="listbox" aria-label="Search suggestions"></div>');

        $wrap.append($dropdown);

        function renderState(message, iconClass) {
            $dropdown.html(
                '<div class="global-search-state"><i class="bi ' + iconClass + '"></i><span>' + $('<div>').text(message).html() + '</span></div>'
            ).addClass('is-open');
            $input.attr('aria-expanded', 'true');
        }

        function closeSearch() {
            $dropdown.removeClass('is-open').empty();
            $input.attr('aria-expanded', 'false');
            activeIndex = -1;
        }

        function setActive(index) {
            var $items = $dropdown.find('.global-search-item');
            $items.removeClass('is-active');

            if (!$items.length) {
                activeIndex = -1;
                return;
            }

            activeIndex = Math.max(0, Math.min(index, $items.length - 1));
            $items.eq(activeIndex).addClass('is-active').trigger('focus');
        }

        function renderResults(groups) {
            if (!groups || !groups.length) {
                renderState('No matching records found', 'bi-search');
                return;
            }

            var html = groups.map(function (group) {
                var items = (group.items || []).map(function (item) {
                    return '<a class="global-search-item" role="option" tabindex="-1" href="' + item.url + '">' +
                        '<strong>' + $('<div>').text(item.title || '').html() + '</strong>' +
                        '<span>' + $('<div>').text(item.subtitle || '').html() + '</span>' +
                        '</a>';
                }).join('');

                return '<section class="global-search-group"><h2>' + $('<div>').text(group.label || '').html() + '</h2>' + items + '</section>';
            }).join('');

            $dropdown.html(html).addClass('is-open');
            $input.attr('aria-expanded', 'true');
            activeIndex = -1;
        }

        function runSearch() {
            var query = $.trim($input.val());

            if (query.length < 2) {
                closeSearch();
                return;
            }

            renderState('Searching...', 'bi-arrow-repeat');

            $.getJSON(searchUrl, { q: query })
                .done(function (response) {
                    if (!response || !(response.success || response.ok)) {
                        renderState('Search is unavailable', 'bi-exclamation-circle');
                        return;
                    }

                    renderResults(response.groups || response.results || []);
                })
                .fail(function () {
                    renderState('Search is unavailable', 'bi-exclamation-circle');
                });
        }

        $input.on('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(runSearch, 250);
        });

        $input.on('keydown', function (event) {
            var $items = $dropdown.find('.global-search-item');

            if (!$dropdown.hasClass('is-open') || !$items.length) {
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActive(activeIndex + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActive(activeIndex <= 0 ? $items.length - 1 : activeIndex - 1);
            } else if (event.key === 'Enter' && activeIndex >= 0) {
                event.preventDefault();
                window.location.href = $items.eq(activeIndex).attr('href');
            } else if (event.key === 'Escape') {
                closeSearch();
            }
        });

        $(document).on('click', function (event) {
            if (!$wrap[0].contains(event.target)) {
                closeSearch();
            }
        });
    });

    (function initNotifications() {
        var $buttons = $('[data-notification-toggle]');

        if (!$buttons.length) {
            return;
        }

        var $dropdown = $('<div class="notification-dropdown" role="dialog" aria-label="Notifications"></div>');
        $('body').append($dropdown);

        function endpoint() {
            var baseUrl = typeof window.HIG_BASE_URL === 'string' ? window.HIG_BASE_URL.replace(/\/$/, '') : '';
            return baseUrl + '/ajax/notifications.php';
        }

        function notificationContext() {
            return $('body').hasClass('group-app-body') ? 'buyer' : 'admin';
        }

        function escapeHtml(value) {
            return $('<div>').text(value || '').html();
        }

        function updateBadges(count) {
            $('[data-notification-badge]').each(function () {
                var $badge = $(this);
                if (count > 0) {
                    $badge.text(count > 99 ? '99+' : count).addClass('has-count').show();
                } else {
                    $badge.text('').removeClass('has-count').hide();
                }
            });
        }

        function positionDropdown($button) {
            var offset = $button.offset();
            var width = Math.min(380, $(window).width() - 24);
            var left = Math.max(12, Math.min(offset.left + $button.outerWidth() - width, $(window).width() - width - 12));
            var top = offset.top + $button.outerHeight() + 10;

            $dropdown.css({ width: width + 'px', left: left + 'px', top: top + 'px' });
        }

        function emptyState(message, icon) {
            return '<div class="notification-empty"><i class="bi ' + (icon || 'bi-bell') + '"></i><span>' + escapeHtml(message) + '</span></div>';
        }

        function renderDropdown(response) {
            var notifications = response.notifications || [];
            var items = notifications.length ? notifications.map(function (item) {
                return '<a class="notification-item ' + (item.is_read ? '' : 'is-unread') + '" href="' + item.url + '" data-notification-id="' + item.id + '">' +
                    '<span class="notification-dot"></span>' +
                    '<span><strong>' + escapeHtml(item.title) + '</strong><small>' + escapeHtml(item.message) + '</small><em>' + escapeHtml(item.time || item.time_ago) + '</em></span>' +
                    '</a>';
            }).join('') : emptyState('No notifications yet.');

            $dropdown.html(
                '<div class="notification-head"><strong>Notifications</strong><button type="button" data-notification-mark-all>Mark all as read</button></div>' +
                '<div class="notification-list">' + items + '</div>' +
                '<a class="notification-view-all" href="' + escapeHtml(response.view_all_url || '#') + '">View all</a>'
            );
        }

        function renderError(message) {
            $dropdown.html(
                '<div class="notification-head"><strong>Notifications</strong></div>' +
                '<div class="notification-list">' + emptyState(message || 'Could not load notifications.', 'bi-exclamation-triangle') + '</div>'
            );
        }

        function fetchNotifications(openForButton) {
            if (openForButton) {
                $dropdown.html('<div class="notification-empty"><i class="bi bi-arrow-repeat"></i><span>Loading notifications...</span></div>');
                positionDropdown(openForButton);
                $dropdown.addClass('is-open');
            }

            $.getJSON(endpoint(), { action: 'fetch_recent', context: notificationContext() })
                .done(function (response) {
                    if (!response || !(response.ok || response.success)) {
                        if (openForButton) {
                            renderError(response && response.message ? response.message : 'Could not load notifications.');
                            positionDropdown(openForButton);
                        }
                        return;
                    }

                    updateBadges(response.unread_count || 0);
                    if (openForButton) {
                        renderDropdown(response);
                        positionDropdown(openForButton);
                    }
                })
                .fail(function () {
                    if (openForButton) {
                        renderError('Could not load notifications.');
                        positionDropdown(openForButton);
                    }
                });
        }

        $buttons.on('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            var $button = $(this);

            if ($dropdown.hasClass('is-open') && $dropdown.data('trigger') === this) {
                $dropdown.removeClass('is-open');
                return;
            }

            $dropdown.data('trigger', this);
            fetchNotifications($button);
        });

        $dropdown.on('click', '[data-notification-mark-all]', function (event) {
            event.preventDefault();
            $.post(endpoint(), { action: 'mark_all_read', context: notificationContext() }).done(function () {
                updateBadges(0);
                fetchNotifications($($dropdown.data('trigger')));
            }).fail(function () {
                renderError('Could not load notifications.');
            });
        });

        $dropdown.on('click', '.notification-item', function (event) {
            var href = $(this).attr('href');
            var id = $(this).data('notification-id');
            event.preventDefault();
            $.post(endpoint(), { action: 'mark_read', id: id, context: notificationContext() }).always(function () {
                window.location.href = href;
            });
        });

        $(document).on('click keydown', function (event) {
            if (event.type === 'keydown' && event.key !== 'Escape') {
                return;
            }

            if (event.type === 'click' && ($dropdown[0].contains(event.target) || $(event.target).closest('[data-notification-toggle]').length)) {
                return;
            }

            $dropdown.removeClass('is-open');
        });

        $(window).on('resize scroll', function () {
            if ($dropdown.hasClass('is-open') && $dropdown.data('trigger')) {
                positionDropdown($($dropdown.data('trigger')));
            }
        });

        fetchNotifications(null);
    })();
});

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form[data-prevent-double-submit]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.submitting = 'true';
            var button = form.querySelector('button[type="submit"]');

            if (!button) {
                return;
            }

            button.disabled = true;
            button.dataset.originalText = button.textContent;
            button.textContent = 'Saving...';
        });
    });
});

<?php $singleBuyerLayout = $single_buyer_layout ?? 'app'; ?>
<?php if ($singleBuyerLayout === 'app'): ?>
            </div>
        </main>
    </div>
    <div class="single-logout-modal" data-single-logout-modal hidden>
        <div class="single-logout-dialog" role="dialog" aria-modal="true" aria-labelledby="singleLogoutTitle">
            <div class="single-logout-icon"><i class="bi bi-box-arrow-right"></i></div>
            <h2 id="singleLogoutTitle">Are you sure you want to log out?</h2>
            <div class="single-logout-actions">
                <button class="btn btn-outline-secondary" type="button" data-single-logout-cancel>Cancel</button>
                <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/logout.php')); ?>" data-single-logout-confirm>Yes, Log Out</a>
            </div>
        </div>
    </div>
<?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const sidebar = document.querySelector('.single-sidebar');
            const overlay = document.querySelector('.single-sidebar-overlay');
            const mobileQuery = window.matchMedia('(max-width: 1100px)');
            const isMobileViewport = function () {
                return mobileQuery.matches;
            };
            const openSidebar = function () {
                if (sidebar) sidebar.classList.add('open');
                if (overlay) overlay.classList.add('show');
                document.body.classList.add('single-sidebar-open', 'sidebar-open');
            };
            const closeSidebar = function () {
                if (sidebar) sidebar.classList.remove('open');
                if (overlay) overlay.classList.remove('show');
                document.body.classList.remove('single-sidebar-open', 'sidebar-open');
            };

            document.querySelectorAll('[data-single-sidebar-toggle]').forEach(function (button) {
                button.addEventListener('click', function () {
                    if (isMobileViewport()) {
                        document.body.classList.remove('single-sidebar-collapsed');
                        if (document.body.classList.contains('single-sidebar-open')) {
                            closeSidebar();
                        } else {
                            openSidebar();
                        }
                        return;
                    }

                    closeSidebar();
                    document.body.classList.toggle('single-sidebar-collapsed');
                });
            });

            document.querySelectorAll('[data-single-sidebar-close]').forEach(function (element) {
                element.addEventListener('click', closeSidebar);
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
                    document.body.classList.add('single-logout-open');
                    if (logoutCancel) logoutCancel.focus();
                    return;
                }
                if (window.confirm('Are you sure you want to log out?')) {
                    window.location.href = pendingLogoutUrl;
                }
            }

            function closeLogoutModal() {
                if (logoutModal) {
                    logoutModal.hidden = true;
                    document.body.classList.remove('single-logout-open');
                }
            }

            document.querySelectorAll('[data-confirm-logout]').forEach(function (link) {
                link.addEventListener('click', function (event) {
                    event.preventDefault();
                    closeSidebar();
                    openLogoutModal(link.getAttribute('href'));
                });
            });

            if (logoutCancel) {
                logoutCancel.addEventListener('click', closeLogoutModal);
            }

            if (logoutModal) {
                logoutModal.addEventListener('click', function (event) {
                    if (event.target === logoutModal) {
                        closeLogoutModal();
                    }
                });
            }

            document.querySelectorAll('.single-sidebar a').forEach(function (link) {
                link.addEventListener('click', closeSidebar);
            });

            window.addEventListener('resize', function () {
                if (isMobileViewport()) {
                    document.body.classList.remove('single-sidebar-collapsed');
                } else {
                    closeSidebar();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeSidebar();
                    closeLogoutModal();
                }
            });
        });
    </script>
</body>
</html>

<?php
$groupLayout = $group_layout ?? 'app';
?>
<?php if ($groupLayout === 'app'): ?>
            </div>
        </main>
    </div>
<?php endif; ?>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <div class="modal fade" id="logoutConfirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content logout-confirm-modal">
                <div class="modal-body">
                    <div class="logout-confirm-icon"><i class="bi bi-box-arrow-right"></i></div>
                    <h2>Are you sure you want to logout?</h2>
                    <p>Your current session will be closed.</p>
                    <div class="logout-confirm-actions">
                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                        <a class="btn btn-primary" href="#" data-confirm-logout-proceed>Yes, Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="<?php echo e(asset_url('js/app.js') . '?v=' . filemtime(APP_ROOT . '/assets/js/app.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/group.js')); ?>"></script>
</body>
</html>

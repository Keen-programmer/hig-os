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
    <script src="<?php echo e(app_url('single_buyer/assets/single-buyer.js')); ?>"></script>
</body>
</html>

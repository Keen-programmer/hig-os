<?php
$page_title = 'HIG Group Purchase';
$group_layout = 'public';

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/settings_helpers.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

$companyName = get_company_name($pdo ?? null);
$companyShortName = get_company_short_name($pdo ?? null);
$companyLogo = get_company_logo($pdo ?? null);
$featuredProperties = [];

if ($pdo instanceof PDO) {
    try {
        ensure_group_purchase_schema($pdo);
        sync_all_group_purchase_property_statuses($pdo);
        $propertyStatement = $pdo->query(
            "SELECT id, title, location, price, property_type, estate_name, size, bedrooms, bathrooms, featured_image, status
             FROM properties
             ORDER BY featured_image IS NULL ASC, created_at DESC
             LIMIT 3"
        );
        $featuredProperties = $propertyStatement->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $exception) {
        $featuredProperties = [];
    }
}

$placeholderProperties = [
    [
        'title' => 'Prime Abuja Residential Plot',
        'location' => 'Guzape, Abuja',
        'price' => '85000000',
        'property_type' => 'Land',
        'estate_name' => 'Verified Estate',
        'size' => '600sqm',
        'featured_image' => null,
        'status' => 'Available',
    ],
    [
        'title' => 'Contemporary Family Apartment',
        'location' => 'Katampe Extension, Abuja',
        'price' => '125000000',
        'property_type' => 'Apartment',
        'estate_name' => 'Urban Residence',
        'size' => '3 Bedrooms',
        'featured_image' => null,
        'status' => 'Available',
    ],
    [
        'title' => 'Commercial Investment Space',
        'location' => 'Jahi, Abuja',
        'price' => '180000000',
        'property_type' => 'Commercial Property',
        'estate_name' => 'Business District',
        'size' => 'Open Plan',
        'featured_image' => null,
        'status' => 'Available',
    ],
];

$propertyCards = $featuredProperties !== [] ? $featuredProperties : $placeholderProperties;

$trustItems = [
    ['Admin-reviewed applications', 'Every application is checked before the group moves forward.', 'bi-shield-check'],
    ['Transparent ownership split', 'Define each contributor share with visible percentages.', 'bi-pie-chart'],
    ['Contribution tracking', 'Monitor expected amounts, recorded payments, and balances.', 'bi-graph-up-arrow'],
    ['Documentation support', 'Keep supporting documents organized through the journey.', 'bi-file-earmark-check'],
];

$audiences = [
    ['Families buying land together', 'bi-house-heart'],
    ['Couples purchasing a home', 'bi-heart'],
    ['Friends pooling resources', 'bi-people'],
    ['Co-investors acquiring property', 'bi-bar-chart'],
    ['Parents buying for children', 'bi-stars'],
    ['Cooperatives and associations', 'bi-patch-check'],
    ['Business partners buying commercial property', 'bi-briefcase'],
];

$steps = [
    ['Browse verified properties', 'Review available land, homes, and commercial assets suitable for joint acquisition.'],
    ['Start a group purchase application', 'Choose the property and create one structured application for the group.'],
    ['Add leader and contributor details', 'Capture the purchase leader, group members, contact details, and expected roles.'],
    ['Submit KYC and ownership percentages', 'Upload required documents and define how ownership should be shared.'],
    ['Admin reviews and approves', 'HIG reviews the application before funding activity moves ahead.'],
    ['Track payments and funding progress', 'Follow recorded contributions, balances, and funding percentage from the dashboard.'],
    ['Complete documentation and allocation', 'Proceed into final documentation and allocation once funding requirements are met.'],
];

$features = [
    'Group dashboard',
    'Ownership percentage tracking',
    'Leader KYC',
    'Contributor records',
    'Admin approval',
    'Funding progress',
    'Payment history',
    'Document upload/download',
];

$faqs = [
    ['What is HIG Group Purchase?', 'It is a structured way for two or more people to jointly acquire one verified property with clear contributor records, ownership percentages, KYC review, payment tracking, and documentation support.'],
    ['Can family members buy one property together?', 'Yes. Families can apply together, define each person involved, agree ownership percentages, and track contribution progress in one place.'],
    ['How are ownership percentages handled?', 'The group submits proposed ownership percentages for contributors. These percentages are reviewed so the final structure is clear before the purchase proceeds.'],
    ['Can contributors track payments?', 'Yes. Contributors can see contribution records, expected amounts, paid amounts, and overall funding progress from the group purchase dashboard.'],
    ['What happens after funding is complete?', 'The purchase moves into completion activities such as documentation, allocation support, and final records based on the approved group structure.'],
    ['Does admin review applications before payment?', 'Yes. Applications go through admin review so KYC, contributor details, property selection, and ownership percentages can be checked before funding progresses.'],
];

require_once __DIR__ . '/../includes/group_header.php';
?>

<main class="group-purchase-landing-v2">
    <header class="gp-site-header" data-gp-header>
        <div class="gp-nav-shell">
            <a class="gp-brand" href="<?php echo e(app_url('pages/group_purchase_landing.php')); ?>" aria-label="<?php echo e($companyName); ?> Group Purchase home">
                <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-landing gp-brand-logo'); ?>
                <?php if ($companyLogo === null): ?>
                    <span class="gp-brand-fallback">
                        <strong><?php echo e($companyShortName); ?></strong>
                        <small>Group Purchase</small>
                    </span>
                <?php endif; ?>
            </a>

            <nav class="gp-desktop-nav" aria-label="Group Purchase navigation">
                <a href="#how-it-works">How It Works</a>
                <a href="#properties">Properties</a>
                <a href="#benefits">Benefits</a>
                <a href="#faq">FAQ</a>
            </nav>

            <div class="gp-header-actions">
                <a class="gp-btn gp-btn-ghost" href="<?php echo e(app_url('pages/group_login.php')); ?>">Login</a>
                <a class="gp-btn gp-btn-primary" href="<?php echo e(app_url('pages/group_register.php')); ?>">Start Group Purchase</a>
            </div>

            <button class="gp-menu-toggle" type="button" data-gp-menu-toggle aria-controls="gpMobileMenu" aria-expanded="false">
                <i class="bi bi-list"></i>
                <span class="visually-hidden">Open menu</span>
            </button>
        </div>

        <div class="gp-mobile-menu" id="gpMobileMenu" data-gp-mobile-menu>
            <a href="#how-it-works">How It Works</a>
            <a href="#properties">Properties</a>
            <a href="#benefits">Benefits</a>
            <a href="#faq">FAQ</a>
            <div>
                <a class="gp-btn gp-btn-ghost" href="<?php echo e(app_url('pages/group_login.php')); ?>">Login</a>
                <a class="gp-btn gp-btn-primary" href="<?php echo e(app_url('pages/group_register.php')); ?>">Start Group Purchase</a>
            </div>
        </div>
    </header>

    <section class="gp-hero">
        <div class="gp-hero-inner">
            <div class="gp-hero-copy">
                <span class="gp-eyebrow">Group Property Purchase / Joint Ownership</span>
                <h1>Own Property Together, Without Carrying the Cost Alone.</h1>
                <p>HIG Group Purchase helps families, couples, friends, cooperatives, and co-investors jointly acquire verified real estate with clear ownership percentages, admin review, contribution tracking, and documentation support.</p>
                <div class="gp-hero-actions">
                    <a class="gp-btn gp-btn-primary gp-btn-large" href="<?php echo e(app_url('pages/group_register.php')); ?>">Start Group Purchase</a>
                    <a class="gp-btn gp-btn-ghost gp-btn-large" href="#properties">Browse Properties</a>
                </div>
            </div>

            <div class="gp-hero-panel gp-phone-stage" aria-label="HIG Group Purchase dashboard phone preview">
                <div class="gp-floating-card gp-floating-card-top">
                    <i class="bi bi-shield-check"></i>
                    <span>Admin reviewed</span>
                </div>
                <div class="gp-phone-mockup">
                    <div class="gp-phone-speaker"></div>
                    <div class="gp-phone-screen">
                        <div class="gp-phone-status">
                            <span>9:41</span>
                            <i class="bi bi-reception-4"></i>
                        </div>
                        <div class="gp-phone-appbar">
                            <div>
                                <span>Group Purchase</span>
                                <strong>Johnson Family Project</strong>
                            </div>
                            <i class="bi bi-bell"></i>
                        </div>
                        <div class="gp-phone-property">
                            <span>Selected property</span>
                            <h2><?php echo e((string) ($propertyCards[0]['title'] ?? 'Plot 45')); ?></h2>
                            <p><i class="bi bi-geo-alt"></i><?php echo e((string) ($propertyCards[0]['location'] ?? 'Guzape, Abuja')); ?></p>
                        </div>
                        <div class="gp-phone-funding">
                            <div>
                                <span>Raised</span>
                                <strong>NGN 4.5M</strong>
                            </div>
                            <div>
                                <span>Target</span>
                                <strong>NGN 10M</strong>
                            </div>
                            <div class="gp-phone-progress">
                                <div><span style="width: 45%;"></span></div>
                                <strong>45% funded</strong>
                            </div>
                        </div>
                        <div class="gp-phone-contributors">
                            <div class="gp-phone-section-title">
                                <span>Contributors</span>
                                <strong>3 members</strong>
                            </div>
                            <article>
                                <div><span>Daniel</span><small>40% ownership</small></div>
                                <strong>52%</strong>
                                <em style="--member-progress: 52%;"></em>
                            </article>
                            <article>
                                <div><span>Samuel</span><small>30% ownership</small></div>
                                <strong>44%</strong>
                                <em style="--member-progress: 44%;"></em>
                            </article>
                            <article>
                                <div><span>Mary</span><small>30% ownership</small></div>
                                <strong>39%</strong>
                                <em style="--member-progress: 39%;"></em>
                            </article>
                        </div>
                    </div>
                </div>
                <div class="gp-floating-card gp-floating-card-bottom">
                    <i class="bi bi-file-earmark-check"></i>
                    <span>Documents ready</span>
                </div>
            </div>
        </div>
    </section>

    <section class="gp-trust-strip" aria-label="Group purchase trust features">
        <?php foreach ($trustItems as $item): ?>
            <article>
                <i class="bi <?php echo e($item[2]); ?>"></i>
                <h2><?php echo e($item[0]); ?></h2>
                <p><?php echo e($item[1]); ?></p>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="gp-section gp-explainer">
        <div class="gp-section-copy">
            <span class="gp-eyebrow">A Better Structure</span>
            <h2>A smarter way to buy property as a group.</h2>
            <p>Property ownership in Abuja and other fast-growing cities can be expensive when one person bears the full cost. HIG Group Purchase allows people with shared goals to pool funds, define ownership percentages, submit KYC, and track contribution progress from one dashboard.</p>
        </div>
        <div class="gp-explainer-panel">
            <div class="gp-mini-metric"><span>Property</span><strong>Land, apartments, homes, commercial</strong></div>
            <div class="gp-mini-metric"><span>Structure</span><strong>Leader, contributors, KYC, shares</strong></div>
            <div class="gp-mini-metric"><span>Visibility</span><strong>Payments, documents, approval trail</strong></div>
        </div>
    </section>

    <section class="gp-section" id="benefits">
        <div class="gp-section-head landing-section-header">
            <span class="gp-eyebrow">Who It Is For</span>
            <h2>Built for people who want to buy together with clarity.</h2>
        </div>
        <div class="gp-audience-grid">
            <?php foreach ($audiences as $audience): ?>
                <article>
                    <i class="bi <?php echo e($audience[1]); ?>"></i>
                    <h3><?php echo e($audience[0]); ?></h3>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="gp-section gp-steps-section" id="how-it-works">
        <div class="gp-section-head landing-section-header">
            <span class="gp-eyebrow">How It Works</span>
            <h2>From property selection to documented ownership.</h2>
        </div>
        <div class="gp-steps">
            <?php foreach ($steps as $index => $step): ?>
                <article>
                    <span><?php echo str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT); ?></span>
                    <div>
                        <h3><?php echo e($step[0]); ?></h3>
                        <p><?php echo e($step[1]); ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="gp-section gp-feature-band">
        <div class="gp-section-copy">
            <span class="gp-eyebrow">Dashboard Features</span>
            <h2>Everything your group needs to stay aligned.</h2>
            <p>HIG Group Purchase is designed around accountability: the group can see member records, ownership structure, KYC status, payment history, funding progress, and documents connected to the application.</p>
        </div>
        <div class="gp-feature-grid">
            <?php foreach ($features as $feature): ?>
                <div><i class="bi bi-check2-circle"></i><?php echo e($feature); ?></div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="gp-section" id="properties">
        <div class="gp-section-head gp-properties-head">
            <div>
                <span class="gp-eyebrow">Property Preview</span>
                <h2>Featured opportunities for joint purchase.</h2>
            </div>
            <a class="gp-btn gp-btn-ghost" href="<?php echo e(app_url('pages/group_register.php')); ?>">Create Buyer Account</a>
        </div>
        <div class="gp-property-grid">
            <?php foreach ($propertyCards as $property): ?>
                <?php
                $hasRealProperty = !empty($property['id']);
                $propertyStatus = (string) ($property['status'] ?? 'Available');
                ?>
                <article class="gp-property-card">
                    <div class="gp-card-image">
                        <?php if (!empty($property['featured_image'])): ?>
                            <img src="<?php echo e(app_url((string) $property['featured_image'])); ?>" alt="<?php echo e((string) $property['title']); ?>">
                        <?php else: ?>
                            <div>
                                <i class="bi bi-building"></i>
                                <span><?php echo e((string) ($property['estate_name'] ?? 'HIG Verified Property')); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="gp-property-body">
                        <div class="property-card-topline">
                            <span><?php echo e((string) ($property['property_type'] ?? 'Property')); ?></span>
                            <span class="badge <?php echo e(property_status_badge_class($propertyStatus)); ?>"><?php echo e($propertyStatus); ?></span>
                        </div>
                        <h3><?php echo e((string) $property['title']); ?></h3>
                        <p><i class="bi bi-geo-alt"></i><?php echo e((string) $property['location']); ?></p>
                        <div class="gp-property-meta">
                            <strong><?php echo e(format_group_money($property['price'] ?? 0)); ?></strong>
                            <small><?php echo e((string) ($property['size'] ?? 'Joint purchase ready')); ?></small>
                        </div>
                        <?php if ($propertyStatus === 'Available'): ?>
                            <a class="gp-btn gp-btn-primary" href="<?php echo e($hasRealProperty ? app_url('pages/group_application_create.php?property_id=' . (int) $property['id']) : app_url('pages/group_register.php')); ?>">Start Group Purchase</a>
                        <?php else: ?>
                            <span class="badge <?php echo e(property_status_badge_class($propertyStatus)); ?>"><?php echo e($propertyStatus); ?></span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="gp-section gp-security">
        <div class="gp-section-copy">
            <span class="gp-eyebrow">Security & Trust</span>
            <h2>Built for transparency and accountability.</h2>
            <p>Before a group purchase moves into funding, HIG can review the application, verify KYC details, validate ownership percentages, and keep payment records, activity history, and documents organized for the group.</p>
        </div>
        <div class="gp-security-list">
            <span>Admin approval before funding</span>
            <span>KYC review</span>
            <span>Payment records</span>
            <span>Audit trail</span>
            <span>Ownership percentage validation</span>
            <span>Document management</span>
        </div>
    </section>

    <section class="gp-section" id="faq">
        <div class="gp-section-head landing-section-header">
            <span class="gp-eyebrow">FAQ</span>
            <h2>Common questions about HIG Group Purchase.</h2>
        </div>
        <div class="gp-faq-list">
            <?php foreach ($faqs as $index => $faq): ?>
                <details <?php echo $index === 0 ? 'open' : ''; ?>>
                    <summary><?php echo e($faq[0]); ?><i class="bi bi-chevron-down"></i></summary>
                    <p><?php echo e($faq[1]); ?></p>
                </details>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="gp-final-cta">
        <span class="gp-eyebrow">Start With Structure</span>
        <h2>Ready to start your group property journey?</h2>
        <p>Create a buyer account, choose a property, invite your contributors, and move forward with clear records from day one.</p>
        <div class="gp-hero-actions">
            <a class="gp-btn gp-btn-primary gp-btn-large" href="<?php echo e(app_url('pages/group_register.php')); ?>">Start Group Purchase</a>
            <a class="gp-btn gp-btn-ghost gp-btn-large" href="<?php echo e(app_url('pages/group_login.php')); ?>">Login to Dashboard</a>
        </div>
    </section>

    <footer class="gp-footer">
        <div class="gp-footer-brand">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-landing gp-brand-logo'); ?>
            <p>HIG Group Purchase gives families, couples, cooperatives, friends, and co-investors a structured way to acquire one property together with transparency.</p>
        </div>
        <div>
            <h2>Quick Links</h2>
            <a href="#how-it-works">How It Works</a>
            <a href="#properties">Properties</a>
            <a href="#benefits">Benefits</a>
            <a href="#faq">FAQ</a>
        </div>
        <div>
            <h2>Contact</h2>
            <p><?php echo e(get_setting($pdo ?? null, 'company_phone', '') ?: 'Phone number coming soon'); ?></p>
            <p><?php echo e(get_setting($pdo ?? null, 'company_email', '') ?: 'Email address coming soon'); ?></p>
            <p><?php echo e(get_setting($pdo ?? null, 'company_address', '') ?: 'Abuja, Nigeria'); ?></p>
        </div>
        <div class="gp-footer-bottom">
            <span>&copy; <?php echo date('Y'); ?> <?php echo e($companyName); ?>. All rights reserved.</span>
        </div>
    </footer>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.querySelector('[data-gp-menu-toggle]');
    var menu = document.querySelector('[data-gp-mobile-menu]');

    if (!toggle || !menu) {
        return;
    }

    toggle.addEventListener('click', function () {
        var isOpen = menu.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        toggle.querySelector('i').className = isOpen ? 'bi bi-x-lg' : 'bi bi-list';
    });

    menu.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
            menu.classList.remove('is-open');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.querySelector('i').className = 'bi bi-list';
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>

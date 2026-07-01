CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    username VARCHAR(60) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password VARCHAR(255) NOT NULL,
    reset_token VARCHAR(120) NULL,
    reset_token_expires_at DATETIME NULL,
    role ENUM('admin', 'manager', 'agent') NOT NULL DEFAULT 'agent',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY users_username_unique (username),
    UNIQUE KEY users_email_unique (email),
    KEY users_reset_token_index (reset_token),
    KEY users_role_index (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (name, username, email, password, role)
VALUES (
    'HIG Admin',
    'admin',
    'admin@hig.com',
    '$2y$10$8cDohoGDkw4yvuBT5VxmqeAgMiMOq16cLp4ccB5kXPjO2BdhTt9xi',
    'admin'
)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    username = VALUES(username),
    password = VALUES(password),
    role = VALUES(role);

CREATE TABLE IF NOT EXISTS leads (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(160) NOT NULL,
    phone VARCHAR(40) NOT NULL,
    email VARCHAR(190) NULL,
    source ENUM('Facebook Ads', 'Instagram Ads', 'Website', 'WhatsApp', 'Referral', 'Manual Entry') NOT NULL DEFAULT 'Manual Entry',
    budget DECIMAL(15,2) NULL,
    preferred_location VARCHAR(160) NULL,
    property_type VARCHAR(120) NULL,
    status ENUM('New', 'Contacted', 'Qualified', 'Inspection Scheduled', 'Negotiation', 'Payment Pending', 'Closed Won', 'Closed Lost') NOT NULL DEFAULT 'New',
    pipeline_stage_id INT UNSIGNED NULL,
    assigned_to INT UNSIGNED NULL,
    lead_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY leads_status_index (status),
    KEY leads_pipeline_stage_id_index (pipeline_stage_id),
    KEY leads_source_index (source),
    KEY leads_assigned_to_index (assigned_to),
    KEY leads_created_by_index (created_by),
    KEY leads_created_at_index (created_at),
    CONSTRAINT leads_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT leads_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pipeline_stages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(80) NOT NULL,
    status_value VARCHAR(80) NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pipeline_stages_name_unique (name),
    UNIQUE KEY pipeline_stages_status_unique (status_value),
    KEY pipeline_stages_position_index (position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pipeline_stages (name, status_value, position, is_active)
VALUES
    ('New Lead', 'New', 1, 1),
    ('Contacted', 'Contacted', 2, 1),
    ('Qualified', 'Qualified', 3, 1),
    ('Inspection Scheduled', 'Inspection Scheduled', 4, 1),
    ('Negotiation', 'Negotiation', 5, 1),
    ('Payment Pending', 'Payment Pending', 6, 1),
    ('Closed Won', 'Closed Won', 7, 1),
    ('Closed Lost', 'Closed Lost', 8, 1)
ON DUPLICATE KEY UPDATE
    status_value = VALUES(status_value),
    position = VALUES(position),
    is_active = VALUES(is_active);

CREATE TABLE IF NOT EXISTS pipeline_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    lead_id INT UNSIGNED NOT NULL,
    old_stage VARCHAR(80) NOT NULL,
    new_stage VARCHAR(80) NOT NULL,
    changed_by INT UNSIGNED NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY pipeline_history_lead_id_index (lead_id),
    KEY pipeline_history_changed_by_index (changed_by),
    KEY pipeline_history_changed_at_index (changed_at),
    CONSTRAINT pipeline_history_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    CONSTRAINT pipeline_history_changed_by_foreign FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lead_notes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    lead_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    note TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY lead_notes_lead_id_index (lead_id),
    KEY lead_notes_user_id_index (user_id),
    CONSTRAINT lead_notes_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    CONSTRAINT lead_notes_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lead_activities (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    lead_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    activity_type VARCHAR(60) NOT NULL,
    description VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY lead_activities_lead_id_index (lead_id),
    KEY lead_activities_user_id_index (user_id),
    KEY lead_activities_created_at_index (created_at),
    CONSTRAINT lead_activities_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    CONSTRAINT lead_activities_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS properties (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_code VARCHAR(40) NOT NULL,
    title VARCHAR(190) NOT NULL,
    property_type ENUM('Land', 'Plot', 'Apartment', 'Duplex', 'Detached House', 'Commercial Property', 'Office Space') NOT NULL,
    estate_name VARCHAR(190) NULL,
    location VARCHAR(190) NOT NULL,
    address VARCHAR(255) NULL,
    description TEXT NULL,
    price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    installment_available TINYINT(1) NOT NULL DEFAULT 0,
    installment_details TEXT NULL,
    status ENUM('Available', 'Reserved', 'Sold', 'Under Construction') NOT NULL DEFAULT 'Available',
    size VARCHAR(120) NULL,
    bedrooms TINYINT UNSIGNED NULL,
    bathrooms TINYINT UNSIGNED NULL,
    featured_image VARCHAR(255) NULL,
    show_in_portfolio TINYINT(1) NOT NULL DEFAULT 0,
    reservation_enabled TINYINT(1) NOT NULL DEFAULT 1,
    reservation_duration_value INT NOT NULL DEFAULT 48,
    reservation_duration_unit VARCHAR(20) NOT NULL DEFAULT 'hours',
    reservation_expires_at DATETIME NULL,
    reserved_by_buyer_id INT UNSIGNED NULL,
    reserved_request_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY properties_property_code_unique (property_code),
    KEY properties_type_index (property_type),
    KEY properties_status_index (status),
    KEY properties_location_index (location),
    KEY properties_show_in_portfolio_index (show_in_portfolio),
    KEY properties_reserved_by_buyer_id_index (reserved_by_buyer_id),
    KEY properties_reserved_request_id_index (reserved_request_id),
    KEY properties_reservation_expires_at_index (reservation_expires_at),
    KEY properties_created_by_index (created_by),
    CONSTRAINT properties_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS property_images (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(190) NULL,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    uploaded_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY property_images_property_id_index (property_id),
    KEY property_images_uploaded_by_index (uploaded_by),
    CONSTRAINT property_images_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT property_images_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS property_leads (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id INT UNSIGNED NOT NULL,
    lead_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY property_leads_unique (property_id, lead_id),
    KEY property_leads_property_id_index (property_id),
    KEY property_leads_lead_id_index (lead_id),
    CONSTRAINT property_leads_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT property_leads_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key VARCHAR(120) NOT NULL,
    setting_value TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY system_settings_key_unique (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO system_settings (setting_key, setting_value)
VALUES
    ('company_name', 'HIG'),
    ('company_short_name', 'HIG'),
    ('company_logo', ''),
    ('company_email', ''),
    ('company_phone', ''),
    ('company_address', ''),
    ('default_currency', 'NGN'),
    ('timezone', 'Africa/Lagos'),
    ('date_format', 'M j, Y'),
    ('records_per_page', '25'),
    ('admin_notification_email', ''),
    ('enable_email_notifications', '0'),
    ('enable_dashboard_notifications', '1'),
    ('smtp_host', ''),
    ('smtp_port', '587'),
    ('smtp_username', ''),
    ('smtp_password', ''),
    ('smtp_encryption', 'tls'),
    ('smtp_from_email', ''),
    ('smtp_from_name', 'HIG OS'),
    ('smtp_debug_enabled', '0'),
    ('email_sending_enabled', '0')
ON DUPLICATE KEY UPDATE setting_key = VALUES(setting_key);

CREATE TABLE IF NOT EXISTS group_users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(160) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(40) NOT NULL,
    password VARCHAR(255) NOT NULL,
    reset_token VARCHAR(120) NULL,
    reset_token_expires_at DATETIME NULL,
    phone_verified TINYINT(1) NOT NULL DEFAULT 0,
    phone_verified_at DATETIME NULL,
    buyer_type VARCHAR(80) NULL,
    onboarding_completed TINYINT(1) NOT NULL DEFAULT 0,
    single_buyer_enabled TINYINT(1) NOT NULL DEFAULT 0,
    account_status ENUM('Active', 'Suspended') NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY group_users_email_unique (email),
    KEY group_users_reset_token_index (reset_token),
    KEY group_users_phone_verified_index (phone_verified),
    KEY group_users_buyer_type_index (buyer_type),
    KEY group_users_onboarding_completed_index (onboarding_completed),
    KEY group_users_single_buyer_enabled_index (single_buyer_enabled),
    KEY group_users_account_status_index (account_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_user_otps (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_user_id INT UNSIGNED NOT NULL,
    phone VARCHAR(40) NOT NULL,
    otp_code VARCHAR(255) NOT NULL,
    purpose VARCHAR(60) NOT NULL DEFAULT 'phone_verification',
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY group_user_otps_group_user_id_index (group_user_id),
    KEY group_user_otps_phone_purpose_index (phone, purpose),
    KEY group_user_otps_expires_at_index (expires_at),
    CONSTRAINT group_user_otps_group_user_id_foreign FOREIGN KEY (group_user_id) REFERENCES group_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_purchases (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_code VARCHAR(40) NOT NULL,
    property_id INT UNSIGNED NOT NULL,
    group_user_id INT UNSIGNED NULL,
    group_name VARCHAR(190) NOT NULL,
    group_category ENUM('Family', 'Friends', 'Co-Investors', 'Couples', 'Children / Dependents', 'Cooperative', 'Business Partners', 'Other') NOT NULL,
    group_purchase_reason TEXT NOT NULL,
    number_of_contributors TINYINT UNSIGNED NOT NULL DEFAULT 1,
    purpose VARCHAR(255) NULL,
    preferred_payment_plan VARCHAR(80) NULL,
    is_registered_cooperative TINYINT(1) NOT NULL DEFAULT 0,
    cooperative_name VARCHAR(190) NULL,
    cooperative_registration_number VARCHAR(120) NULL,
    cooperative_certificate VARCHAR(255) NULL,
    total_property_cost DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_expected_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_paid_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    status ENUM('Draft', 'Submitted', 'Pending Review', 'More Documents Required', 'Approved', 'Rejected', 'Cancelled', 'Funding Started', 'Funding Complete', 'Documentation Stage', 'Completed', 'Suspended') NOT NULL DEFAULT 'Submitted',
    admin_review_note TEXT NULL,
    suspended_reason TEXT NULL,
    suspended_at DATETIME NULL,
    suspended_by INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY group_purchases_code_unique (group_code),
    KEY group_purchases_property_id_index (property_id),
    KEY group_purchases_status_index (status),
    KEY group_purchases_group_name_index (group_name),
    KEY group_purchases_group_user_id_index (group_user_id),
    KEY group_purchases_suspended_by_index (suspended_by),
    KEY group_purchases_created_by_index (created_by),
    KEY group_purchases_approved_by_index (approved_by),
    CONSTRAINT group_purchases_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE RESTRICT,
    CONSTRAINT group_purchases_group_user_id_foreign FOREIGN KEY (group_user_id) REFERENCES group_users(id) ON DELETE SET NULL,
    CONSTRAINT group_purchases_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT group_purchases_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_leaders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_purchase_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(160) NOT NULL,
    phone VARCHAR(40) NOT NULL,
    email VARCHAR(190) NOT NULL,
    nationality VARCHAR(120) NOT NULL,
    nin VARCHAR(80) NOT NULL,
    passport_photo VARCHAR(255) NULL,
    address TEXT NOT NULL,
    signature_upload VARCHAR(255) NULL,
    kyc_status ENUM('Pending Verification', 'Verified', 'Rejected') NOT NULL DEFAULT 'Pending Verification',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY group_leaders_group_purchase_id_index (group_purchase_id),
    CONSTRAINT group_leaders_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_contributors (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_purchase_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(160) NOT NULL,
    phone VARCHAR(40) NOT NULL,
    email VARCHAR(190) NULL,
    nationality VARCHAR(120) NOT NULL,
    relationship_to_leader VARCHAR(120) NULL,
    ownership_percentage DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    expected_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    invite_token VARCHAR(80) NOT NULL,
    invite_status ENUM('Invited', 'Joined', 'KYC Pending', 'Verified', 'Rejected') NOT NULL DEFAULT 'Invited',
    kyc_status ENUM('Pending', 'Submitted', 'Verified', 'Rejected') NOT NULL DEFAULT 'Pending',
    kyc_document VARCHAR(255) NULL,
    is_leader TINYINT(1) NOT NULL DEFAULT 0,
    agreement_accepted TINYINT(1) NOT NULL DEFAULT 0,
    agreement_accepted_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY group_contributors_invite_token_unique (invite_token),
    KEY group_contributors_group_purchase_id_index (group_purchase_id),
    KEY group_contributors_is_leader_index (is_leader),
    CONSTRAINT group_contributors_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_purchase_id INT UNSIGNED NOT NULL,
    contributor_id INT UNSIGNED NOT NULL,
    amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    payment_method ENUM('Bank Transfer', 'Cash', 'POS', 'Manual Confirmation') NOT NULL,
    payment_reference VARCHAR(120) NULL,
    payment_note TEXT NULL,
    recorded_by INT UNSIGNED NULL,
    payment_date DATE NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY group_payments_group_purchase_id_index (group_purchase_id),
    KEY group_payments_contributor_id_index (contributor_id),
    KEY group_payments_recorded_by_index (recorded_by),
    CONSTRAINT group_payments_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE,
    CONSTRAINT group_payments_contributor_id_foreign FOREIGN KEY (contributor_id) REFERENCES group_contributors(id) ON DELETE CASCADE,
    CONSTRAINT group_payments_recorded_by_foreign FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_purchase_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_purchase_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    description TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY group_purchase_logs_group_purchase_id_index (group_purchase_id),
    KEY group_purchase_logs_user_id_index (user_id),
    CONSTRAINT group_purchase_logs_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE,
    CONSTRAINT group_purchase_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_documents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_purchase_id INT UNSIGNED NOT NULL,
    document_type ENUM('Allocation Letter', 'Joint Ownership Certificate', 'Payment Confirmation', 'Agreement Document', 'Other') NOT NULL,
    document_title VARCHAR(190) NOT NULL,
    document_path VARCHAR(255) NOT NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY group_documents_group_purchase_id_index (group_purchase_id),
    KEY group_documents_uploaded_by_index (uploaded_by),
    CONSTRAINT group_documents_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE,
    CONSTRAINT group_documents_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_templates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    template_key VARCHAR(120) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY email_templates_key_unique (template_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient VARCHAR(190) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    status ENUM('sent', 'failed') NOT NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY email_logs_recipient_index (recipient),
    KEY email_logs_status_index (status),
    KEY email_logs_created_at_index (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient_type ENUM('admin', 'buyer') NOT NULL,
    recipient_id INT UNSIGNED NOT NULL DEFAULT 0,
    title VARCHAR(190) NOT NULL,
    message TEXT NOT NULL,
    notification_type VARCHAR(40) NOT NULL DEFAULT 'info',
    related_type VARCHAR(60) NULL,
    related_id INT UNSIGNED NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY notifications_recipient_index (recipient_type, recipient_id, is_read, created_at),
    KEY notifications_related_index (related_type, related_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO email_templates (template_key, subject, body, is_active)
VALUES
    ('buyer_welcome', 'Welcome to {{company_name}} Group Purchase', 'Hello {{recipient_name}},\n\nWelcome to {{company_name}}. Your buyer account is ready.', 1),
    ('password_reset', '{{company_name}} password reset', 'Hello {{recipient_name}},\n\nUse this secure link to reset your password:\n{{reset_link}}', 1),
    ('application_submitted', 'Group application submitted', 'Hello {{recipient_name}},\n\nYour application for {{group_name}} on {{property_title}} has been submitted. Current status: {{status}}.', 1),
    ('application_approved', 'Group application approved', 'Hello {{recipient_name}},\n\nYour group purchase application for {{property_title}} has been approved. {{admin_note}}', 1),
    ('application_rejected', 'Group application update', 'Hello {{recipient_name}},\n\n{{group_name}} was not approved at this time. Note: {{admin_note}}', 1),
    ('more_documents_requested', 'More documents requested', 'Hello {{recipient_name}},\n\nPlease provide more documents for {{group_name}}. Note: {{admin_note}}', 1),
    ('leader_kyc_verified', 'Leader KYC verified', 'Hello {{recipient_name}},\n\nYour KYC for {{group_name}} has been verified.', 1),
    ('leader_kyc_rejected', 'Leader KYC needs attention', 'Hello {{recipient_name}},\n\nYour KYC for {{group_name}} was rejected. Note: {{admin_note}}', 1),
    ('leader_kyc_pending', 'Leader KYC update', 'Hello {{recipient_name}},\n\nYour KYC for {{group_name}} is pending verification. {{admin_note}}', 1),
    ('application_suspended', 'Group application suspended', 'Hello {{recipient_name}},\n\nFunding for {{group_name}} has been suspended. Note: {{admin_note}}', 1),
    ('application_resumed', 'Group application resumed', 'Hello {{recipient_name}},\n\nFunding for {{group_name}} has resumed. Current status: {{status}}.', 1),
    ('funding_complete', 'Funding complete for {{group_name}}', 'Congratulations {{recipient_name}},\n\nFunding for {{group_name}} has reached 100%. HIG admin will review payment completion and begin documentation processing.', 1),
    ('documentation_started', 'Documentation started for {{group_name}}', 'Hello {{recipient_name}},\n\nDocumentation processing has started for {{group_name}} on {{property_title}}.', 1)
ON DUPLICATE KEY UPDATE template_key = VALUES(template_key);

-- Single Buyer Dashboard / Turnkey Services Phase 1
CREATE TABLE IF NOT EXISTS single_buyer_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    buyer_id INT UNSIGNED NOT NULL,
    request_type VARCHAR(80) NOT NULL,
    title VARCHAR(190) NOT NULL,
    preferred_location VARCHAR(190) NULL,
    budget DECIMAL(15,2) NULL,
    land_size VARCHAR(120) NULL,
    property_type VARCHAR(80) NULL,
    selected_property_id INT UNSIGNED NULL,
    selected_design_id INT UNSIGNED NULL,
    description TEXT NULL,
    consultation_fee_amount DECIMAL(15,2) NULL,
    consultation_fee_note TEXT NULL,
    consultation_fee_status VARCHAR(40) NOT NULL DEFAULT 'pending',
    status VARCHAR(60) NOT NULL DEFAULT 'submitted',
    payment_status VARCHAR(40) NOT NULL DEFAULT 'pending',
    payment_plan ENUM('full','staged') NOT NULL DEFAULT 'staged',
    full_payment_status VARCHAR(40) NOT NULL DEFAULT 'pending',
    full_payment_amount DECIMAL(15,2) NULL,
    full_payment_note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY single_buyer_requests_buyer_id_index (buyer_id),
    KEY single_buyer_requests_request_type_index (request_type),
    KEY single_buyer_requests_status_index (status),
    KEY single_buyer_requests_selected_property_id_index (selected_property_id),
    KEY single_buyer_requests_selected_design_id_index (selected_design_id),
    CONSTRAINT single_buyer_requests_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bank_name VARCHAR(190) NOT NULL,
    account_name VARCHAR(190) NOT NULL,
    account_number VARCHAR(80) NOT NULL,
    payment_instruction TEXT NULL,
    payment_type VARCHAR(80) NOT NULL DEFAULT 'Bank Transfer',
    currency VARCHAR(10) NOT NULL DEFAULT 'NGN',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY payment_settings_status_index (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS turnkey_agreements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NULL,
    agreement_title VARCHAR(190) NOT NULL,
    agreement_note TEXT NULL,
    scope_summary TEXT NULL,
    project_duration VARCHAR(100) NULL,
    admin_file_path VARCHAR(255) NOT NULL,
    signed_file_path VARCHAR(255) NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'pending_admin_upload',
    rejection_reason TEXT NULL,
    uploaded_at DATETIME NULL,
    signed_uploaded_at DATETIME NULL,
    confirmed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY turnkey_agreements_request_id_unique (request_id),
    KEY turnkey_agreements_buyer_id_index (buyer_id),
    KEY turnkey_agreements_admin_id_index (admin_id),
    KEY turnkey_agreements_status_index (status),
    CONSTRAINT turnkey_agreements_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
    CONSTRAINT turnkey_agreements_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE,
    CONSTRAINT turnkey_agreements_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS turnkey_project_stages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    stage_name VARCHAR(160) NOT NULL,
    stage_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(40) NOT NULL DEFAULT 'pending',
    progress_percentage TINYINT UNSIGNED NOT NULL DEFAULT 0,
    stage_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    stage_payment_description TEXT NULL,
    payment_required TINYINT(1) NOT NULL DEFAULT 1,
    stage_payment_status ENUM('pending','payment_submitted','payment_confirmed','not_required') NOT NULL DEFAULT 'not_required',
    buyer_review_status ENUM('waiting','approved','clarification_requested') NOT NULL DEFAULT 'waiting',
    buyer_review_note TEXT NULL,
    buyer_reviewed_at DATETIME NULL,
    admin_sent_for_review_at DATETIME NULL,
    admin_note TEXT NULL,
    started_at DATETIME NULL,
    completed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY turnkey_project_stages_request_id_index (request_id),
    KEY turnkey_project_stages_status_index (status),
    CONSTRAINT turnkey_project_stages_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_approval_gates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    stage_id INT UNSIGNED NULL,
    gate_type VARCHAR(80) NOT NULL DEFAULT 'government_approval',
    title VARCHAR(150) NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'pending',
    approval_reference VARCHAR(150) NULL,
    approval_note TEXT NULL,
    approval_file_path VARCHAR(255) NULL,
    approved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY project_approval_gates_request_type_unique (request_id, gate_type),
    KEY project_approval_gates_request_id_index (request_id),
    KEY project_approval_gates_stage_id_index (stage_id),
    KEY project_approval_gates_status_index (status),
    CONSTRAINT project_approval_gates_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
    CONSTRAINT project_approval_gates_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES turnkey_project_stages(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS buyer_project_documents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    document_type VARCHAR(120) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    uploaded_by VARCHAR(40) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY buyer_project_documents_request_id_index (request_id),
    KEY buyer_project_documents_buyer_id_index (buyer_id),
    CONSTRAINT buyer_project_documents_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
    CONSTRAINT buyer_project_documents_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS turnkey_designs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(190) NOT NULL,
    property_type VARCHAR(80) NOT NULL,
    bedrooms TINYINT UNSIGNED NULL,
    description TEXT NULL,
    estimated_build_cost DECIMAL(15,2) NULL,
    image_path VARCHAR(255) NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY turnkey_designs_property_type_index (property_type),
    KEY turnkey_designs_status_index (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS single_buyer_request_notes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NULL,
    note TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY single_buyer_request_notes_request_id_index (request_id),
    KEY single_buyer_request_notes_admin_id_index (admin_id),
    CONSTRAINT single_buyer_request_notes_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
    CONSTRAINT single_buyer_request_notes_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS single_buyer_activities (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    buyer_id INT UNSIGNED NOT NULL,
    request_id INT UNSIGNED NULL,
    activity_type VARCHAR(80) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY single_buyer_activities_buyer_id_index (buyer_id),
    KEY single_buyer_activities_request_id_index (request_id),
    CONSTRAINT single_buyer_activities_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE,
    CONSTRAINT single_buyer_activities_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portfolio_inquiries (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    buyer_id INT UNSIGNED NOT NULL,
    request_id INT UNSIGNED NULL,
    property_id INT UNSIGNED NOT NULL,
    subject VARCHAR(190) NOT NULL,
    message TEXT NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY portfolio_inquiries_buyer_id_index (buyer_id),
    KEY portfolio_inquiries_request_id_index (request_id),
    KEY portfolio_inquiries_property_id_index (property_id),
    CONSTRAINT portfolio_inquiries_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE,
    CONSTRAINT portfolio_inquiries_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE SET NULL,
    CONSTRAINT portfolio_inquiries_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS property_waitlist (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id INT UNSIGNED NOT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    request_id INT UNSIGNED NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY property_waitlist_property_buyer_unique (property_id, buyer_id),
    KEY property_waitlist_property_id_index (property_id),
    KEY property_waitlist_buyer_id_index (buyer_id),
    KEY property_waitlist_request_id_index (request_id),
    KEY property_waitlist_status_index (status),
    CONSTRAINT property_waitlist_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT property_waitlist_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE,
    CONSTRAINT property_waitlist_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_stage_updates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    stage_id INT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NULL,
    update_title VARCHAR(190) NOT NULL,
    update_note TEXT NULL,
    file_path VARCHAR(255) NULL,
    file_type VARCHAR(40) NULL,
    submission_hash VARCHAR(64) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY project_stage_updates_request_id_index (request_id),
    KEY project_stage_updates_stage_id_index (stage_id),
    KEY project_stage_updates_admin_id_index (admin_id),
    KEY project_stage_updates_submission_hash_index (submission_hash),
    CONSTRAINT project_stage_updates_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
    CONSTRAINT project_stage_updates_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES turnkey_project_stages(id) ON DELETE CASCADE,
    CONSTRAINT project_stage_updates_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_stage_update_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    update_id INT UNSIGNED NOT NULL,
    request_id INT UNSIGNED NOT NULL,
    stage_id INT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    file_type VARCHAR(40) NOT NULL,
    original_name VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY project_stage_update_files_update_id_index (update_id),
    KEY project_stage_update_files_request_id_index (request_id),
    KEY project_stage_update_files_stage_id_index (stage_id),
    CONSTRAINT project_stage_update_files_update_id_foreign FOREIGN KEY (update_id) REFERENCES project_stage_updates(id) ON DELETE CASCADE,
    CONSTRAINT project_stage_update_files_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
    CONSTRAINT project_stage_update_files_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES turnkey_project_stages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

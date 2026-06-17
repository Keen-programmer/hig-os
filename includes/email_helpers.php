<?php

require_once __DIR__ . '/settings_helpers.php';
require_once __DIR__ . '/notification_helpers.php';

const EMAIL_TEMPLATE_DEFAULTS = [
    'buyer_welcome' => [
        'subject' => 'Welcome to HIG Crowdfunding',
        'body' => "Hello {{recipient_name}},\n\nWelcome to HIG Crowdfunding. Your buyer account is ready.",
    ],
    'password_reset' => [
        'subject' => '{{company_name}} password reset',
        'body' => "Hello {{recipient_name}},\n\nUse this secure link to reset your password:\n{{reset_link}}\n\nIf you did not request this, please ignore this email.",
    ],
    'application_submitted' => [
        'subject' => 'Group application submitted',
        'body' => "Hello {{recipient_name}},\n\nYour application for {{group_name}} on {{property_title}} has been submitted. Current status: {{status}}.",
    ],
    'application_approved' => [
        'subject' => 'Group application approved',
        'body' => "Hello {{recipient_name}},\n\nYour group purchase application for {{property_title}} has been approved. {{admin_note}}",
    ],
    'application_rejected' => [
        'subject' => 'Group application update',
        'body' => "Hello {{recipient_name}},\n\n{{group_name}} was not approved at this time. Note: {{admin_note}}",
    ],
    'more_documents_requested' => [
        'subject' => 'More documents requested',
        'body' => "Hello {{recipient_name}},\n\nPlease provide more documents for {{group_name}}. Note: {{admin_note}}",
    ],
    'leader_kyc_verified' => [
        'subject' => 'Leader KYC verified',
        'body' => "Hello {{recipient_name}},\n\nYour KYC for {{group_name}} has been verified.",
    ],
    'leader_kyc_rejected' => [
        'subject' => 'Leader KYC needs attention',
        'body' => "Hello {{recipient_name}},\n\nYour KYC for {{group_name}} was rejected. Note: {{admin_note}}",
    ],
    'leader_kyc_pending' => [
        'subject' => 'Leader KYC update',
        'body' => "Hello {{recipient_name}},\n\nYour KYC for {{group_name}} is pending verification. {{admin_note}}",
    ],
    'application_suspended' => [
        'subject' => 'Group application suspended',
        'body' => "Hello {{recipient_name}},\n\nFunding for {{group_name}} has been suspended. Note: {{admin_note}}",
    ],
    'application_resumed' => [
        'subject' => 'Group application resumed',
        'body' => "Hello {{recipient_name}},\n\nFunding for {{group_name}} has resumed. Current status: {{status}}.",
    ],
    'funding_complete' => [
        'subject' => 'Funding complete for {{group_name}}',
        'body' => "Congratulations {{recipient_name}},\n\nFunding for {{group_name}} has reached 100%. HIG admin will review payment completion and begin documentation processing.",
    ],
    'documentation_started' => [
        'subject' => 'Documentation started for {{group_name}}',
        'body' => "Hello {{recipient_name}},\n\nDocumentation processing has started for {{group_name}} on {{property_title}}.",
    ],
];

function ensure_email_schema(PDO $pdo): void
{
    static $schemaEnsured = false;

    if ($schemaEnsured) {
        return;
    }

    ensure_settings_schema($pdo);

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS email_templates (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            template_key VARCHAR(120) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body TEXT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY email_templates_key_unique (template_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS email_logs (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $smtpDefaults = [
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_encryption' => 'tls',
        'smtp_from_email' => '',
        'smtp_from_name' => get_company_name($pdo),
        'smtp_debug_enabled' => '0',
        'email_sending_enabled' => '0',
    ];

    $statement = $pdo->prepare(
        'INSERT INTO system_settings (setting_key, setting_value)
         VALUES (:setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE setting_key = setting_key'
    );

    foreach ($smtpDefaults as $key => $value) {
        $statement->execute([
            'setting_key' => $key,
            'setting_value' => $value,
        ]);
    }

    $statement = $pdo->prepare(
        'INSERT INTO email_templates (template_key, subject, body, is_active)
         VALUES (:template_key, :subject, :body, 1)
         ON DUPLICATE KEY UPDATE template_key = template_key'
    );

    foreach (EMAIL_TEMPLATE_DEFAULTS as $key => $template) {
        $statement->execute([
            'template_key' => $key,
            'subject' => $template['subject'],
            'body' => $template['body'],
        ]);
    }

    $schemaEnsured = true;
}

function log_email_attempt(PDO $pdo, string $recipient, string $subject, string $status, ?string $errorMessage = null): void
{
    ensure_email_schema($pdo);

    $statement = $pdo->prepare(
        'INSERT INTO email_logs (recipient, subject, status, error_message)
         VALUES (:recipient, :subject, :status, :error_message)'
    );
    $statement->execute([
        'recipient' => substr($recipient, 0, 190),
        'subject' => substr($subject, 0, 255),
        'status' => $status === 'sent' ? 'sent' : 'failed',
        'error_message' => $errorMessage,
    ]);

    if ($status !== 'sent') {
        notify_all_admins(
            $pdo,
            'Email sending failed',
            'Email to ' . $recipient . ' failed for "' . $subject . '".',
            'danger',
            'email',
            (int) $pdo->lastInsertId()
        );
    }
}

function render_email_template_text(string $text, array $placeholders): string
{
    if (($placeholders['recipient_name'] ?? '') !== '') {
        $text = preg_replace('/^(Hello|Congratulations)\s+\{\{leader_name\}\}/m', '$1 {{recipient_name}}', $text) ?? $text;
    }

    $replacements = [];

    foreach ($placeholders as $key => $value) {
        $replacements['{{' . $key . '}}'] = (string) $value;
    }

    return strtr($text, $replacements);
}

function email_default_terms_and_conditions(): string
{
    return implode("\n", [
        'Payments are subject to admin confirmation.',
        'Ownership percentage must match the submitted application.',
        'Documents must be verified before allocation.',
        'HIG reserves the right to request additional verification.',
        'Contributors should keep payment references safe.',
        'Final ownership documents are issued only after full payment and documentation review.',
    ]);
}

function email_text_block_to_html(string $text): string
{
    $text = trim($text);

    if ($text === '') {
        return '';
    }

    $paragraphs = preg_split("/\n{2,}/", $text) ?: [];
    $html = '';

    foreach ($paragraphs as $paragraph) {
        $lines = array_filter(array_map('trim', preg_split("/\n/", $paragraph) ?: []), static fn($line) => $line !== '');

        if ($lines === []) {
            continue;
        }

        if (count($lines) > 1 && !preg_match('/^(Hello|Congratulations)\b/i', $lines[0])) {
            $html .= '<ul style="margin:0 0 18px;padding-left:20px;color:#334155;font-size:14px;line-height:1.7;">';
            foreach ($lines as $line) {
                $html .= '<li>' . e($line) . '</li>';
            }
            $html .= '</ul>';
            continue;
        }

        $html .= '<p style="margin:0 0 18px;color:#334155;font-size:15px;line-height:1.75;">' . nl2br(e(implode("\n", $lines)), false) . '</p>';
    }

    return $html;
}

function email_absolute_url(string $path): string
{
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';

    if ($host === '') {
        return app_url($path);
    }

    return $scheme . '://' . $host . app_url($path);
}

function wrap_email_html(PDO $pdo, string $subject, string $message, array $placeholders = []): string
{
    $settings = get_all_settings($pdo);
    $companyName = trim((string) ($placeholders['company_name'] ?? $settings['company_name'] ?? 'HIG')) ?: 'HIG';
    $companyEmail = trim((string) ($settings['company_email'] ?? ''));
    $companyPhone = trim((string) ($settings['company_phone'] ?? ''));
    $logoPath = get_company_logo($pdo);
    $logoHtml = $logoPath !== null
        ? '<img src="' . e(email_absolute_url($logoPath)) . '" alt="' . e($companyName) . '" style="display:block;max-width:150px;max-height:54px;object-fit:contain;">'
        : '<div style="font-size:22px;font-weight:800;color:#0f172a;letter-spacing:0;">' . e($companyName) . '</div>';
    $contact = trim(implode(' | ', array_filter([$companyEmail, $companyPhone], static fn($item) => $item !== '')));
    $nextSteps = trim((string) ($placeholders['next_steps'] ?? ''));
    $terms = trim((string) ($placeholders['terms_and_conditions'] ?? email_default_terms_and_conditions()));

    return '<!doctype html><html><body style="margin:0;padding:0;background:#f4f7fb;font-family:Manrope,Arial,sans-serif;color:#0f172a;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f7fb;padding:28px 14px;"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:680px;">'
        . '<tr><td style="padding:0 0 18px;">' . $logoHtml . '</td></tr>'
        . '<tr><td style="background:#ffffff;border:1px solid #e5eaf2;border-radius:18px;padding:32px;box-shadow:0 18px 48px rgba(15,23,42,0.08);">'
        . '<div style="margin:0 0 20px;color:#64748b;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0;">' . e($subject) . '</div>'
        . email_text_block_to_html($message)
        . ($nextSteps !== '' ? '<div style="margin-top:24px;padding:18px;border-radius:14px;background:#f8fafc;border:1px solid #e5eaf2;"><h2 style="margin:0 0 10px;color:#0f172a;font-size:15px;">Next steps</h2>' . email_text_block_to_html($nextSteps) . '</div>' : '')
        . '<div style="margin-top:24px;padding:18px;border-radius:14px;background:#fffaf0;border:1px solid #f3dfb7;"><h2 style="margin:0 0 10px;color:#7c4a03;font-size:15px;">Terms and conditions</h2>' . email_text_block_to_html($terms) . '</div>'
        . '</td></tr>'
        . '<tr><td style="padding:18px 6px 0;color:#64748b;font-size:12px;line-height:1.7;text-align:center;">'
        . '<strong style="color:#334155;">' . e($companyName) . '</strong>' . ($contact !== '' ? '<br>' . e($contact) : '')
        . '<br><span style="color:#94a3b8;">This message was sent by ' . e($companyName) . '. Please keep all payment references and documentation records safe.</span>'
        . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function load_phpmailer(): bool
{
    return get_phpmailer_load_error() === null;
}

function get_phpmailer_load_error(): ?string
{
    $autoload = APP_ROOT . '/vendor/autoload.php';

    if (!is_file($autoload)) {
        return 'PHPMailer is not installed. Run composer require phpmailer/phpmailer';
    }

    require_once $autoload;

    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        return 'PHPMailer package could not be loaded.';
    }

    return null;
}

function send_system_email(string $to, string $subject, string $message): bool
{
    $result = send_system_email_with_result($to, $subject, $message, false);

    return (bool) $result['sent'];
}

function send_system_email_with_result(string $to, string $subject, string $message, bool $includeDebug = false): array
{
    global $pdo;

    $to = trim($to);
    $result = [
        'sent' => false,
        'message' => 'Email could not be sent. Please check SMTP settings.',
        'debug' => [],
        'smtp_debug_output' => '',
    ];

    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        if ($pdo instanceof PDO) {
            log_email_attempt($pdo, $to, $subject, 'failed', 'Invalid recipient email address.');
        }
        $result['message'] = 'Enter a valid recipient email address.';
        return $result;
    }

    if (!$pdo instanceof PDO) {
        $result['message'] = 'Database connection is not available.';
        return $result;
    }

    ensure_email_schema($pdo);

    $settings = get_all_settings($pdo);

    if ((string) ($settings['email_sending_enabled'] ?? '0') !== '1') {
        log_email_attempt($pdo, $to, $subject, 'failed', 'Email sending is disabled in SMTP settings.');
        $result['message'] = 'Email sending must be enabled before sending email.';
        return $result;
    }

    $host = trim((string) ($settings['smtp_host'] ?? ''));
    $port = (int) ($settings['smtp_port'] ?? '587');
    $username = trim((string) ($settings['smtp_username'] ?? ''));
    $password = (string) ($settings['smtp_password'] ?? '');
    $encryption = strtolower(trim((string) ($settings['smtp_encryption'] ?? 'tls')));
    $fromEmail = trim((string) ($settings['smtp_from_email'] ?? ''));
    $fromName = trim((string) ($settings['smtp_from_name'] ?? ($settings['company_name'] ?? 'HIG'))) ?: 'HIG';
    $smtpDebugEnabled = (string) ($settings['smtp_debug_enabled'] ?? '0') === '1';

    $result['debug'] = [
        'SMTP host' => $host,
        'SMTP port' => (string) $port,
        'SMTP encryption' => $encryption !== '' ? $encryption : 'none',
        'From email' => $fromEmail,
        'Recipient email' => $to,
        'PHPMailer ErrorInfo' => '',
    ];

    if ($host === '' || $port < 1 || $username === '' || $password === '' || $fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'SMTP settings are incomplete. Host, port, username, password, and valid from email are required.';
        log_email_attempt($pdo, $to, $subject, 'failed', $error);
        $result['debug']['PHPMailer ErrorInfo'] = $error;
        return $result;
    }

    $phpmailerError = get_phpmailer_load_error();
    if ($phpmailerError !== null) {
        log_email_attempt($pdo, $to, $subject, 'failed', $phpmailerError);
        $result['message'] = $phpmailerError;
        $result['debug']['PHPMailer ErrorInfo'] = $phpmailerError;
        return $result;
    }

    $smtpDebugOutput = '';
    $mail = null;

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->SMTPDebug = $includeDebug && $smtpDebugEnabled ? 2 : 0;
        $mail->Debugoutput = static function ($debugLine, $level) use (&$smtpDebugOutput): void {
            $smtpDebugOutput .= '[' . $level . '] ' . trim((string) $debugLine) . "\n";
        };
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->Timeout = 10;
        $mail->SMTPKeepAlive = false;

        if (in_array($encryption, ['tls', 'ssl'], true)) {
            $mail->SMTPSecure = $encryption;
        }

        $mail->CharSet = 'UTF-8';
        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $htmlBody = preg_match('/<[^>]+>/', $message) ? $message : nl2br(e($message), false);
        $mail->Body = $htmlBody;
        $mail->AltBody = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody)), ENT_QUOTES, 'UTF-8');
        $mail->send();

        log_email_attempt($pdo, $to, $subject, 'sent');
        $result['sent'] = true;
        $result['message'] = 'Email sent successfully.';
        $result['smtp_debug_output'] = $smtpDebugOutput;
        return $result;
    } catch (Throwable $exception) {
        $errorInfo = $mail instanceof PHPMailer\PHPMailer\PHPMailer && trim((string) $mail->ErrorInfo) !== ''
            ? (string) $mail->ErrorInfo
            : $exception->getMessage();
        log_email_attempt($pdo, $to, $subject, 'failed', $errorInfo);
        $result['debug']['PHPMailer ErrorInfo'] = $errorInfo;
        $result['smtp_debug_output'] = $smtpDebugOutput;
        return $result;
    }
}

function send_template_email(PDO $pdo, string $templateKey, string $to, array $placeholders = []): bool
{
    ensure_email_schema($pdo);

    $statement = $pdo->prepare('SELECT * FROM email_templates WHERE template_key = :template_key AND is_active = 1 LIMIT 1');
    $statement->execute(['template_key' => $templateKey]);
    $template = $statement->fetch();

    if (!$template) {
        return false;
    }

    $placeholders = array_merge([
        'company_name' => get_company_name($pdo),
        'recipient_name' => '',
        'leader_name' => '',
        'group_name' => '',
        'property_title' => '',
        'status' => '',
        'admin_note' => '',
        'next_steps' => '',
        'terms_and_conditions' => email_default_terms_and_conditions(),
        'reset_link' => '',
    ], $placeholders);

    if ($placeholders['recipient_name'] === '' && $placeholders['leader_name'] !== '') {
        $placeholders['recipient_name'] = $placeholders['leader_name'];
    }

    $subject = render_email_template_text((string) $template['subject'], $placeholders);
    $body = render_email_template_text((string) $template['body'], $placeholders);

    return send_system_email(
        $to,
        $subject,
        wrap_email_html($pdo, $subject, $body, $placeholders)
    );
}

<?php
/**
 * Plugin Name: Info13 Contact Form
 * Plugin URI:  https://example.com/info13-contact-form
 * Description: Adds a secure and lightweight contact form via shortcode.
 * Version:     1.0.0
 * Author:      Info13
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: info13-contact-form
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Info13_Contact_Form_Plugin
{
    private const SHORTCODE = 'info13_contact_form';
    private const NONCE_ACTION = 'info13_contact_form_submit';

    public function __construct()
    {
        add_shortcode(self::SHORTCODE, [$this, 'render_form']);
        add_action('init', [$this, 'handle_submission']);
    }

    public function handle_submission(): void
    {
        if (! isset($_POST['info13_contact_form_submitted'])) {
            return;
        }

        if (! isset($_POST['info13_contact_form_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['info13_contact_form_nonce'])), self::NONCE_ACTION)) {
            $this->redirect_with_status('error', 'invalid_nonce');
        }

        $redirect_url = isset($_POST['_wp_http_referer'])
            ? esc_url_raw(wp_unslash($_POST['_wp_http_referer']))
            : home_url('/');

        $name = isset($_POST['info13_name']) ? sanitize_text_field(wp_unslash($_POST['info13_name'])) : '';
        $email = isset($_POST['info13_email']) ? sanitize_email(wp_unslash($_POST['info13_email'])) : '';
        $subject = isset($_POST['info13_subject']) ? sanitize_text_field(wp_unslash($_POST['info13_subject'])) : '';
        $message = isset($_POST['info13_message']) ? sanitize_textarea_field(wp_unslash($_POST['info13_message'])) : '';
        $company = isset($_POST['info13_company']) ? sanitize_text_field(wp_unslash($_POST['info13_company'])) : '';

        if ($company !== '') {
            wp_safe_redirect(add_query_arg('info13_status', 'success', $redirect_url));
            exit;
        }

        if ($name === '' || $email === '' || ! is_email($email) || $message === '') {
            $this->redirect_with_status('error', 'validation', $redirect_url);
        }

        $admin_email = get_option('admin_email');
        $mail_subject = sprintf('[Contact Form] %s', $subject !== '' ? $subject : 'New message');

        $mail_body = "You have received a new message from your website contact form.\n\n";
        $mail_body .= sprintf("Name: %s\n", $name);
        $mail_body .= sprintf("Email: %s\n", $email);
        $mail_body .= sprintf("Subject: %s\n\n", $subject !== '' ? $subject : '(none)');
        $mail_body .= "Message:\n";
        $mail_body .= $message . "\n";

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            sprintf('Reply-To: %s <%s>', $name, $email),
        ];

        $sent = wp_mail($admin_email, $mail_subject, $mail_body, $headers);

        if (! $sent) {
            $this->redirect_with_status('error', 'mail_failed', $redirect_url);
        }

        $this->redirect_with_status('success', '', $redirect_url);
    }

    public function render_form(): string
    {
        $status = isset($_GET['info13_status']) ? sanitize_text_field(wp_unslash($_GET['info13_status'])) : '';
        $error = isset($_GET['info13_error']) ? sanitize_text_field(wp_unslash($_GET['info13_error'])) : '';

        ob_start();
        ?>
        <form method="post" class="info13-contact-form" action="<?php echo esc_url(get_permalink()); ?>">
            <?php wp_nonce_field(self::NONCE_ACTION, 'info13_contact_form_nonce'); ?>
            <input type="hidden" name="info13_contact_form_submitted" value="1" />

            <?php if ($status === 'success') : ?>
                <p class="info13-message info13-success"><?php esc_html_e('Thank you! Your message has been sent.', 'info13-contact-form'); ?></p>
            <?php elseif ($status === 'error') : ?>
                <p class="info13-message info13-error">
                    <?php echo esc_html($this->get_error_message($error)); ?>
                </p>
            <?php endif; ?>

            <p>
                <label for="info13_name"><?php esc_html_e('Name', 'info13-contact-form'); ?> *</label><br />
                <input id="info13_name" name="info13_name" type="text" required />
            </p>

            <p>
                <label for="info13_email"><?php esc_html_e('Email', 'info13-contact-form'); ?> *</label><br />
                <input id="info13_email" name="info13_email" type="email" required />
            </p>

            <p>
                <label for="info13_subject"><?php esc_html_e('Subject', 'info13-contact-form'); ?></label><br />
                <input id="info13_subject" name="info13_subject" type="text" />
            </p>

            <p>
                <label for="info13_message"><?php esc_html_e('Message', 'info13-contact-form'); ?> *</label><br />
                <textarea id="info13_message" name="info13_message" rows="6" required></textarea>
            </p>

            <p class="info13-hidden-field" aria-hidden="true">
                <label for="info13_company">Company</label>
                <input id="info13_company" name="info13_company" type="text" tabindex="-1" autocomplete="off" />
            </p>

            <p>
                <button type="submit"><?php esc_html_e('Send Message', 'info13-contact-form'); ?></button>
            </p>
        </form>
        <style>
            .info13-contact-form .info13-hidden-field { position: absolute; left: -9999px; }
            .info13-contact-form input,
            .info13-contact-form textarea { width: 100%; max-width: 520px; }
            .info13-contact-form .info13-message { padding: 10px; border-radius: 4px; }
            .info13-contact-form .info13-success { background: #e6ffed; color: #0a7a33; }
            .info13-contact-form .info13-error { background: #ffeaea; color: #a12a2a; }
        </style>
        <?php
        return (string) ob_get_clean();
    }

    private function get_error_message(string $error): string
    {
        switch ($error) {
            case 'invalid_nonce':
                return __('Security check failed. Please try again.', 'info13-contact-form');
            case 'validation':
                return __('Please complete all required fields with valid information.', 'info13-contact-form');
            case 'mail_failed':
                return __('We could not send your message right now. Please try again later.', 'info13-contact-form');
            default:
                return __('Something went wrong. Please try again.', 'info13-contact-form');
        }
    }

    private function redirect_with_status(string $status, string $error = '', string $redirect_url = ''): void
    {
        if ($redirect_url === '') {
            $redirect_url = home_url('/');
        }

        $args = ['info13_status' => $status];

        if ($error !== '') {
            $args['info13_error'] = $error;
        }

        wp_safe_redirect(add_query_arg($args, $redirect_url));
        exit;
    }
}

new Info13_Contact_Form_Plugin();

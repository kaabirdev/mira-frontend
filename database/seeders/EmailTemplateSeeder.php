<?php

namespace Database\Seeders;

use App\Models\EmailTemplate;
use Illuminate\Database\Seeder;

class EmailTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->templates() as $template) {
            EmailTemplate::query()->firstOrCreate(
                ['key' => $template['key']],
                [
                    'name' => $template['name'],
                    'category' => $template['category'],
                    'locale' => 'en',
                    'description' => $template['description'],
                    'subject' => $template['subject'],
                    'body' => $this->body(
                        $template['paragraphs'],
                        $template['action_url'] ?? null,
                        $template['action_label'] ?? 'Open dashboard',
                        $template['note'] ?? null
                    ),
                    'variables' => $template['variables'],
                    'is_enabled' => true,
                    'is_system' => true,
                ]
            );
        }
    }

    /**
     * @param  array<int, string>  $paragraphs
     */
    protected function body(array $paragraphs, ?string $actionUrl = null, string $actionLabel = 'Open dashboard', ?string $note = null): string
    {
        $html = '';

        foreach ($paragraphs as $paragraph) {
            $html .= '<p style="margin:0 0 14px;">'.$paragraph.'</p>';
        }

        if ($actionUrl) {
            $html .= '<p style="margin:22px 0 6px;"><a href="'.$actionUrl.'" style="display:inline-block;background:#0f172a;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 18px;border-radius:8px;">'.$actionLabel.'</a></p>';
            $html .= '<p style="margin:0 0 14px;font-size:12px;color:#94a3b8;word-break:break-all;">If the button does not work, copy this link:<br>'.$actionUrl.'</p>';
        }

        if ($note) {
            $html .= '<p style="margin:18px 0 0;padding-top:14px;border-top:1px solid #eef2f7;font-size:12.5px;color:#64748b;">'.$note.'</p>';
        }

        return $html;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function templates(): array
    {
        return [
            [
                'key' => 'welcome',
                'name' => 'Welcome email',
                'category' => 'account',
                'description' => 'Sent when a customer creates an account with email or a social provider.',
                'subject' => 'Welcome to {{ app_name }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Your account is ready. {{ app_name }} gives you one REST API for Web Push, Android and iOS, with quotas, delivery logs and signed webhooks.',
                    'Your workspace starts on the Free plan with {{ limit }} delivery units per day.',
                ],
                'action_url' => '{{ dashboard_url }}',
                'action_label' => 'Open your dashboard',
                'note' => 'Questions? Reply to this email or contact {{ support_email }}.',
                'variables' => ['name', 'email', 'app_name', 'limit', 'dashboard_url', 'support_email'],
            ],
            [
                'key' => 'verify-email',
                'name' => 'Verify email address',
                'category' => 'account',
                'description' => 'Confirmation link for a new email address.',
                'subject' => 'Verify your email address',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Confirm that <strong>{{ email }}</strong> belongs to you. The link expires in {{ expires_in }}.',
                ],
                'action_url' => '{{ verify_url }}',
                'action_label' => 'Verify email',
                'note' => 'If you did not create this account, you can ignore this email.',
                'variables' => ['name', 'email', 'verify_url', 'expires_in'],
            ],
            [
                'key' => 'password-reset',
                'name' => 'Password reset',
                'category' => 'security',
                'description' => 'Wired into the forgot-password flow. Falls back to the Laravel notification when disabled.',
                'subject' => 'Reset your {{ app_name }} password',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'We received a request to reset the password for <strong>{{ email }}</strong>. This link expires in {{ expires_in }}.',
                ],
                'action_url' => '{{ reset_url }}',
                'action_label' => 'Choose a new password',
                'note' => 'Request came from {{ ip_address }}. If this was not you, ignore this email and your password will not change.',
                'variables' => ['name', 'email', 'reset_url', 'expires_in', 'ip_address'],
            ],
            [
                'key' => 'password-changed',
                'name' => 'Password changed',
                'category' => 'security',
                'description' => 'Confirmation after a password reset or change.',
                'subject' => 'Your password was changed',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'The password for <strong>{{ email }}</strong> was changed on {{ date }}.',
                    'If you made this change, no action is needed.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Review account security',
                'note' => 'Not you? Reset your password immediately and contact {{ support_email }}.',
                'variables' => ['name', 'email', 'date', 'action_url', 'support_email'],
            ],
            [
                'key' => 'email-changed',
                'name' => 'Email address updated',
                'category' => 'security',
                'description' => 'Sent after an account email address changes.',
                'subject' => 'Your email address was updated',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'The email on your {{ app_name }} account is now <strong>{{ email }}</strong>. All future receipts and security notices go to this address.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Review account',
                'note' => 'If you did not request this change, contact {{ support_email }} immediately.',
                'variables' => ['name', 'email', 'app_name', 'action_url', 'support_email'],
            ],
            [
                'key' => 'account-locked',
                'name' => 'Account temporarily locked',
                'category' => 'security',
                'description' => 'Sent when repeated failed sign-ins trigger a lock.',
                'subject' => 'Security alert: sign-in temporarily locked',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'We locked sign-in after repeated failed attempts on {{ date }} from {{ ip_address }}.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Secure your account',
                'note' => 'The lock clears automatically in 60 minutes. If this was not you, reset your password.',
                'variables' => ['name', 'date', 'ip_address', 'action_url'],
            ],
            [
                'key' => 'new-device-signin',
                'name' => 'New sign-in',
                'category' => 'security',
                'description' => 'Notification for a sign-in from a new device or location.',
                'subject' => 'New sign-in to your {{ app_name }} account',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'A new sign-in was recorded on {{ date }} from {{ browser }} ({{ ip_address }}).',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Review sessions',
                'note' => 'If this was not you, change your password and contact {{ support_email }}.',
                'variables' => ['name', 'app_name', 'date', 'browser', 'ip_address', 'action_url', 'support_email'],
            ],
            [
                'key' => 'admin-invite',
                'name' => 'Admin invitation',
                'category' => 'admin',
                'description' => 'Sent when a super administrator adds another administrator.',
                'subject' => 'You have been invited to the {{ app_name }} admin',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'You have been added as <strong>{{ role }}</strong> on the {{ app_name }} admin panel.',
                    'Use the button below to open the admin host and sign in with this email address.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Open admin panel',
                'note' => 'Admin access is host-isolated. The panel is never available on the public domain.',
                'variables' => ['name', 'role', 'app_name', 'action_url'],
            ],
            [
                'key' => 'admin-password-reset',
                'name' => 'Admin password reset',
                'category' => 'admin',
                'description' => 'Password reset for an administrator account.',
                'subject' => 'Reset your {{ app_name }} admin password',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Use the link below to set a new administrator password. It expires in {{ expires_in }}.',
                ],
                'action_url' => '{{ reset_url }}',
                'action_label' => 'Reset admin password',
                'note' => 'Admin sessions expire after inactivity. If you did not request this, contact the platform owner.',
                'variables' => ['name', 'reset_url', 'expires_in'],
            ],
            [
                'key' => 'invitation',
                'name' => 'Workspace invitation',
                'category' => 'account',
                'description' => 'Invitation to collaborate on a project.',
                'subject' => '{{ inviter }} invited you to {{ project }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    '{{ inviter }} invited you to collaborate on <strong>{{ project }}</strong> in {{ app_name }}.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Accept invitation',
                'note' => 'This invitation expires in 7 days.',
                'variables' => ['name', 'inviter', 'project', 'app_name', 'action_url'],
            ],
            [
                'key' => 'project-created',
                'name' => 'Project created',
                'category' => 'account',
                'description' => 'Confirmation when a new project is provisioned.',
                'subject' => 'Your project {{ project }} is ready',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'We created <strong>{{ project }}</strong> on the {{ plan }} plan.',
                    'You can create API keys and send your first notification now.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Open project',
                'note' => 'Every project starts with {{ limit }} delivery units per day.',
                'variables' => ['name', 'project', 'plan', 'limit', 'action_url'],
            ],
            [
                'key' => 'api-key-created',
                'name' => 'API key created',
                'category' => 'security',
                'description' => 'Security notice when a new API key is issued.',
                'subject' => 'New API key created: {{ key_name }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'A new API key "{{ key_name }}" ({{ key_prefix }}) was created on {{ date }}.',
                    'If this was not you, revoke the key immediately.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Manage API keys',
                'note' => 'Secret keys are shown once and stored hashed.',
                'variables' => ['name', 'key_name', 'key_prefix', 'date', 'action_url'],
            ],
            [
                'key' => 'api-key-revoked',
                'name' => 'API key revoked',
                'category' => 'security',
                'description' => 'Security notice when an API key is revoked.',
                'subject' => 'API key revoked: {{ key_name }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'The API key "{{ key_name }}" ({{ key_prefix }}) was revoked on {{ date }}. Requests using it now return 401.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Create a replacement key',
                'note' => 'If you did not revoke this key, review your account activity.',
                'variables' => ['name', 'key_name', 'key_prefix', 'date', 'action_url'],
            ],
            [
                'key' => 'notification-sent',
                'name' => 'Notification completed',
                'category' => 'notifications',
                'description' => 'Summary after a notification finishes fan-out.',
                'subject' => 'Notification sent: {{ notification_title }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    '"{{ notification_title }}" ({{ notification_id }}) finished sending.',
                    'Accepted: <strong>{{ accepted }}</strong> · Failed: <strong>{{ failed }}</strong>',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'View deliveries',
                'note' => 'Accepted means the provider accepted the message, not that a device displayed it.',
                'variables' => ['name', 'notification_title', 'notification_id', 'accepted', 'failed', 'action_url'],
            ],
            [
                'key' => 'notification-failed',
                'name' => 'Notification delivery issues',
                'category' => 'notifications',
                'description' => 'Sent when deliveries for a notification fail.',
                'subject' => 'Delivery issues for "{{ notification_title }}"',
                'paragraphs' => [
                    'Hi {{ name }},',
                    '<strong>{{ failed }}</strong> delivery attempts failed for "{{ notification_title }}" ({{ notification_id }}).',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Inspect failures',
                'note' => 'Failed attempts include the provider response and error text.',
                'variables' => ['name', 'notification_title', 'notification_id', 'failed', 'action_url'],
            ],
            [
                'key' => 'quota-warning',
                'name' => 'Quota warning at 80%',
                'category' => 'usage',
                'description' => 'Warning when a project passes 80% of its daily units.',
                'subject' => 'You have used {{ percent }} of today\'s quota',
                'paragraphs' => [
                    'Hi {{ name }},',
                    '<strong>{{ project }}</strong> has used {{ usage }} of {{ limit }} delivery units today. {{ remaining }} remain.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Review usage',
                'note' => 'Units reset at midnight in the project timezone.',
                'variables' => ['name', 'project', 'usage', 'limit', 'remaining', 'percent', 'action_url'],
            ],
            [
                'key' => 'quota-exceeded',
                'name' => 'Daily quota reached',
                'category' => 'usage',
                'description' => 'Sent when a project hits its daily delivery limit.',
                'subject' => 'Daily quota reached for {{ project }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    '<strong>{{ project }}</strong> reached its {{ limit }} unit daily limit. New sends are paused until tomorrow.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Upgrade or review usage',
                'note' => 'Existing queued deliveries still finish processing.',
                'variables' => ['name', 'project', 'limit', 'action_url'],
            ],
            [
                'key' => 'subscriber-unsubscribed',
                'name' => 'Subscriber unsubscribed',
                'category' => 'notifications',
                'description' => 'Notice when a subscriber opts out.',
                'subject' => 'A subscriber unsubscribed from {{ project }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    '{{ subscriber_id }} unsubscribed on {{ date }}. Future sends skip this subscriber automatically.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Manage subscribers',
                'note' => 'Unsubscribed records are kept for audit and suppression.',
                'variables' => ['name', 'project', 'subscriber_id', 'date', 'action_url'],
            ],
            [
                'key' => 'webhook-failing',
                'name' => 'Webhook deliveries failing',
                'category' => 'notifications',
                'description' => 'Alert when an endpoint repeatedly fails.',
                'subject' => 'Webhook deliveries are failing',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Recent deliveries to <strong>{{ webhook_url }}</strong> are failing. We retry with backoff and keep every attempt in the log.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Inspect webhook',
                'note' => 'Check that your endpoint returns a 2xx response within 5 seconds.',
                'variables' => ['name', 'webhook_url', 'action_url'],
            ],
            [
                'key' => 'weekly-digest',
                'name' => 'Weekly digest',
                'category' => 'notifications',
                'description' => 'Weekly summary of delivery activity.',
                'subject' => 'Your weekly {{ app_name }} digest',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Here is the week for <strong>{{ project }}</strong>.',
                    'Delivery units used: {{ usage }} of {{ limit }} ({{ percent }}). Accepted: {{ accepted }}. Failed: {{ failed }}.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Open analytics',
                'note' => 'Change digest preferences from account settings.',
                'variables' => ['name', 'app_name', 'project', 'usage', 'limit', 'percent', 'accepted', 'failed', 'action_url'],
            ],
            [
                'key' => 'monthly-report',
                'name' => 'Monthly report',
                'category' => 'notifications',
                'description' => 'Monthly delivery and quota report.',
                'subject' => 'Your monthly delivery report',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Here is the monthly summary for <strong>{{ project }}</strong>.',
                    '{{ usage }} units used of {{ limit }} · {{ accepted }} accepted · {{ failed }} failed.',
                ],
                'action_url' => '{{ dashboard_url }}',
                'action_label' => 'Open dashboard',
                'note' => 'Reports use the project timezone.',
                'variables' => ['name', 'project', 'usage', 'limit', 'accepted', 'failed', 'dashboard_url'],
            ],
            [
                'key' => 'payment-receipt',
                'name' => 'Payment receipt',
                'category' => 'billing',
                'description' => 'Receipt after a successful payment.',
                'subject' => 'Receipt for {{ invoice_number }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Thanks for your payment of <strong>{{ amount }} {{ currency }}</strong> on {{ date }}.',
                    'Invoice {{ invoice_number }} is available in your billing history.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'View billing',
                'note' => 'Keep this email for your records.',
                'variables' => ['name', 'amount', 'currency', 'date', 'invoice_number', 'action_url'],
            ],
            [
                'key' => 'invoice-ready',
                'name' => 'Invoice ready',
                'category' => 'billing',
                'description' => 'Sent when a new invoice is generated.',
                'subject' => 'Invoice {{ invoice_number }} is ready',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Invoice {{ invoice_number }} for <strong>{{ amount }} {{ currency }}</strong> is available.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'View invoice',
                'note' => 'Payment is due on {{ date }}.',
                'variables' => ['name', 'invoice_number', 'amount', 'currency', 'date', 'action_url'],
            ],
            [
                'key' => 'subscription-cancelled',
                'name' => 'Subscription cancelled',
                'category' => 'billing',
                'description' => 'Confirmation after a plan is cancelled.',
                'subject' => 'Your subscription was cancelled',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'The {{ plan }} subscription was cancelled on {{ date }}. You keep access until the end of the current period.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Reactivate plan',
                'note' => 'Your projects and delivery history stay available either way.',
                'variables' => ['name', 'plan', 'date', 'action_url'],
            ],
            [
                'key' => 'trial-ending',
                'name' => 'Trial ending',
                'category' => 'billing',
                'description' => 'Reminder before a trial converts.',
                'subject' => 'Your trial ends in 3 days',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Your {{ plan }} trial ends on {{ date }}. Add a payment method to keep sending without interruption.',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Add payment method',
                'note' => 'Nothing is charged automatically if no payment method is added.',
                'variables' => ['name', 'plan', 'date', 'action_url'],
            ],
            [
                'key' => 'backup-completed',
                'name' => 'Backup completed',
                'category' => 'system',
                'description' => 'Result of a scheduled database backup.',
                'subject' => 'Database backup completed',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'A {{ app_name }} database backup finished with status <strong>{{ status }}</strong> on {{ date }}.',
                    'File: {{ backup_file }}',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Open backups',
                'note' => 'Backups are pruned according to the retention setting.',
                'variables' => ['name', 'app_name', 'status', 'date', 'backup_file', 'action_url'],
            ],
            [
                'key' => 'cron-failed',
                'name' => 'Scheduled task failed',
                'category' => 'system',
                'description' => 'Alert when a scheduled task exits with an error.',
                'subject' => 'Scheduled task failed: {{ task }}',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'The scheduled task "{{ task }}" ended with status <strong>{{ status }}</strong> on {{ date }}.',
                    '{{ message }}',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Open cron settings',
                'note' => 'The task output is stored under Cron & tasks in the admin panel.',
                'variables' => ['name', 'task', 'status', 'date', 'message', 'action_url'],
            ],
            [
                'key' => 'contact-confirmation',
                'name' => 'Contact confirmation',
                'category' => 'account',
                'description' => 'Auto-reply after a contact form submission.',
                'subject' => 'We received your message',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'Thanks for contacting {{ app_name }}. We reply to <strong>{{ email }}</strong> within one business day.',
                    'Your message: {{ message }}',
                ],
                'note' => 'Need urgent help? Contact {{ support_email }}.',
                'variables' => ['name', 'email', 'app_name', 'message', 'support_email'],
            ],
            [
                'key' => 'security-alert',
                'name' => 'Security alert',
                'category' => 'security',
                'description' => 'Generic security notice with context.',
                'subject' => 'Security alert for your account',
                'paragraphs' => [
                    'Hi {{ name }},',
                    '{{ message }}',
                    'Time: {{ date }} · IP: {{ ip_address }} · Device: {{ browser }}',
                ],
                'action_url' => '{{ action_url }}',
                'action_label' => 'Review security',
                'note' => 'If this was not you, change your password and contact {{ support_email }}.',
                'variables' => ['name', 'message', 'date', 'ip_address', 'browser', 'action_url', 'support_email'],
            ],
            [
                'key' => 'account-deleted',
                'name' => 'Account deleted',
                'category' => 'account',
                'description' => 'Confirmation after account deletion.',
                'subject' => 'Your {{ app_name }} account was deleted',
                'paragraphs' => [
                    'Hi {{ name }},',
                    'The account for <strong>{{ email }}</strong> was deleted on {{ date }}. Delivery history has been removed.',
                ],
                'note' => 'If this was a mistake, contact {{ support_email }} within 30 days.',
                'variables' => ['name', 'email', 'app_name', 'date', 'support_email'],
            ],
        ];
    }
}

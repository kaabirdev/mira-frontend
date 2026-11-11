<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Support\AuditLogger;
use App\Support\MailTemplates;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmailTemplateController extends Controller
{
    public function index()
    {
        return view('admin.emails.index', [
            'templates' => EmailTemplate::query()->orderBy('category')->orderBy('name')->get(),
            'categories' => EmailTemplate::query()->distinct()->orderBy('category')->pluck('category'),
            'recentLogs' => EmailLog::query()->latest('id')->limit(12)->get(),
        ]);
    }

    public function create()
    {
        return view('admin.emails.form', [
            'template' => new EmailTemplate([
                'locale' => 'en',
                'category' => 'account',
                'is_enabled' => true,
                'subject' => '',
                'body' => '',
                'variables' => [],
            ]),
            'categories' => $this->categories(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $template = EmailTemplate::query()->create($data);

        AuditLogger::log('email_template.created', 'Created email template "'.$template->name.'"', $template, ['key' => $template->key]);

        return redirect()->route('admin.emails.edit', $template)->with('status', 'Email template created.');
    }

    public function edit(EmailTemplate $template)
    {
        return view('admin.emails.form', [
            'template' => $template,
            'categories' => $this->categories(),
        ]);
    }

    public function update(Request $request, EmailTemplate $template)
    {
        $data = $this->validated($request, $template);

        if ($template->is_system && $data['key'] !== $template->key) {
            return back()->withErrors([
                'key' => 'System template keys are fixed because the application calls them by key. Create a new template if you need a different key.',
            ])->withInput();
        }

        $template->update($data);

        AuditLogger::log('email_template.updated', 'Updated email template "'.$template->name.'"', $template, ['key' => $template->key]);

        return back()->with('status', 'Email template saved.');
    }

    public function destroy(EmailTemplate $template)
    {
        if ($template->is_system) {
            return back()->withErrors(['template' => 'System templates are wired into the application. Disable it instead of deleting it.']);
        }

        $name = $template->name;
        $template->delete();

        AuditLogger::log('email_template.deleted', 'Deleted email template "'.$name.'"');

        return redirect()->route('admin.emails.index')->with('status', 'Email template deleted.');
    }

    public function preview(EmailTemplate $template)
    {
        $rendered = MailTemplates::renderTemplate($template, MailTemplates::sampleData());

        return response($rendered['html'])->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function test(Request $request, EmailTemplate $template)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
        ]);

        $sent = MailTemplates::sendTemplate($template, $data['email'], MailTemplates::sampleData());

        AuditLogger::log('email_template.tested', 'Sent a test of email template "'.$template->name.'"', $template, [
            'to' => $data['email'],
            'sent' => $sent,
        ]);

        return back()->with(
            $sent ? 'status' : 'error',
            $sent
                ? 'Test email sent to '.$data['email'].'. Check the log driver if MAIL_MAILER=log.'
                : 'The test email could not be sent. Check storage/logs/laravel.log and your mail configuration.'
        );
    }

    /**
     * @return array<string, string>
     */
    protected function validated(Request $request, ?EmailTemplate $template = null): array
    {
        $data = $request->validate([
            'key' => [
                'required', 'alpha_dash', 'max:80',
                Rule::unique('email_templates', 'key')->ignore($template?->id),
            ],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:40'],
            'locale' => ['nullable', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'variables' => ['nullable', 'string', 'max:2000'],
        ]);

        $variables = preg_split('/[\r\n,]+/', (string) ($data['variables'] ?? '')) ?: [];

        return [
            'key' => $data['key'],
            'name' => $data['name'],
            'category' => $data['category'],
            'locale' => $data['locale'] ?: 'en',
            'description' => $data['description'] ?? null,
            'subject' => $data['subject'],
            'body' => $data['body'],
            'variables' => array_values(array_filter(array_map('trim', $variables))),
            'is_enabled' => $request->boolean('is_enabled'),
            'updated_by' => auth('admin')->id(),
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function categories(): array
    {
        return ['account', 'security', 'billing', 'usage', 'notifications', 'admin', 'system'];
    }
}

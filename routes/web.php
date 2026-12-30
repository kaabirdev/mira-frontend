<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\Socialite\SocialiteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin panel — only answers on the configured admin host
|--------------------------------------------------------------------------
|
| Registered before the customer routes so that /login on the admin host is
| never swallowed by the customer login route. The domain constraint makes
| these routes invisible on every other host.
|
*/
$adminHost = strtolower(trim((string) config('mira.admin_host')));
$appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
$adminOnPath = $adminHost === '' || $adminHost === $appHost;
$adminPath = trim((string) config('mira.admin_path', 'admin'), '/');
/*
 * Search engine files must answer on every host, including the admin host.
 * They are registered before the host-scoped groups so the admin catch-all
 * cannot swallow them.
 */
Route::get('/sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SiteController::class, 'robots'])->name('robots');

$adminRoutes = function () {
        Route::get('/login', [Admin\AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [Admin\AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
        Route::post('/logout', [Admin\AuthController::class, 'logout'])->middleware('auth:admin')->name('logout');

        Route::middleware(['auth:admin', 'admin.timeout'])->group(function () {
            Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

            Route::get('/pages', [Admin\PageController::class, 'index'])->name('pages.index');
            Route::get('/pages/create', [Admin\PageController::class, 'create'])->name('pages.create');
            Route::post('/pages', [Admin\PageController::class, 'store'])->name('pages.store');
            Route::get('/pages/{page}/edit', [Admin\PageController::class, 'edit'])->name('pages.edit');
            Route::put('/pages/{page}', [Admin\PageController::class, 'update'])->name('pages.update');
            Route::delete('/pages/{page}', [Admin\PageController::class, 'destroy'])->name('pages.destroy');
            Route::post('/pages/{page}/toggle', [Admin\PageController::class, 'toggle'])->name('pages.toggle');
            Route::get('/pages/{page}/preview', [Admin\PageController::class, 'preview'])->name('pages.preview');

            Route::get('/seo', [Admin\SeoController::class, 'index'])->name('seo.index');
            Route::post('/seo/rebuild', [Admin\SeoController::class, 'rebuild'])->name('seo.rebuild');

            Route::get('/menus', [Admin\MenuController::class, 'index'])->name('menus.index');
            Route::get('/menus/create', [Admin\MenuController::class, 'create'])->name('menus.create');
            Route::post('/menus', [Admin\MenuController::class, 'store'])->name('menus.store');
            Route::get('/menus/{menu}/edit', [Admin\MenuController::class, 'edit'])->name('menus.edit');
            Route::put('/menus/{menu}', [Admin\MenuController::class, 'update'])->name('menus.update');
            Route::delete('/menus/{menu}', [Admin\MenuController::class, 'destroy'])->name('menus.destroy');

            Route::get('/redirects', [Admin\RedirectController::class, 'index'])->name('redirects.index');
            Route::post('/redirects', [Admin\RedirectController::class, 'store'])->name('redirects.store');
            Route::put('/redirects/{redirect}', [Admin\RedirectController::class, 'update'])->name('redirects.update');
            Route::delete('/redirects/{redirect}', [Admin\RedirectController::class, 'destroy'])->name('redirects.destroy');

            Route::get('/settings', [Admin\SettingController::class, 'index'])->name('settings.index');
            Route::post('/settings', [Admin\SettingController::class, 'update'])->name('settings.update');
            Route::post('/settings/create', [Admin\SettingController::class, 'store'])->name('settings.store');
            Route::delete('/settings/{setting}', [Admin\SettingController::class, 'destroy'])->name('settings.destroy');

            Route::get('/projects', [Admin\ProjectController::class, 'index'])->name('projects.index');
            Route::post('/projects/{project}/toggle', [Admin\ProjectController::class, 'toggle'])->name('projects.toggle');

            Route::get('/billing/plans', [Admin\PlanController::class, 'index'])->name('billing.plans.index');
            Route::get('/billing/plans/create', [Admin\PlanController::class, 'create'])->name('billing.plans.create');
            Route::post('/billing/plans', [Admin\PlanController::class, 'store'])->name('billing.plans.store');
            Route::get('/billing/plans/{plan}/edit', [Admin\PlanController::class, 'edit'])->name('billing.plans.edit');
            Route::put('/billing/plans/{plan}', [Admin\PlanController::class, 'update'])->name('billing.plans.update');
            Route::delete('/billing/plans/{plan}', [Admin\PlanController::class, 'destroy'])->name('billing.plans.destroy');
            Route::post('/billing/plans/{plan}/toggle', [Admin\PlanController::class, 'toggle'])->name('billing.plans.toggle');

            Route::get('/billing/gateways', [Admin\PaymentGatewayController::class, 'index'])->name('billing.gateways.index');
            Route::get('/billing/gateways/{gateway}/edit', [Admin\PaymentGatewayController::class, 'edit'])->name('billing.gateways.edit');
            Route::put('/billing/gateways/{gateway}', [Admin\PaymentGatewayController::class, 'update'])->name('billing.gateways.update');
            Route::post('/billing/gateways/{gateway}/toggle', [Admin\PaymentGatewayController::class, 'toggle'])->name('billing.gateways.toggle');

            Route::get('/billing/payments', [Admin\PaymentController::class, 'index'])->name('billing.payments.index');
            Route::get('/billing/payments/{payment}', [Admin\PaymentController::class, 'show'])->name('billing.payments.show');
            Route::post('/billing/payments/{payment}/refund', [Admin\PaymentController::class, 'refund'])->name('billing.payments.refund');
            Route::post('/billing/payments/{payment}/reconcile', [Admin\PaymentController::class, 'reconcile'])->name('billing.payments.reconcile');
            Route::get('/billing/payments/{payment}/invoice', [Admin\PaymentController::class, 'invoice'])->name('billing.payments.invoice');

            Route::get('/emails', [Admin\EmailTemplateController::class, 'index'])->name('emails.index');
            Route::get('/emails/create', [Admin\EmailTemplateController::class, 'create'])->name('emails.create');
            Route::post('/emails', [Admin\EmailTemplateController::class, 'store'])->name('emails.store');
            Route::get('/emails/{template}/edit', [Admin\EmailTemplateController::class, 'edit'])->name('emails.edit');
            Route::put('/emails/{template}', [Admin\EmailTemplateController::class, 'update'])->name('emails.update');
            Route::delete('/emails/{template}', [Admin\EmailTemplateController::class, 'destroy'])->name('emails.destroy');
            Route::get('/emails/{template}/preview', [Admin\EmailTemplateController::class, 'preview'])->name('emails.preview');
            Route::post('/emails/{template}/test', [Admin\EmailTemplateController::class, 'test'])->name('emails.test');

            Route::get('/backups', [Admin\BackupController::class, 'index'])->name('backups.index');
            Route::get('/backups/config', [Admin\BackupController::class, 'downloadConfig'])->name('backups.config');
            Route::post('/backups/config', [Admin\BackupController::class, 'importConfig'])->name('backups.config.import');
            Route::post('/backups/database', [Admin\BackupController::class, 'createDatabase'])->name('backups.database.create');
            Route::get('/backups/database/download', [Admin\BackupController::class, 'downloadDatabase'])->name('backups.database.download');
            Route::get('/backups/files/{file}', [Admin\BackupController::class, 'downloadStored'])->name('backups.file');

            Route::get('/system', [Admin\SystemController::class, 'index'])->name('system.index');
            Route::post('/system/run/{task}', [Admin\SystemController::class, 'run'])->name('system.run');
            Route::post('/system/token', [Admin\SystemController::class, 'rotateToken'])->name('system.token');

            Route::get('/docs', [Admin\DocsController::class, 'index'])->name('docs.index');

            Route::middleware('admin.super')->group(function () {
                Route::get('/admins', [Admin\AdminUserController::class, 'index'])->name('admins.index');
                Route::get('/admins/create', [Admin\AdminUserController::class, 'create'])->name('admins.create');
                Route::post('/admins', [Admin\AdminUserController::class, 'store'])->name('admins.store');
                Route::get('/admins/{admin}/edit', [Admin\AdminUserController::class, 'edit'])->name('admins.edit');
                Route::put('/admins/{admin}', [Admin\AdminUserController::class, 'update'])->name('admins.update');
                Route::delete('/admins/{admin}', [Admin\AdminUserController::class, 'destroy'])->name('admins.destroy');

                Route::post('/backups/reset', [Admin\BackupController::class, 'reset'])->name('backups.reset');

                Route::get('/developer-guide', [Admin\DocsController::class, 'developerGuide'])->name('developer-guide');
            });

            Route::get('/audit', [Admin\AuditController::class, 'index'])->name('audit.index');
        });

        /*
         * Unknown paths on the admin host must not fall through to public
         * routes. Answer them here so the two route sets stay isolated.
         */
        Route::any('/{path}', fn () => abort(404))->where('path', '.*');
};

if ($adminOnPath) {
    // Single-host install (localhost, an IP address or ADMIN_HOST matching the
    // public host): mount the panel at /admin instead of a dedicated domain.
    Route::prefix($adminPath === '' ? 'admin' : $adminPath)
        ->middleware(['admin.ip'])
        ->name('admin.')
        ->group($adminRoutes);
} else {
    Route::domain($adminHost)
        ->middleware(['admin.host', 'admin.ip'])
        ->name('admin.')
        ->group($adminRoutes);
}

/*
|--------------------------------------------------------------------------
| Public site, customer auth and dashboard — never on the admin host
|--------------------------------------------------------------------------
*/
Route::middleware('public.host')->group(function () {
    /*
    |----------------------------------------------------------------------
    | Public site (dynamic CMS pages)
    |----------------------------------------------------------------------
    */
    Route::get('/', [SiteController::class, 'show'])->name('home');

    /*
    |----------------------------------------------------------------------
    | Payment gateway callbacks and webhooks (signature verified server-side)
    |----------------------------------------------------------------------
    */
    Route::post('/payments/webhook/{code}', [PaymentWebhookController::class, 'webhook'])
        ->middleware('throttle:300,1')->name('payments.webhook');
    Route::get('/payments/return/{code}', [PaymentWebhookController::class, 'return'])
        ->middleware('throttle:120,1')->name('payments.return');

    /*
    |----------------------------------------------------------------------
    | Customer authentication
    |----------------------------------------------------------------------
    */
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

    /*
    |----------------------------------------------------------------------
    | Social sign-in (Google, GitHub) and shared-hosting web cron
    |----------------------------------------------------------------------
    */
    Route::get('/auth/{provider}/redirect', [SocialiteController::class, 'redirect'])
        ->middleware('throttle:30,1')->name('social.redirect');
    Route::get('/auth/{provider}/callback', [SocialiteController::class, 'callback'])
        ->middleware('throttle:30,1')->name('social.callback');
    Route::match(['get', 'post'], '/cron/{token}', [CronController::class, 'run'])
        ->middleware('throttle:20,1')->name('cron.run');

    /*
    |----------------------------------------------------------------------
    | Dashboard
    |----------------------------------------------------------------------
    */
    Route::middleware('auth')->prefix('app')->group(function () {
        Route::get('/', [DashboardController::class, 'show'])->name('dashboard');
        Route::get('/projects', [DashboardController::class, 'show'])->defaults('page', 'projects')->name('dashboard.projects');
        Route::get('/subscribers', [DashboardController::class, 'show'])->defaults('page', 'subscribers')->name('dashboard.subscribers');
        Route::get('/notifications', [DashboardController::class, 'show'])->defaults('page', 'notifications')->name('dashboard.notifications');
        Route::get('/notifications/{id}', [DashboardController::class, 'notification'])->name('dashboard.notification');
        Route::get('/deliveries', [DashboardController::class, 'show'])->defaults('page', 'deliveries')->name('dashboard.deliveries');
        Route::get('/analytics', [DashboardController::class, 'show'])->defaults('page', 'analytics')->name('dashboard.analytics');
        Route::get('/api-keys', [DashboardController::class, 'show'])->defaults('page', 'api-keys')->name('dashboard.keys');
        Route::get('/webhooks', [DashboardController::class, 'show'])->defaults('page', 'webhooks')->name('dashboard.webhooks');
        Route::get('/usage', [DashboardController::class, 'show'])->defaults('page', 'usage')->name('dashboard.usage');
        Route::get('/settings', [DashboardController::class, 'show'])->defaults('page', 'settings')->name('dashboard.settings');

        Route::post('/projects/{project}/select', [DashboardController::class, 'selectProject'])->name('dashboard.project.select');

        Route::post('/billing/checkout', [BillingController::class, 'checkout'])
            ->middleware('throttle:20,1')->name('dashboard.billing.checkout');
        Route::get('/billing/invoices/{invoice}', [BillingController::class, 'invoice'])->name('dashboard.billing.invoice');
    });

    /*
    |----------------------------------------------------------------------
    | Dashboard JSON API
    |----------------------------------------------------------------------
    */
    Route::middleware(['auth', 'throttle:120,1'])->prefix('app/api')->name('dashboard.api.')->group(function () {
        Route::get('/data', [DashboardApiController::class, 'data'])->name('data');
        Route::post('/projects', [DashboardApiController::class, 'storeProject'])->name('projects.store');
        Route::post('/projects/{project}/select', [DashboardApiController::class, 'selectProject'])->name('projects.select');
        Route::post('/subscribers', [DashboardApiController::class, 'storeSubscriber'])->name('subscribers.store');
        Route::delete('/subscribers/{subscriber}', [DashboardApiController::class, 'destroySubscriber'])->name('subscribers.destroy');
        Route::post('/notifications', [DashboardApiController::class, 'storeNotification'])->name('notifications.store');
        Route::get('/notifications/{uuid}', [DashboardApiController::class, 'showNotification'])->name('notifications.show');
        Route::post('/keys', [DashboardApiController::class, 'storeKey'])->name('keys.store');
        Route::post('/keys/{apiKey}/revoke', [DashboardApiController::class, 'revokeKey'])->name('keys.revoke');
        Route::post('/webhooks', [DashboardApiController::class, 'storeWebhook'])->name('webhooks.store');
        Route::patch('/webhooks/{webhook}/toggle', [DashboardApiController::class, 'toggleWebhook'])->name('webhooks.toggle');
        Route::delete('/webhooks/{webhook}', [DashboardApiController::class, 'destroyWebhook'])->name('webhooks.destroy');
        Route::post('/webhooks/{webhook}/test', [DashboardApiController::class, 'testWebhook'])->name('webhooks.test');
        Route::patch('/profile', [DashboardApiController::class, 'updateProfile'])->name('profile.update');
        Route::post('/password', [DashboardApiController::class, 'updatePassword'])->name('password.update');
    });

    /*
    |----------------------------------------------------------------------
    | CMS catch-all (must be the last route)
    |----------------------------------------------------------------------
    */
    Route::get('/{path}', [SiteController::class, 'show'])->where('path', '.*')->name('page');
});

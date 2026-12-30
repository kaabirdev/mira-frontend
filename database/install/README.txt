MIRA - BUNDLED DATABASE
======================

mira.sqlite is a ready-to-use, importable SQLite database built from the current
migrations. Use it when you cannot or do not want to run `php artisan migrate --seed`.

WHAT IT CONTAINS
----------------
- 1 administrator: admin@mira.local / Admin!Mira2026
- 11 CMS pages with content and SEO metadata
- 4 navigation menus
- All 53 platform settings (site, SEO, marketing, OAuth, cron, backup, maintenance, email, billing)
- 30 editable email templates (including payment receipts, invoices and cancellation notices)
- 3 subscription plans: Free, Growth and Scale
- 7 payment gateways (Stripe, PayPal, Razorpay, Paystack, SSLCommerz, bKash, Nagad),
  disabled and in sandbox mode with no credentials until you configure them in the admin panel
- A random web cron token

It does NOT contain a demo customer, projects, subscribers, notifications or delivery
history. The terminal seeder (`php artisan migrate --seed`) remains available as an
alternative and includes the demo workspace.

HOW TO IMPORT
-------------
1. Upload this file as:

       database/database.sqlite

   Keep the .sqlite extension. SQLite does not care about the extension, but Mira's
   default configuration looks for database/database.sqlite.

2. Make sure .env contains:

       DB_CONNECTION=sqlite

3. Open the site and sign in at the admin host with the credentials above, then change
   the password immediately.

Alternative: leave database/database.sqlite absent. The first request runs
bootstrap/installer.php, which copies this file automatically.

To use the file with the `.db` extension instead, set an absolute path in .env:

    DB_DATABASE=/full/path/to/database/mira.db

Terminal alternative (same schema, demo data included):

    php artisan migrate --seed

NOTES
-----
- Do not edit the bundled file in place; copy it first. Keeping the original lets you start
  over.
- The database stores hashed passwords and API keys. Treat it as a secret.
- After importing, run the maintenance/backup task at least once (Admin -> Cron & tasks).

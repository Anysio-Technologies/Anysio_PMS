# Install Anysio on a phone

Deploy the application changes, including `public/manifest.webmanifest`, `public/sw.js`,
the complete `public/pwa/` directory, and the updated Blade templates. Run the normal
`npm ci` / `npm run build` release steps and rebuild Blade caches if your deployment
caches views. No additional packages or database migrations are required.

## Hosting requirements

- Serve Laravel's `public/` directory over HTTPS with a certificate trusted by the phone.
- Set `APP_URL` to the actual HTTPS application URL. Ensure Laravel recognizes HTTPS
  when deployed behind a trusted reverse proxy; generated PWA links must use HTTPS.
- Keep the manifest, service worker and `pwa/` files public, on the same origin as
  the application. Serve `sw.js` as JavaScript and the manifest as
  `application/manifest+json`. Apache's configuration includes the manifest MIME type.
- Configure proxies/CDNs to revalidate `sw.js`, `pwa/install.js` and the manifest;
  do not give these files immutable, long-lived caching. Do not cache authenticated
  pages or API responses at a proxy/CDN.
- A phone cannot access the computer through `localhost`. An HTTP LAN IP is also
  insufficient for the full PWA flow. For local testing, use a reachable HTTPS host
  with a trusted certificate and production-built assets, rather than Vite's
  development server.

## Installation

On this laptop (Docker or XAMPP), use **https://anysio-pms.local/login**. See
[stable local phone setup](local-development.md) for discovery and trusted HTTPS.

Open the HTTPS login page or Profile page on the phone.

- **Android:** use Chrome. Tap **Install app** when offered, or use the browser menu's
  **Install app** / **Add to Home screen** option.
- **iPhone:** use Safari. Tap **Share**, then **Add to Home Screen** and **Add**.
  If an **Open as Web App** option appears, keep it enabled.

Launch Anysio from its new icon. It starts at the dashboard and redirects to login
when required. The installed application uses normal session authentication,
account boundaries and permissions. An internet connection is required.

## Verification and updates

Check the login page and Profile at a narrow phone width. In browser developer
tools, check the manifest, icon loading, standalone display and registered service
worker. Verify login/logout, account switching, uploads and document downloads on
an actual phone. After the service worker activates, disabling the connection and
navigating should show the generic offline page.

Only the public offline HTML is stored in Cache Storage. Business pages, financial
records, API responses and form submissions are never cached by the service worker.
The offline screen does not confirm whether a pending submission succeeded; after
reconnecting, check the relevant record before retrying a payment or other action.

Normal pages continue to load from the server, so application updates follow the
usual deployment process. Increment the cache version in `public/sw.js` whenever
the offline page changes. Cache cleanup is restricted to this application's scope.

Installed apps display a small SVG spinner, without visible text, for page navigation and native form
submissions, and clear it on page load or history restoration. AJAX actions retain
their existing loading controls. This indicator becomes available after the page's
HTML and navigation script load; the phone controls the launch screen before that.
The navigation styles and script are public files and must be included in deployment.

## Device push notifications

After login, authenticated pages check the device subscription for the current user.
When notifications are disabled, a floating reminder offers Enable notifications,
using the same minimize and close behavior as the advance-payment and install-app
notices: minimize keeps a small bar on every page, and the X closes it for the rest
of the current login; preferences are isolated by user. Blocked browser
permission shows site-settings guidance. Unsupported devices and unconfigured servers
are not prompted. Explicitly disabling notifications suppresses the reminder for the
current login. Profile retains Disable and Send test controls for enabled devices.

The user must explicitly allow the browser permission prompt. Ticket pushes display
the ticket subject and a sanitized message preview (up to 240 characters), including
after sign-out. Attachment-only sends display "Sent an attachment." Other signed-out
alerts stay generic. Tapping a push opens the dashboard. The existing
bell refreshes when push arrives while the app is open. Push payloads
also include the unread count, which sets or clears the installed app badge where
the browser/OS supports the Badging API. Opening the app and marking notifications
read synchronize that count. Test pushes do not create unread notification records.
Repeated tagged notifications request re-alerting; the app leaves sound, vibration,
and banner presentation to the phone's notification and Focus settings.
Lease/invoice events and tenant Customer Service ticket creation/replies trigger
delivery through `NotificationService`. Each submitted message/attachment batch
creates one notice. Tenant messages notify the recorded owner, resolved manager,
and authorized staff in that account; management replies notify the tenant.
Personal/portal notification preferences still apply. Stored upload paths are not
used as previews. Ticket text is intentionally visible in device notifications;
invoice/payment data continues to follow its own notification templates.

Server deployment steps:

1. Install locked PHP dependencies with `composer install` and build frontend assets.
2. Run the `2026_11_23_000001_create_push_subscriptions_table.php` and
   `2026_11_23_000002_add_logged_out_at_to_push_subscriptions_table.php` migrations.
3. Run `php artisan webpush:keys` once. Keep the resulting `.env` keys private and
   stable. Set `WEBPUSH_SUBJECT` to a valid `mailto:` address if `MAIL_FROM_ADDRESS`
   is not appropriate. Clear cached config and restart workers after config changes.
4. Keep a supervised worker running:

   ```sh
   php artisan queue:work database --queue=push --sleep=3 --tries=1 --timeout=30
   ```

On XAMPP for Windows, set OpenSSL's configuration **before starting PHP**. In PowerShell:

```powershell
$env:OPENSSL_CONF = 'C:/xampp/apache/conf/openssl.cnf'
php artisan queue:work database --queue=push --sleep=3 --tries=1 --timeout=30
```

Use the same environment setting before `webpush:keys` or the encryption runtime test
if PHP cannot generate EC keys. Setting it only inside a running PHP process may be
too late. On a hosted Linux server, use that server's OpenSSL configuration.

The server needs outbound HTTPS access to browser push providers, and devices need
internet access. Trusted HTTPS and the browser/OS notification permission are required.
On supported iPhones, enable notifications from the installed home-screen app. Banners,
sounds, delivery timing and background operation depend on the browser, device settings
and Do Not Disturb. A local XAMPP server must remain running to send events.

Subscriptions are encrypted at rest and stay active after logout. Signed-out devices
receive generic alerts except for ticket subjects/message previews. An encrypted HttpOnly device cookie identifies the
subscription across logins: signing in to a different verified account replaces the
subscription ID and switches its ownership, invalidating old queued jobs, including
test pushes. Other devices keep their own account bindings. Initial browser permission
is still required; explicitly disabling notifications removes the device subscription.
Existing authorized browser subscriptions refresh the device cookie on authenticated
pages. If that cookie is missing on an account switch, the browser replaces its old
endpoint instead of claiming another account's endpoint. Already delivered or in-flight
provider messages cannot be recalled. Each committed notification queues one delivery per subscribed device; push
errors do not roll back financial operations. Expired subscriptions are removed. Failed
jobs are recorded by Laravel; check the queue and logs if a test does not arrive. No
automatic retry is configured, to avoid repeated alerts after uncertain delivery.

Targeted automated checks:

```sh
node --test tests/Frontend/pwa.test.mjs tests/Frontend/pwa-navigation.test.mjs tests/Frontend/push-notifications.test.mjs
php artisan test --compact --filter='WebPushTest|ExampleTest|RecurringInvoiceGenerationTest|WebPushEncryptionTest'
npm run build
```

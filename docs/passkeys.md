# Passkey sign-in

Password login remains available. After password login on a supported browser,
verified users without a remembered device setup see an optional Enable / Skip
screen before the dashboard. Settings → System → Passkeys remains available later.

Passkeys are visible only for the signed-in user's own verified account. Management
and staff require `settings.manage passkeys`; tenants and owners manage their own.
Selecting another user in Settings never exposes their credentials.

Adding a passkey requires the actual signed-in user's password verification, either
in Settings or the immediately preceding password login. The device
then verifies its fingerprint, face, PIN, or screen lock. Anysio stores only the
credential identifier, public key, signature counter, name, and usage dates. No
biometric templates, private keys, or attestation certificates are stored.

Login supports an explicit passkey button and conditional email-field autofill
where available. Device cancellation returns to the password form. Registration
and authentication use short-lived single-use session challenges, session locks,
CSRF protection, throttling, exact origin validation, required user verification,
and cryptographic verification through `lbuchs/webauthn`. Removing a passkey is
scoped to the actual signed-in user and requires their password.

Both sign-in methods use `LoginSessionService` for session rotation, account
landing pages, subscription checks, and notification-device account switching.
Passkey sign-in does not count as password confirmation for password-only actions.

## Fingerprint button on the login page

The login page uses a fingerprint icon immediately to the right of Log in. Its
accessible name explains that fingerprint, face or device PIN may be used. The
device controls the actual verification method; the underlying protocol remains
WebAuthn/passkeys.

First-time users see only Log in. After successful password login, a supported
browser without an enabled preference for that account opens the setup screen.
Skip continues to the account's normal landing page and creates no credential.
Enable opens the device prompt without asking for the password again. The server
requires an authenticated, verified session and a short-lived setup offer bound to
the user and current password hash. It verifies the registration attestation before
saving the credential and continuing to the same landing page. Cancelled or failed
device verification leaves Skip available; the user is already password-authenticated.

The setup screen prepares its registration challenge on load. Once ready, Enable
calls the device API directly from the click, without awaiting another network
request first. Preparation, verification and saving have visible status messages;
cancelled or blocked verification is reported inline rather than silently ignored.
If preparation must be retried, the page asks for a fresh tap after it becomes ready.

Successful setup stores a per-origin, per-email browser preference and the last
enabled account. On later visits, the fingerprint button appears for that account;
entering another account's email rechecks its own preference. Skipping does not set
an enabled preference. The fingerprint icon and Log in button stay in one row.
Log in retains its label and shared button spinner while submitting, and opts out
of the installed app's floating navigation indicator. Login feedback uses the shared
session-status notification instead of an extra inline message.
Browser preferences only control UI visibility and never authorize access. Device
credentials are still cryptographically checked on every sign-in. If browser storage
is cleared, users can sign in with a password and set up this browser again. The old
guest enrollment endpoints have been removed. Passwords are never saved in preferences
or the pending setup offer. No Profile visit is needed for the optional setup flow.

## Deployment

1. Install the locked Composer dependencies and run
   `2026_11_24_000001_create_passkey_credentials_table.php`.
2. Set each deployment's externally visible address:

   | Environment | APP_URL / PASSKEY_ORIGIN | RP ID (derived by default) |
   | --- | --- | --- |
   | Local | `http://localhost` | `localhost` |
   | Production | `https://pms.anysio.com` | `pms.anysio.com` |
   | Test | `https://test-pms.anysio.com` | `test-pms.anysio.com` |

   `PASSKEY_ORIGIN` overrides `APP_URL` for passkeys. A path prefix is excluded
   from the origin; a non-default port is retained. Leave `PASSKEY_RP_ID` empty
   to isolate passkeys to the origin's hostname. Do not use the shared parent
   domain when production and test should remain isolated. Credentials enrolled
   on one hostname do not automatically work on another.
3. Clear cached configuration after environment changes and rebuild frontend assets.
   HTTPS is required outside localhost. Raw IPv4/IPv6 addresses are not supported
   as WebAuthn relying parties, even when the IP has a trusted HTTPS certificate.
   Both options endpoints return the configured origin; the frontend checks it
   before invoking the authenticator and gives an actionable address message.
4. Test enrollment and sign-in with the target phone/browser. Credential managers
   may sync passkeys between devices; the OS chooses the verification method, so
   a biometric-only prompt cannot be guaranteed.

Automated checks: `tests/Feature/PasskeyAuthenticationTest.php` and
`node --test tests/Frontend/passkeys.test.mjs`. PHP tests generate real RSA WebAuthn
registration/assertion fixtures; they do not emulate a biometric sensor. On XAMPP,
set `OPENSSL_CONF` to your OpenSSL configuration before starting PHP if required.

## Current local phone setup

Use https://anysio-pms.local/login on both laptop and phone. See [stable local development setup](local-development.md) for certificates, discovery startup and phone verification. IP-based sslip.io setup is no longer needed.

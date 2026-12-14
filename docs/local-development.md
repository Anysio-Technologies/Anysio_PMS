# Stable local phone address

Use **https://anysio-pms.local/login** on both the laptop and phone. Do not use the
old IP or IP-based sslip.io address. The hostname stays the same when DHCP changes
the laptop's IP. This is local development; it does not expose Anysio online.

The site now runs on Docker. Set it up first with
[docs/docker/local-development.md](docker/local-development.md), then follow
**Phone access on Docker** below. The XAMPP steps further down are kept for switching back.

## Phone access on Docker

1. In `.env`, set `PMS_BIND_IP=0.0.0.0` and run `docker compose up -d` (Windows asks once
   whether Docker may use the network: allow **Private networks** only).
2. From an **Administrator PowerShell** window in this project, run:

   ```powershell
   .\scripts\setup-local-mdns.ps1 -Docker
   ```

   This adds the laptop hosts entry and the `Anysio local discovery` logon task. It does
   not touch XAMPP. The Docker certificate comes from the same mkcert CA, so a phone that
   already trusts that CA needs nothing new.
3. Continue with steps 5 to 7 of the XAMPP setup below.

## Initial setup on XAMPP (old)

1. Install locked dependencies with `npm ci`. The discovery dependency requires
   Node 22 or newer; also meet the project's existing Vite Node requirement.
   Keep the existing trusted mkcert CA installed.
2. From an **Administrator PowerShell** window in this project, run:

   ```powershell
   .\scripts\setup-local-mdns.ps1
   ```

   This configures the Anysio Apache virtual host and certificate, adds a laptop-only
   hosts entry, and registers the `Anysio local discovery` logon task. The original
   Apache configuration is saved as `httpd-vhosts.conf.before-anysio-mdns`.
   Other virtual hosts are preserved. Apache syntax is checked before proceeding.
3. Set the local `.env`:

   ```dotenv
   APP_URL=https://anysio-pms.local
   PASSKEY_ORIGIN=https://anysio-pms.local
   PASSKEY_RP_ID=anysio-pms.local
   ```

4. Run `php artisan config:clear`. Stop and Start Apache in XAMPP.
5. Discovery starts at the next Windows sign-in. For immediate use, start
   `Anysio local discovery` in Windows Task Scheduler, or run `npm run local:mdns`
   in a terminal and keep it open. Run only one copy.
6. Connect the phone to the same Wi-Fi. Open the address with no security warning.
   A phone that trusts this laptop's existing mkcert CA does not need a new CA.
   Otherwise install that CA certificate as trusted on the phone, never its private key.
7. Sign in with your password. Enable device sign-in when offered. Install the app
   from this address and enable notifications there. An older installation,
   notification subscription or passkey from another hostname does not migrate.
   After confirming the new installation works, remove the old phone shortcut/app.

The helper uses the `Wi-Fi` interface and follows IP changes. For a differently
named adapter, set `ANYSIO_MDNS_INTERFACE` to its name before launching the helper.
The startup task uses the default unless that environment variable is configured
for the Windows user. Keep the laptop awake and Apache running. Push delivery
also needs the existing queue worker and internet access.

## Troubleshooting

Run `npm run local:mdns:check` to send an actual multicast DNS query. It must return
the laptop's current Wi-Fi IPv4 address. The laptop hosts entry alone does not
verify phone discovery. Windows Firewall must permit Node's mDNS UDP traffic on
port 5353. Avoid disabling the firewall. Check Task Scheduler's last run result
if discovery stops. The helper exits if another device claims `anysio-pms.local`.

Modern Android and Apple devices support `.local` discovery, but guest Wi-Fi,
client isolation, VPNs and networks blocking multicast can prevent it. Phone
verification is required on the actual network; this address cannot guarantee
access on every Wi-Fi. A stable hosted HTTPS domain is appropriate for production.

The setup script assumes this project's existing `C:\xampp` installation and
`C:\tools\mkcert.exe.exe`. It does not change router settings or assign a static IP.

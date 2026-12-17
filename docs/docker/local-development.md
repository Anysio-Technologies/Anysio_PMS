# Local development on Docker (Windows)

This replaces XAMPP on your own computer. **The live cPanel server does not change**: you still
push to git and deploy to the test site and then production the same way. cPanel cannot run
Docker, and `.cpanel.yml` deletes the Docker files after copying, so they never reach the server.

| | Address |
|---|---|
| Anysio PMS | https://anysio-pms.local (was https://anysio.local) |
| Anysio hub | https://anysio-hub.local |
| Mailpit (all emails sent locally) | http://localhost:8025 |
| phpMyAdmin (PMS and hub databases) | http://localhost:8080 |

## What runs

PMS (`compose.yaml` in this folder):

| Container | What it is | Same as live server |
|---|---|---|
| `app` | PHP + Apache, HTTPS | PHP 8.4 (server: 8.4.28), Apache reads `public/.htaccess` like cPanel |
| `mysql` | Database `anysio_db` | MariaDB 10.11 (server: 10.11.20) |
| `mailpit` | Catches every email | |
| `phpmyadmin` | Replaces XAMPP phpMyAdmin | phpMyAdmin 5.2.3 |
| `edge` | Front door on ports 80/443; sends `anysio-pms.local` to PMS and `anysio-hub.local` to the hub | |
| `queue`, `scheduler` | Background jobs and scheduled tasks; off unless you ask (see below) | |

The hub (`AnysioHub/compose.yaml`) has its own `app`, `queue`, `scheduler` and `mysql`
(database `anysio_hub`, MariaDB 10.11). Both stacks share the Docker network `anysio-dev`, so
PMS and the hub reach each other at the same https addresses your browser uses.

Versions are set in `.env` (`PHP_VERSION`, `PMS_DB_IMAGE`, `HUB_DB_IMAGE`). If the server
is upgraded, change them and run `docker compose up -d --build`.

**Character set:** the server's MariaDB default is `latin1`, but Laravel always connects with
`utf8mb4` / `utf8mb4_unicode_ci` (`config/database.php`), so tables are created the same on both.
The Docker database also defaults to `utf8mb4_unicode_ci`. Keep `DB_CHARSET`/`DB_COLLATION`
unset (or utf8mb4) in every `.env` so the two stay alike.

---

## One-time setup

### 1. Install Docker Desktop with WSL 2

1. Open **PowerShell as Administrator** and run `wsl --install`. Restart Windows when asked.
2. Download and install Docker Desktop for Windows from docker.com. Keep **Use WSL 2 instead of
   Hyper-V** ticked.
3. Start Docker Desktop. In **Settings > General**, make sure **Use the WSL 2 based engine** is on.
   Optional: tick **Start Docker Desktop when you sign in**.
4. Check in a new PowerShell window: `docker version` and `docker compose version`.

### 2. Back up the XAMPP databases (XAMPP still running)

In XAMPP's phpMyAdmin (http://localhost/phpmyadmin): select `anysio_db` > **Export** > Quick > SQL >
**Export**. Do the same for `anysio_hub` if it lives in XAMPP. Or in Command Prompt:

```bat
cd C:\xampp\htdocs\dashboard\db-backups-20261213
C:\xampp\mysql\bin\mysqldump -u root --single-transaction --routines --triggers --default-character-set=utf8mb4 anysio_db > anysio_db-before-docker.sql
C:\xampp\mysql\bin\mysqldump -u root --single-transaction --routines --triggers --default-character-set=utf8mb4 anysio_hub > anysio_hub-before-docker.sql
```

If the hub already ran on Docker before this change (MySQL 8.4), save its data **before** step 7,
from `C:\xampp\htdocs\dashboard\AnysioHub` in Command Prompt:

```bat
docker compose exec -T mysql mysqldump -u root --single-transaction anysio_hub > ..\db-backups-20261213\anysio_hub-docker-mysql.sql
docker compose down
```

The old hub volume (`hub-mysql`) is left untouched; the new one is `hub-db`.

### 3. Stop XAMPP

Open the **XAMPP Control Panel** and click **Stop** for **Apache** and **MySQL**. If either is
installed as a Windows service (green tick under **Service**), untick it so it does not start
again with Windows. Docker needs ports 80, 443 and 3306.

### 4. Make the HTTPS certificates (mkcert)

Your mkcert is `C:\tools\mkcert.exe.exe` and its local CA is already trusted. In **PowerShell**:

```powershell
cd C:\xampp\htdocs\dashboard\Anysio
& 'C:\tools\mkcert.exe.exe' -cert-file docker\certs\anysio-pms.local.pem -key-file docker\certs\anysio-pms.local-key.pem anysio-pms.local localhost 127.0.0.1
Copy-Item "$(& 'C:\tools\mkcert.exe.exe' -CAROOT)\rootCA.pem" docker\certs\mkcert-rootCA.crt

cd C:\xampp\htdocs\dashboard\AnysioHub
# Only if docker\certs\anysio-hub.local.pem is not there yet:
& 'C:\tools\mkcert.exe.exe' -cert-file docker\certs\anysio-hub.local.pem -key-file docker\certs\anysio-hub.local-key.pem anysio-hub.local
Copy-Item "$(& 'C:\tools\mkcert.exe.exe' -CAROOT)\rootCA.pem" docker\certs\mkcert-rootCA.crt
```

The certificates are git-ignored. Never copy `rootCA-key.pem` anywhere.

### 5. Hosts file

Open **Notepad as Administrator**, open `C:\Windows\System32\drivers\etc\hosts` and add:

```
127.0.0.1 anysio-pms.local
127.0.0.1 anysio-hub.local
```

You can put `#` in front of the old `anysio.local` line.

### 6. Update your `.env` files yourself

Docker already sets `DB_HOST=mysql`, the mail settings (Mailpit) and, for the hub,
`PMS_DB_HOST` inside the containers, so leave `DB_HOST=127.0.0.1` as it is. That way the same
`.env` still works if you go back to XAMPP. Change only:

`Anysio\.env`

```dotenv
APP_URL=https://anysio-pms.local
PASSKEY_ORIGIN=https://anysio-pms.local
PASSKEY_RP_ID=anysio-pms.local
# only if you use the hub sign-in (AUTH_DRIVER=hub):
HUB_URL=https://anysio-hub.local

# optional, these are the defaults
PHP_VERSION=8.4
PMS_DB_IMAGE=mariadb:10.11
PMS_BIND_IP=127.0.0.1
```

`AnysioHub\.env`

```dotenv
HUB_PMS_URL=https://anysio-pms.local
PMS_DB_DATABASE=anysio_db
```

If you already connected PMS to the hub, run this on the hub once it is running (step 9) so the
sign-in return address uses the new name, then copy the printed `HUB_*` lines into `Anysio\.env`:

```bat
docker compose exec app php artisan hub:product-client pms --url=https://anysio-pms.local
```

Note: Docker Compose also reads `.env`. A value that contains `$` must be in single quotes, for
example `MAIL_PASSWORD='abc$123'`.

### 7. Start PMS

In **Command Prompt** or PowerShell:

```bat
docker network create anysio-dev
cd C:\xampp\htdocs\dashboard\Anysio
docker compose up -d --build
docker compose ps
```

`docker network create` is needed only once per computer. The first build takes a few minutes.

### 8. Load your data into the Docker database

The empty `anysio_db` database is created on first start. Import the backup from step 2,
in **Command Prompt** (PowerShell does not support `<`):

```bat
cd C:\xampp\htdocs\dashboard\Anysio
docker compose exec -T mysql mariadb -u root anysio_db < ..\db-backups-20261213\anysio_db-before-docker.sql
```

Or use phpMyAdmin at http://localhost:8080 > **Anysio PMS** > `anysio_db` > **Import** (up to 512 MB).

Then:

```bat
docker compose exec app composer install
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan migrate:status
```

`composer install` fills the `pms-vendor` volume: inside Docker, `vendor/` is kept there, not in the
Windows folder, so pages load in about a second instead of 20-30 s. Run it again after every
change to `composer.json` or `composer.lock` (for example after `git pull`). The `vendor` folder in
Windows is not used by Docker; keep it only if XAMPP or your editor needs it.

Run `docker compose exec app php artisan migrate` only if `migrate:status` shows **Pending**
migrations you expect.

Open https://anysio-pms.local and sign in. Passkeys, installed phone apps and push notifications
belong to the old address (`anysio.local`) and must be added again on the new one.

### 9. Start the hub

```bat
cd C:\xampp\htdocs\dashboard\AnysioHub
docker compose up -d --build
docker compose exec -T mysql mariadb -u root anysio_hub < ..\db-backups-20261213\anysio_hub-before-docker.sql
docker compose exec app composer install
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan migrate:status
```

Use whichever hub backup you made in step 2. With no backup, run
`docker compose exec app php artisan migrate --seed` instead of the import line.
Open https://anysio-hub.local. PMS must be running, because its `edge` container answers on
port 443. Without PMS, the hub is still at https://anysio-hub.local:8443.

### 10. Frontend (Vite)

Keep running npm on Windows exactly as before, in the project folder:

```bat
npm run build      (or npm run dev while you change CSS/JS)
```

If CSS is missing, delete `public\hot` (left behind by a stopped `npm run dev`).

---

## Every day

Run these in the project folder (`Anysio` or `AnysioHub`).

| Task | Command |
|---|---|
| Start | `docker compose up -d` (Docker Desktop must be open) |
| Stop | `docker compose stop` |
| Artisan | `docker compose exec -u www-data app php artisan ...` |
| Composer | `docker compose exec app composer ...` |
| Tests | `docker compose exec -u www-data app php artisan test` |
| Shell inside PHP | `docker compose exec app bash` |
| Logs | `docker compose logs -f app` (Laravel log: `storage\logs\laravel.log`) |
| Background jobs and scheduler (PMS) | `docker compose --profile workers up -d` |
| Stop jobs and scheduler (PMS) | `docker compose --profile workers stop queue scheduler` |
| After changing `PHP_VERSION` or the Docker files | `docker compose up -d --build` |
| npm | on Windows, as before |

Start order: PMS first, then the hub.

**Run artisan and tests as `www-data`** (`-u www-data`, as above). Apache runs PHP as `www-data`, but
`docker compose exec` runs as `root`. Folders that a root command creates in `storage/` (for example the
file cache) cannot be written by the website afterwards: pages and the hub webhook then fail with
"Failed to open stream", and add-ons switched on in the hub (such as Smart Scan) never reach PMS. The
`app` container gives `storage/` and `bootstrap/cache` back to `www-data` each time it starts
(`docker/app/entrypoint.sh`), and the `queue` and `scheduler` containers already run as `www-data`. If it
happens anyway, run `docker compose restart app`. Composer stays as root, because it writes the `vendor` volume.

**Never run `docker compose down -v`**: `-v` deletes the database volume. `docker compose down`
without `-v` is safe.

The SQL you run yourself goes in phpMyAdmin (http://localhost:8080) or
`docker compose exec mysql mariadb -u root anysio_db`.

## Phone on the same Wi-Fi

Set `PMS_BIND_IP=0.0.0.0` in `Anysio\.env`, run `docker compose up -d`, then follow
"Phone access on Docker" in [docs/local-development.md](../local-development.md).
Keep `127.0.0.1` when you do not need the phone, so only your laptop can open the site.

## Going back to XAMPP

1. `docker compose stop` in `AnysioHub`, then in `Anysio`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Your `.env` still says `DB_HOST=127.0.0.1`, so PMS uses the XAMPP database again. It does not
   contain changes you made on Docker: export from http://localhost:8080 and import in XAMPP's
   phpMyAdmin if you need them.
4. XAMPP Apache still answers `anysio.local`. To use `anysio-pms.local` there too, run
   `.\scripts\setup-local-mdns.ps1` (without `-Docker`) as Administrator; or set the three
   `APP_URL`/`PASSKEY_*` lines back to `anysio.local`.

To return to Docker: stop XAMPP Apache and MySQL, then `docker compose up -d`.

## Troubleshooting

- **"port is already allocated" / "address already in use"**: XAMPP or another program uses
  80, 443 or 3306. Stop XAMPP. Find others with `netstat -ano | findstr ":443 :80 :3306"`, then
  look up the PID in Task Manager > Details. You can also move the database port with
  `PMS_DB_FORWARD_PORT=3308` in `.env`.
- **"network anysio-dev declared as external, but could not be found"**: run
  `docker network create anysio-dev` once.
- **Certificate warning in the browser**: run `& 'C:\tools\mkcert.exe.exe' -install`, make the
  certificates again (step 4), then `docker compose restart app`.
- **Build fails on `mkcert-rootCA.crt`**: step 4 was skipped; the file must exist in `docker\certs`.
- **Pages slower than XAMPP**: Docker reads files from the Windows drive through WSL 2, which adds
  time to each request. That is why `vendor/` lives in the `pms-vendor` volume and OPcache checks
  for changed PHP files at most every 2 seconds (`docker/app/php.ini`).
- **Class not found after `git pull`**: a package was added; run `docker compose exec app composer install`.
- **Still slow**: check that `docker compose exec app ls vendor` lists packages. If it is still slow, the fastest option is keeping the projects inside WSL
  (`\\wsl.localhost\Ubuntu\home\<you>\...`); ask before moving them, because the local-copy path
  used for Claude changes would change too.
- **Emails don't arrive**: they all go to Mailpit on purpose (http://localhost:8025).
- **Hub shows "bad gateway" or the connection closes**: start the hub (`docker compose up -d` in
  `AnysioHub`).

## What the live server needs

Nothing. Keep deploying as now. The only rule: when the server's PHP or MariaDB version changes,
change `PHP_VERSION` / `PMS_DB_IMAGE` / `HUB_DB_IMAGE` to match, so code that works on your
laptop also works on the server.

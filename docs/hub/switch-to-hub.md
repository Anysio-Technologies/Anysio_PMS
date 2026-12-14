# Switching Anysio PMS to the Anysio hub

PMS works exactly as before while `AUTH_DRIVER=local` (the default). These steps turn on the hub.
Switch back at any time by setting `AUTH_DRIVER=local` and running `php artisan optimize:clear`.

## 1. PMS database
Run the new migration (adds `users.hub_user_id`, nullable, unique):

    php artisan migrate

## 2. Set up the hub and copy the data
Follow the hub's README (repository `anysio-hub`): install it, create the `pms` product client,
then run `php artisan hub:import-pms --dry-run` and `php artisan hub:import-pms` on the hub.
The import keeps the same ids and password hashes, and fills `users.hub_user_id` in PMS.

## 3. PMS .env

    AUTH_DRIVER=hub
    HUB_URL=https://anysio.com          # the hub address (local Docker: https://anysio-hub.local)
    HUB_CLIENT_ID=...                   # printed by hub:product-client
    HUB_CLIENT_SECRET=...
    HUB_WEBHOOK_SECRET=...

Then `php artisan optimize:clear` (the route cache depends on AUTH_DRIVER).

## 4. Check
- `/login` sends you to the hub; after signing in you come back to `/dashboard`.
- Change your name in the hub; it shows in PMS within a few seconds (the hub queue worker must run).

## What stays in PMS
Company logo, bank details, old subscription payment history, and everything about properties,
tenants, owners, leases, invoices and maintenance. Passkeys must be re-added on the hub.

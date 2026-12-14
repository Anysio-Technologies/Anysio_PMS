# What's New text for the day PMS switches to the Anysio hub

Nothing here is visible while `AUTH_DRIVER=local` (the default), so these entries are NOT in
`docs/whats-new/update-N.md` yet. On the update where `AUTH_DRIVER=hub` is turned on for the
server, copy the entries below into that update file, renumber them, and add the before and after
pictures (take "before" with AUTH_DRIVER=local and "after" with AUTH_DRIVER=hub on https://anysio-pms.local).

### 1. Sign in with your Anysio account
- **Category:** Login & Account
- **Type:** New
- **Page or module:** Log in
- **Show to:** Management User, Tenant, Owner
- **Details:** **Log in** now takes you to the Anysio sign-in page and back. Use the same email and password as before. One Anysio account works for every Anysio product. **Register**, **Forgot password** and passkeys are on the Anysio sign-in page. Passkeys you added before need to be added again in your Anysio account. **Log Out** signs you out of your Anysio account on this device too.
- **Before picture:** images/update-N/hub-login-before.png
- **After picture:** images/update-N/hub-login-after.png

### 2. Name, email and password move to your Anysio account
- **Category:** Login & Account
- **Type:** Design change
- **Page or module:** Profile, Settings → System
- **Show to:** Management User, Tenant, Owner
- **Details:** **Profile** and **Settings → System** now show an **Anysio account** card with an **Open my Anysio account** button instead of the name, email, password, passkey and delete account forms. Changes made in your Anysio account show in PMS automatically. Your bank account details stay in **Profile**.
- **Before picture:** images/update-N/hub-profile-before.png
- **After picture:** images/update-N/hub-profile-after.png

### 3. Subscription billing in your Anysio account
- **Category:** Subscription
- **Type:** Improved
- **Page or module:** Subscription notice (top of every page)
- **Show to:** Management User
- **Details:** Renewal invoices and payment proof are now handled in **Billing** in your Anysio account. When payment is needed, the notice at the top of every page links there. Once your payment is approved, PMS updates by itself.
- **Before picture:** images/update-N/hub-billing-banner-before.png
- **After picture:** images/update-N/hub-billing-banner-after.png

### 4. New staff set their own password
- **Category:** Staff & Roles
- **Type:** Improved
- **Page or module:** Staff → Add New Staff
- **Show to:** Management User
- **Details:** **Add New Staff** no longer asks for a password. The staff member gets an email to set their own Anysio password. If they already have an Anysio account with that email, they are told they can now sign in.
- **Before picture:** images/update-N/hub-staff-form-before.png
- **After picture:** images/update-N/hub-staff-form-after.png

### 5. Invite tenants and owners to log in
- **Category:** Tenant
- **Type:** New
- **Page or module:** Tenant details, Owner details
- **Show to:** Management User
- **Details:** A new **Invite to log in** button next to **Edit** on a tenant's or owner's page emails them a link to set their Anysio password. If they lose it, click **Resend login invite**. The button is greyed out until the person has a real email address.
- **Before picture:** images/update-N/hub-invite-before.png
- **After picture:** images/update-N/hub-invite-after.png

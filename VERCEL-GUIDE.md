# Jessie Cane school demo

The [Vercel preview](https://jessie-cane-juicebar.vercel.app/) shows the menu and explains the three portals. Serv00 will run PHP and MySQL. Use fictional order details and test payments only.

## 1. Get your hosting account

1. [Register at Serv00](https://www.serv00.com/register-account/) and check your email for approval and login instructions.
2. Sign in to the [DevilWEB panel](https://docs.serv00.com/DevilWEB/) from the activation email. Open **WWW websites**. Find your assigned domain or add a PHP website. Use PHP 8.3 with sessions, mysqli, PDO MySQL, mbstring and cURL.
3. Test HTTPS. If needed, open **SSL → WWW websites → Manage → Add certificate → Generate Let's Encrypt certificate**. [Serv00 SSL instructions](https://docs.serv00.com/SSL/)

## 2. Import the database

1. Click **MySQL → Add database**. Name it **jessie**. Create a database user, choose a password and grant access to this database. Keep external access off.
2. Save the full database name, database username, password and MySQL hostname privately. For instance, server s3.serv00.com uses mysql3.serv00.com. [Serv00 MySQL instructions](https://docs.serv00.com/MySQL/)
3. Open [phpMyAdmin](https://pma.serv00.com/). Use your database login. Click the new **empty** database on the left.
4. Click **Import → Choose File** and select **Serv00-upload/import.sql** on your PC. Click **Import** once. Check that the products table has 12 rows. Never use the reset schema on an existing database.

## 3. Upload the prepared files

Use the **Serv00-upload** folder on your computer or extract **jessie-serv00.zip** once. In WinSCP, choose **SFTP** and enter the SSH server and login from your activation email. [Serv00 file transfer guide](https://docs.serv00.com/SFTP/)

1. Open **domains → your website domain** on the server. Back up any existing site first.
2. Place **gate.php** and **private.php** beside **public_html**. Keep any existing configured private.php and add only the missing fields.
3. Open **public_html** on both sides. Copy everything inside the local folder into the remote folder. Avoid a second nested public_html. If the host's default welcome page remains, move its default index.html outside the website folder.
4. Keep the ZIP, SQL file, staff login list and setup notes on your PC.

```text
domains/YOUR-DOMAIN/
  private.php
  gate.php
  public_html/
    index.php
    public/
    api/
    assets/
    ...other supplied web files
```

## 4. Edit the server's private.php

Keep the PHP quotes and commas. Never paste passwords or keys into chat, GitHub or screenshots.

| Field | Value |
| --- | --- |
| host, name, user, password | Your database hostname, full database name, database username and password |
| port | Keep 3306 unless the host specifies otherwise |
| demo_code | A new private passphrase for approved testers, different from account passwords |
| PUBLIC_URL | Keep https://jessie-cane-juicebar.vercel.app without a trailing slash |
| GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET | Values from your Google web application client |
| PAYMONGO_SECRET_KEY | Your PayMongo test secret key starting with sk_test_ |
| PAYMONGO_METHODS | Enabled test methods, for example card,gcash or card |
| PAYMONGO_WEBHOOK_SECRET | Leave blank until step 7. Checkout stays disabled until this is filled |

Open the Serv00 website at **/public/index.php** over HTTPS. Enter your demo code. Test email login, the menu and both staff portals. Keep the local **serv00-staff.txt** private. Use separate browser profiles for the customer, cashier and admin. Get the cashier's six-digit code from the admin security panel.

## 5. Connect the existing Vercel project

Send Codex only the working public HTTPS website address, keeping all credentials private. Codex can handle this step. If connecting manually, open PowerShell inside the **jessie-cane** folder and replace YOUR-DOMAIN with the actual website hostname.

```powershell
node tools/connect-host.mjs https://YOUR-DOMAIN
```

Stop if the check fails. It checks the menu, demo screen and webhook route before changing vercel.json. After it passes, review the new destination and publish the configuration.

```powershell
git diff -- vercel.json
git add -- vercel.json
git commit -m "Connect school demo to PHP hosting"
git push origin main
```

Wait for **Ready** in Vercel. Open the existing Vercel address in a private window and check for the demo screen. Sign in and refresh. Future PHP changes need uploading to Serv00. To revert to the static preview, run `node tools/connect-host.mjs --static` and publish vercel.json again. [Vercel external rewrites](https://vercel.com/docs/rewrites)

## 6. Google sign-in

Open [Google Auth Platform clients](https://console.cloud.google.com/auth/clients). Select the existing **Web application** client. Under **Authorized redirect URIs**, add and save this exact address.

```text
https://jessie-cane-juicebar.vercel.app/api/api/auth/google-callback.php
```

Add approved test users under **Audience** if needed. Start on Vercel and choose **Customer → Login → Continue with Google**. Use a dedicated Google test identity. Google shares the account name and email. Existing password-only and staff accounts cannot be linked automatically. [Google OAuth instructions](https://developers.google.com/identity/protocols/oauth2/web-server)

## 7. PayMongo test checkout

In the [PayMongo dashboard](https://dashboard.paymongo.com/), select **Test mode → Developer Tools → Webhooks**. Add an endpoint for **checkout_session.payment.paid** using this address.

```text
https://jessie-cane-juicebar.vercel.app/api/api/payments/paymongo-webhook.php
```

Save the endpoint's test signing secret in **PAYMONGO_WEBHOOK_SECRET** in the server's private.php. This is separate from the API key. [Hosted checkout](https://docs.paymongo.com/docs/payment-channels-hosted-checkout-quick-start) · [Webhook setup](https://docs.paymongo.com/docs/developer-tools-webhook-setup-management)

Place a sample order on Vercel. Open the checkout link or scan the QR with a camera. Only use PayMongo test data. Never use a real card or wallet. Check that webhook delivery returns 200 and that the same order appears paid in customer history, the selected branch and admin. Check that the other branch cannot see it. Cancel a second checkout and confirm it remains unpaid.

During the presentation, explain that orders and sales reports persist in the shared demo database. No drinks will be prepared or delivered. Keep the demo restricted to trusted testers.

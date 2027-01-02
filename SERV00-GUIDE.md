# Jessie Cane | Serv00 portfolio setup

Use the prepared Serv00-upload folder or extract jessie-serv00.zip once. No Vercel or GitHub setup is required. YOUR-DOMAIN below means the website hostname shown in your Serv00 panel.

## 1. Register

Open https://www.serv00.com/register-account/ and choose a username. Use an email you can access. Complete the verification question, review the terms and submit. Check your inbox and spam folder for approval. Keep the activation email private.

## 2. Find the website

Sign in using the DevilWEB panel link from your activation email. Under WWW websites, find your website or add a PHP site. Use PHP 8.3 with sessions, mysqli, PDO MySQL, mbstring and cURL. Copy the website hostname, not the panel or SSH server name.

Check https://YOUR-DOMAIN in a browser. If a certificate is missing, use SSL → WWW websites → Manage → Add certificate → Generate Let's Encrypt certificate. Wait for HTTPS to work before entering any login information. Enable HTTPS redirects if available.

## 3. Create an empty MySQL database

Open MySQL → Add database. Name it jessie and create a database user with a unique password. Grant the user access to this database only. Keep remote database access off. Save the complete database and user names including prefixes. For example, server s3.serv00.com uses mysql3.serv00.com.

Open https://pma.serv00.com/ and sign in with the database user. Select the new empty database on the left. Click Import → Choose file → import.sql → Import. Import once. The products table should contain 12 rows.

## 4. Upload with WinSCP

Choose SFTP in WinSCP and enter the SSH server and login from the activation email. Open domains/YOUR-DOMAIN on the remote side. Back up any existing website first.

Copy gate.php and private.php beside public_html. Open public_html on both sides and copy its contents. The result should be

    domains/YOUR-DOMAIN/
        gate.php
        private.php
        public_html/
            index.php
            assets/
            public/
            api/
            ...all remaining supplied web files

Keep the ZIP, SQL, staff login file and notes on your PC. Never put private.php inside public_html. If a default welcome page remains, move the host's default index.html outside public_html.

## 5. Configure the server

Edit remote private.php in WinSCP. Replace the values between single quotes, keeping commas and quotes. Escape single quotes and backslashes inside values. Never share secrets in screenshots, messages or Git.

- host, name, user and password hold the MySQL details from step 3. Keep port 3306 unless instructed otherwise.
- demo_code is a new private passphrase for approved reviewers. Do not reuse your passwords.
- PUBLIC_URL must be https://YOUR-DOMAIN with your actual hostname and no trailing slash.
- Leave integration fields empty until the next steps.

Save. Open the website root for the public portfolio, then Open demo for the code screen. Test registration with fictional data. In separate browser profiles sign in as admin and cashier with the private credentials in %LOCALAPPDATA%\JessieCane\serv00-staff.txt. Get the cashier code from the admin security panel.

## 6. Google sign-in

Open https://console.cloud.google.com/auth/clients and select your Web application client. Add the following exact Authorized redirect URI after replacing YOUR-DOMAIN.

    https://YOUR-DOMAIN/api/api/auth/google-callback.php

Save. Under Audience, add approved test users if needed. Copy the client ID and secret into GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in remote private.php. Try Customer → Login → Continue with Google. Use a dedicated test identity with an email different from existing password and staff accounts. Google shares the name and email. Confirm you return to the same site and can open your profile.

## 7. PayMongo test checkout

Open https://dashboard.paymongo.com/ and switch to Test mode. Under Developer Tools → Webhooks add an endpoint for checkout_session.payment.paid using your actual hostname.

    https://YOUR-DOMAIN/api/api/payments/paymongo-webhook.php

In remote private.php set PAYMONGO_SECRET_KEY to the test API secret starting with sk_test_ and PAYMONGO_WEBHOOK_SECRET to the separate test endpoint signing secret. Set PAYMONGO_METHODS to enabled methods, for example card or card,gcash. Save. Never use live keys, real cards or real wallets.

## 8. Verify and share

On a phone using mobile data, open the site and submit a fictional order using PayMongo test data. Check for a successful webhook delivery and a paid status in customer history. Verify the order number in admin and the selected branch only. Cancel another test checkout and confirm it remains unpaid. Repeat for the other branch. Test walk-in orders, stock changes, inquiries and reports before presenting.

Share https://YOUR-DOMAIN/ in your portfolio. Public visitors can read about the project and browse the sample menu. Share the demo code privately with trusted reviewers. Keep staff credentials to yourself and demonstrate the dashboards by screen sharing. Demo data persists. Back up MySQL before updates and preserve the server's configured private.php.

For future updates, upload changed files by SFTP. Do not reimport the database or overwrite credentials.

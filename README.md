# Jessie Cane Juicebar

PHP 8.3, MySQL 8.4, HTML, CSS and JavaScript. Use this folder as the Git repository root. Keep credentials and database exports outside it.

## Existing Windows setup

Run .\Start-Jessie.ps1 from PowerShell. It uses the portable PHP and MySQL installation in the current Windows user's LocalAppData directory, database jessie_clean and http://127.0.0.1:8081/. It expects that machine's existing app.txt database password file. It does not install software or import SQL. The local staff logins are stored separately in %LOCALAPPDATA%\JessieCane\clean-staff.txt. Keep them private, transfer them to a password manager and remove the plaintext copy once saved.

## New installation with Docker Compose

1. Copy .env.example to .env. Set DB_PASS and MYSQL_ROOT_PASSWORD to distinct, long random passwords. Do not commit .env.
2. Run `docker compose up -d --build`. Open http://127.0.0.1:8082/. MySQL imports database/schema.sql only when the volume is empty. The schema drops existing tables. Never import it into a populated database.
3. Create staff using the commands below, replacing the example addresses. Each command prints a generated password once. Save it privately. Create only one cashier per branch. The administrator receives cashier sign-in codes.

```sh
docker compose exec app php tools/create-staff.php admin manager@example.test
docker compose exec app php tools/create-staff.php fairview fairview@example.test
docker compose exec app php tools/create-staff.php sjdm sjdm@example.test
```

Without Docker, set DB_HOST, DB_PORT, DB_USER, DB_PASS and DB_NAME in the PHP process environment. Use mysqli and pdo_mysql. Import database/schema.sql into an empty MySQL instance, then run the same PHP commands without the docker compose exec app prefix. Start development with `php -S 127.0.0.1:8081 router.php`. PHP does not read .env automatically.

## Project layout

- public contains customer, cashier and admin pages.
- assets contains shared CSS, JavaScript, fonts and drink photos.
- api contains PHP endpoints, configuration and helpers.
- database contains the schema, two branches and 12 drinks. No user logins are seeded.
- docker contains the Apache configuration and image definition.
- tools contains the command-line staff provisioning script.
- vercel-proxy contains only routing for an external PHP host. See [VERCEL-GUIDE.md](VERCEL-GUIDE.md).

## Before publishing

Use a private repository. Review staged files and ensure your Git author email is appropriate for GitHub. Rotate previously embedded provider credentials. Configure Google, Xendit and PayMongo with server environment variables listed in .env.example. Never put secret values in JavaScript. External services are unconfigured by default. PayMongo event processing is disabled pending signature verification. Review authorization and test sandbox transactions before enabling production orders. Use HTTPS and keep private configuration, SQL and Git metadata outside web access. Never serve the repository with a static file server.

## Smoke checks

Open /public/index.php and /public/customer/drinks.php. Confirm /api/api/products/get-all.php returns JSON with 12 initial drinks. Check customer registration, admin sign-in and cashier approval for each branch. Verify that /database/schema.sql is inaccessible.

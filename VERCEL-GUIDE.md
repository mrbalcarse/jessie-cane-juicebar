# Jessie Cane on Vercel

## 1. Understand the two deployments

Your browser visits Vercel. The included vercel-proxy/vercel.json redirects the home page to /public/index.php and forwards requests to your PHP website over HTTPS. That website runs PHP and talks to MySQL. You can also use the PHP website directly. The local address 127.0.0.1 is only available on your PC.

## 2. Set up a staging website

1. Choose PHP 8.3 hosting with MySQL 8, HTTPS, PHP sessions, mysqli, pdo_mysql, curl and mbstring. The app uses PHP for both its pages and its API. Keep the PHP origin at the root of its own domain.
2. Use the jessie-cane directory as the application folder. Preserve public/, assets/, api/, api-config.js and the required PHP includes at their original relative paths. Configure the host to serve only the intended pages, assets and endpoints. The Apache example is in docker/php/site.conf in this repository. Have the host apply equivalent access rules before publishing. Keep setup scripts, credentials, SQL, Git files, backups, logs and documentation outside the web-accessible paths. Never upload the project ZIP to a web directory.
3. Create an empty MySQL database. Use your host's import tool or MySQL CLI to import database/schema.sql. It drops tables. Never use it on a populated database. If the provider assigns a different name, remove CREATE DATABASE and USE from a copy and select the empty database before importing. Trigger support is needed.
4. Configure DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS on the PHP host. Use the host's database credentials. The local launcher and its passwords stay on your computer.
5. Create private staff accounts as described in README.md. Set integration environment variables on the PHP host. PayMongo webhook processing is disabled until signature validation is implemented. Rotate exposed keys. Verify permissions on staff endpoints. Set Cache-Control to private, no-store on personal pages and API responses. Use test payments until verification is complete.
6. Open your origin's /public/index.php and /api/api/products/get-all.php. Expect the homepage and JSON with 12 seeded products. Fix any errors here before connecting Vercel.

## 3. Connect Vercel

Replace juice.example.com in vercel-proxy/vercel.json with the PHP host's actual HTTPS hostname. Keep /:path* intact. Never use the Vercel hostname as the destination, which would create a loop.

Run in PowerShell from the jessie-cane repository root with Node.js installed.

    cd .\vercel-proxy
    npx vercel login
    npx vercel

Create a new project for the current folder. Choose Other if prompted for a framework. No build command is needed. Do not deploy the entire workspace. No database credentials belong in this Vercel project.

Open the preview link. Verify the menu, both branches, cart, staff login, session persistence across reloads, logout and a sandbox order. Check that redirects stay on the intended hostname. If OAuth or payment links point to the origin, configure the PHP app to use a fixed public HTTPS base URL in api/config.php and api/api/payments/paymongo-create.php and register matching callback URLs with the providers. Verify payment notifications on the server before going live.

After the preview passes, run from vercel-proxy

    npx vercel --prod

Deploy future PHP, CSS and JavaScript changes to the PHP host. Redeploy the Vercel project when its routing changes.

[Runtime documentation](https://vercel.com/docs/functions/runtimes) · [External rewrites](https://vercel.com/docs/routing/rewrites) · [CLI](https://vercel.com/docs/cli/deploy)

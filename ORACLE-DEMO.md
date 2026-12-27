# Oracle Cloud school demo

Use an Always Free eligible Ubuntu VM in your home region with Docker Engine and Compose v2. Allow inbound TCP 80 and 443 in both the Oracle network and the OS firewall. Restrict SSH to your own IP. Keep MySQL private. Point a separate DNS hostname at the VM public IP for HTTPS. Do not point the Vercel domain at the VM.

Extract the release into a private directory. Run these commands from that directory on the VM, replacing the origin hostname with the DNS name you control. Keep .env private. These commands create secrets only on the VM.

```sh
umask 077
test ! -e .env && (
  echo 'PHP_HOST=replace-with-your-origin-hostname'
  echo 'PUBLIC_HOST=jessie-cane-juicebar.vercel.app'
  echo "DB_PASS=$(openssl rand -hex 24)"
  echo "MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)"
  echo "DEMO_CODE=$(openssl rand -hex 16)"
) > .env
nano .env
dc() { sudo docker compose -f docker-compose.yml -f compose.oracle.yml "$@"; }
dc up -d --build
dc ps
```

Wait for MySQL initialization. Use the three create-staff commands in README.md, replacing docker compose with dc. Save the generated logins privately. Keep the database volume when updating. Never import the seed schema into an existing database.

Visit https://YOUR-ORIGIN/public/index.php. Use the DEMO_CODE from .env. Use fictional data only. Check registration, login, a test order, cashier approval and both dashboards. Never use real payments. The demo gate is an additional layer, not a substitute for application authorization.

After testing, from the local Git repository run:

```sh
node tools/connect-host.mjs https://YOUR-ORIGIN
git add vercel.json
git commit -m "Connect Vercel to the PHP demo"
git push origin main
```

Verify the Vercel domain in a fresh browser. To restore the storefront, run node tools/connect-host.mjs --static and commit and push vercel.json again. The VM stays online until separately stopped.

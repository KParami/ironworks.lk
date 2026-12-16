# Deploying IRONWORKS.LK on a VPS (IW-127, ADD-130)

Chosen by the owner on 2026-12-17 ("එහෙනම් vps එකකට යමු") because the shared host's PostgreSQL is 9.6 without the
needed extensions and its outgoing firewall allows IP addresses only (ADD-128). **Buying the VPS, its backups and any
DNS change are owner actions. Claude never logs in to the server and never sees passwords or keys.**

## 1. Buy the VPS (owner)
- **Ubuntu 24.04 LTS**, at least **2 GB RAM**, 1–2 vCPU, 40 GB+ disk. Region: India (Mumbai/Bangalore) or Singapore —
  closest to Sri Lanka. Customer data will be stored outside Sri Lanka: check with the lawyer (PDPA).
- Turn on the provider's **automatic backups/snapshots** (small extra cost) — our own backups stay on the same server.
- Make an SSH key on Windows (once): `ssh-keygen -t ed25519` (press Enter for the default file, set a passphrase).
  Paste the content of `C:\Users\<you>\.ssh\id_ed25519.pub` (the **.pub** file only) into the provider's "SSH key" box.
- Note the server's **IPv4 address**.

## 2. DNS (owner, Exclusive Hosting panel → DNS records of ironworks.lk)
A records → the VPS IPv4: `staging` and `admin-staging` (later `@`, `www`, `admin` for production).
Email (`no-reply@ironworks.lk`) and other sites stay on Exclusive Hosting. Check: `nslookup staging.ironworks.lk`.

## 3. Prepare the server (once)
```
scp tools\deploy\vps\provision.sh root@<IP>:/root/
ssh root@<IP>
IW_DOMAINS="staging.ironworks.lk admin-staging.ironworks.lk" bash /root/provision.sh
```
Prints 9 steps. At the end password logins are off; your key still works. Check: `ufw status` shows 22, 80, 443 only.

## 4. Install the app (as the app user)
```
scp tools\deploy\server\*.sh ironworks@<IP>:deploy/
scp dist\ironworks-main-<commit>.zip ironworks@<IP>:uploads/
ssh ironworks@<IP>
bash ~/deploy/setup.sh
```
Make `~/apps/ironworks/shared/.env` from `backend/.env.production.example` **on the server** (`nano`), with:
`APP_ENV=staging`, `APP_URL=https://staging.ironworks.lk`, `IRONWORKS_ADMIN_HOST=admin-staging.ironworks.lk`, the five
database lines from `cat ~/secrets/db.txt`, `DB_SSLMODE=prefer` (local database), `APP_KEY` / `IRONWORKS_LOOKUP_KEY`
as in DEPLOY_EXCLUSIVE_HOSTING §3, email and Notify.lk lines. `IRONWORKS_TEST_OTP` stays empty. Then:
```
chmod 600 ~/apps/ironworks/shared/.env
bash ~/deploy/deploy.sh ~/uploads/ironworks-main-<commit>.zip <SHA-256>
```

## 5. HTTPS and the queue (as root)
```
certbot --nginx --redirect -m <your email> --agree-tos -d staging.ironworks.lk -d admin-staging.ironworks.lk
supervisorctl start ironworks-queue && supervisorctl status
```
Certificates renew by themselves (`systemctl list-timers | grep certbot`).

## 6. Checks
`php artisan ironworks:preflight` (as ironworks, in `~/apps/ironworks/current`) → no FAIL; then the smoke checks in
DEPLOY_EXCLUSIVE_HOSTING §6. Updates, rollback and restore are the same scripts as there (§4, §7, §8).

## Not tested yet
The script was checked for syntax only: Claude's workspace has no network to install packages. The first run on the
new VPS is the test — send Claude the output (never the passwords).

# Ready-to-send messages for the owner (IW-123)
Copy, paste, send from your own account. No passwords or keys are in these texts — never add them.

## 1. Exclusive Hosting — support ticket (staging + production)
Subject: Technical requirements for a Laravel 13 + PostgreSQL application (Multi-Exclusive) — ironworks.lk

Hello,
We plan to install a Laravel 13 (PHP) application with PostgreSQL on our Multi-Exclusive plan for ironworks.lk,
first on a staging subdomain. Before we start, please confirm in writing:
1. Available PHP versions for web and command line. Is PHP 8.4 available, and can web and CLI use the same version?
   Are these PHP extensions enabled: pdo_pgsql, mbstring, intl, gd or imagick, fileinfo, openssl, curl, zip, bcmath, sodium?
2. PostgreSQL major version. Can you enable the extensions btree_gist, pgcrypto, citext and pg_trgm on our database?
   Maximum connections per database?
3. SSH access: what does the SSH add-on cost per month/year, and does it include Composer 2 and php from the command line?
   Are pg_dump and pg_restore available over SSH?
4. Cron: can a job run every 1 minute? Maximum run time per job?
5. Supervisor: can our one Supervisor process run "php artisan queue:work"? Memory limit and restart policy?
6. CPU, RAM, process, inode and I/O limits for the plan.
7. Outbound HTTPS to third-party APIs: app.notify.lk (SMS) and fcm.googleapis.com / oauth2.googleapis.com
   (Firebase push). Any firewall restrictions?
8. Can the web folder of a subdomain point to (or be a symbolic link to) a "public" folder outside the web root,
   so that application files stay outside the web root?
9. Free Let's Encrypt SSL with auto-renewal for ironworks.lk, www, admin, staging and admin-staging subdomains?
10. Backups: how long are they kept, can we restore one database ourselves, and in which country is the data centre?
11. Upload limits (upload_max_filesize, post_max_size) and max_execution_time — can we set them per site (we need 20 MB)?
12. Is ClamAV or another malware scanner available from PHP or the command line?
Thank you.

## 2. Notify.lk — sender ID request (from your Notify.lk account → Sender IDs, or their support)
Hello, please approve the sender ID "IRONWORKS" for our account. It will send one-time sign-in codes and service
notices for our marketplace ironworks.lk (Sri Lanka). No promotional messages. Thank you.
(If "IRONWORKS" is not allowed, ask which name they accept, e.g. "IRONWORKSLK".)

## 3. After you get the answers
Send Claude only the answers (versions, yes/no, limits, price). Never send passwords, API keys or the .env file.

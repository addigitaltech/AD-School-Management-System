# Keeping the website secure

## Sign-in protection with Cloudflare Turnstile (free)
Turnstile is a friendly "I am not a robot" check. When switched on it appears on the **admin sign-in, staff, parent and student sign-in, Forgot password and the Check Result page**. Each form names itself to Cloudflare (`admin_login`, `portal_login`, `student_login`, `password_reset`, `check_result`), and the server accepts a token only if Cloudflare says it was earned on *that* form and on *this* website, so a token cannot be reused elsewhere.

**You need both keys.** The *site key* is public and goes in the page. The *secret key* is private: it lets the server ask Cloudflare whether a token is genuine. Never paste the secret into chat, email, the code or GitHub.

1. In Cloudflare open **Turnstile**, choose your widget and check its **Domains** list contains every address the site is served on (for example your `onrender.com` address, your real domain with and without `www`, and `localhost` only for testing on your own computer).
2. Copy the **Site key** and the **Secret key** (Settings of the widget).
3. Put them in the host's private settings, not in the code:
   - **Render:** service > **Environment** > add `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY`. Render redeploys by itself.
   - **cPanel / XAMPP:** the `.env` file (never in a public folder). Then `php artisan config:clear`.
   ```
   TURNSTILE_SITE_KEY=0x4AAAA...
   TURNSTILE_SECRET_KEY=0x4AAAA...
   ```
4. Optional: `TURNSTILE_HOSTNAMES=www.yourschool.org,yourschool.org` to name the allowed addresses exactly. Left empty, the site accepts the address the visitor used, which is safe because Cloudflare only issues tokens for the domains registered on the widget.
5. Try it: each form should show the widget, a normal sign-in should work, and a second use of the same token is refused by Cloudflare automatically (a token works once).

Leave both keys empty to switch the check off (for example on XAMPP). If Cloudflare cannot be reached, people cannot sign in until it is back; to switch the check off in an emergency, empty the two settings.

**Trying Cloudflare's dummy test keys?** They report a fake hostname and action, so also set `TURNSTILE_STRICT_CONTEXT=false` while testing, and remove that line for the real keys.

## Put Cloudflare in front of the whole site (recommended)
Point your domain's nameservers to Cloudflare (free plan). It hides the server address, serves pictures/CSS/JS from its own network, blocks attacks and bots, and keeps the site up through traffic spikes. See `docs/TRAFFIC_PLAN_CPANEL.md` for the cache rules.

## What the code already does
- Student sign-in and the Check Result page lock repeated wrong guesses **per student**, and PINs lock 15 minutes, then 30, 60 ... after every 5 wrong tries.
- Passwords need 12+ characters (upper and lower case, a number and a symbol). Reset links are sent by email.
- Every page sends strict security headers (content security policy, no framing, HTTPS only).
- Payment confirmations are checked with the payment company before any fee is marked paid.
- Staff pages check permissions on the server, not only in the menu. The activity log records who published, unpublished or changed results, PINs and payments.

## Your habits matter most
- Give each person their own login; never share the Super Admin login. Remove accounts of people who leave.
- Keep the PIN slips private; reissue a PIN if one is lost.
- Back up the database and files regularly and keep a copy off the server.

## Update 10 hardening
- Requests that only bots make (WordPress, phpMyAdmin, `.env`, `.git`, script files, directory tricks, huge addresses) are dropped before the application runs, and every visitor address has a generous rate limit.
- The contact and admission forms use the same Cloudflare check as the sign-ins (plus a hidden-field trap).
- `.htaccess` rules block hidden files, secrets, logs and backups, and uploaded files can never run as programs.
- **Settings > Security check** tells you, in plain words, which important settings still need attention.
- Package vulnerabilities are checked every week (`.github/workflows/security.yml`) and Dependabot proposes fixes.
- Strongly recommended on top of this: Cloudflare in front of the site with its free web application firewall and "Bot Fight Mode" on, two-person rule for the Super Admin login, and off-server backups.

## Phase 0 hardening (AD School Management System)
- **Start-up safety check:** `php artisan school:preflight` runs when the container starts. In production it refuses to start if
  `APP_DEBUG=true` or `APP_KEY` is missing, and it warns about plain-HTTP URLs, weak database SSL, local file storage on Render,
  missing Turnstile keys, a missing backup passphrase and a leftover `SCHOOL_ADMIN_PASSWORD`. `PREFLIGHT_STRICT=false` overrides it.
- **Emailed backups are encrypted:** the results and people ZIPs are AES-256 encrypted with `BACKUP_ARCHIVE_PASSPHRASE` (16+ random
  characters). Without it, backups are not emailed. Open them with 7-Zip, WinZip or Keka; the in-app restore uses the same passphrase
  automatically. Keep a copy of the passphrase somewhere safe, because it cannot be recovered.
- **Per-school secrets:** each school has its own database, R2 bucket, R2 token, `APP_KEY` and passphrase. Never reuse them.
- **Known limits (not yet addressed):** the admin panel's content security policy still needs `unsafe-eval` (a Filament 3 requirement)
  and allows images from any HTTPS source; there is no two-factor sign-in for administrators yet.

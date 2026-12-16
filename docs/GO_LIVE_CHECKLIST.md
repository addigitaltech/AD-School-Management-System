# Go-live checklist (one school)

Nothing below is optional. Items marked **[approval]** need the owner's explicit go-ahead.

## A. Code gates (once per release)
- [ ] The baseline test run is recorded (pass/fail counts, failures listed) before any change was merged.
- [ ] CI is green on **SQLite and PostgreSQL**, and the branding guard passes.
- [ ] "Restore drill (throwaway data)" is green on the release commit.
- [ ] No pending migration drops or rewrites data. If one does: stop and get **[approval]**.
- [ ] `composer audit` and `npm audit` reviewed; anything serious is fixed or consciously accepted.

## B. Accounts and secrets (per school, never shared with another school)
- [ ] New Neon project; pooled and direct connection strings saved.
- [ ] New R2 bucket for files (private) and a separate bucket for backups; tokens limited to their own bucket.
- [ ] New `APP_KEY`, `BACKUP_ARCHIVE_PASSPHRASE` (16+ characters, stored in two safe places).
- [ ] Neon history window raised to the longest the plan allows.
- [ ] SMTP account, Cloudflare Turnstile keys; payment keys only if online payments are going live **[approval]**.

## C. Staging rehearsal (not on live data)
- [ ] Blueprint created from `render.yaml`; auto-deploy off.
- [ ] Deployed to staging against a staging database and staging bucket.
- [ ] `/_health` returns ok; the start-up preflight shows no critical problems.
- [ ] Super Admin signs in; `SCHOOL_ADMIN_*` variables deleted afterwards.
- [ ] School name, logo, Student ID prefix and colours set in School settings; placeholder "Demo School" content replaced or removed.
- [ ] Worker logs show the scheduler and queue running; a test email arrives.
- [ ] A test photo lands in R2, not on the Render disk; it survives a redeploy.
- [ ] The real restore drill (see `docs/BACKUP_AND_RECOVERY.md`, section 5) is done and logged.

## D. Launch day **[approval]**
- [ ] Production Blueprint created and deployed by hand (press Deploy).
- [ ] Custom domain and HTTPS working; `APP_URL` matches it.
- [ ] Take a Neon snapshot before importing the school's real data.
- [ ] Import students (CSV) and staff; spot-check ten records against the school's own lists.
- [ ] Proprietor and administrators trained; PIN slips printed and handed out securely.
- [ ] First manual dump taken with `scripts/db-backup.sh` and test-restored into a throwaway database.

## E. First week
- [ ] Check Render logs daily for errors; confirm the scheduler and queue are alive.
- [ ] Confirm the first nightly backup ran (if enabled) and appears in the backup bucket.
- [ ] Confirm the first emailed term backup arrives and opens with the passphrase.
- [ ] Review the audit log for unexpected admin actions.
- [ ] Book the next quarterly restore drill.

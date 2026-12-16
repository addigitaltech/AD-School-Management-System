# Backup and recovery

One school = one installation, so every school has its own copy of everything below. Student records are personal data:
treat every backup, and every restore drill, as if it were the live database.

> Status: written from the code and from Neon's and Cloudflare's published documentation (checked December 2026). The scripts
> were checked locally for encryption and safety guards; the full restore drill is a GitHub workflow that must be run once.
> Plan limits change, so confirm them in your own Neon and Cloudflare accounts.

## 1. The layers

| Layer | Protects against | Where it lives | Notes |
|---|---|---|---|
| Neon instant restore (history window) | A bad migration, accidental deletion, a wrong edit | Inside the Neon project | Restores a root branch to any moment in the window. Free: 6 hours. Launch: up to 7 days. Scale: up to 30 days. Paid plans default to **1 day**, so raise it in Settings. Longer windows cost more. |
| Neon snapshots | Keeping a known-good copy | Inside the Neon project | Manual snapshots on every plan (1 on Free, 100 on paid). Scheduled snapshots are paid-plan only. |
| Encrypted database dump (`scripts/db-backup.sh`) | Losing the Neon project, account problems, corruption noticed late | **Outside Neon**, in a separate R2 bucket or other storage | The only layer that survives a Neon-side disaster. Encrypted with AES-256. |
| Emailed term backup (results and people CSV, AES-256 ZIP) | Losing result sheets and the people list | The school's mailbox | Not a full database backup: no fees, no CMS content, no photos. Convenient for the school, not a substitute for the dump. |
| R2 files (photos, documents) | Accidental file deletion | R2 | Use **bucket locks** (retention rules) on a backups prefix and lifecycle rules for expiry. Keep a second copy of student photos in a different bucket or account if the school cannot afford to lose them. |

Neon's own history and snapshots live in the same project as the database, so they are recovery tools, not off-site backups.

## 2. Suggested targets (propose to the school, then record what you agreed)
- Recovery point: no more than 24 hours of lost data (nightly dump), and minutes inside Neon's window.
- Recovery time: same working day.
- Keep the nightly dumps for at least 30 days, and one per term for at least a year.

## 3. Setting it up (once per school)
1. **Neon:** open Settings, then Instant restore, and set the history window to the longest your plan and budget allow.
2. **Backup bucket:** create a separate R2 bucket (for example `school-backups`) with its own token limited to that bucket.
   Add a bucket lock on the `db-backups/` prefix (for example 30 days) and a lifecycle rule to expire old dumps.
3. **Passphrase:** generate a random passphrase of 16 or more characters. Store it in two safe places (for example a password
   manager and a sealed copy held by the proprietor). Without it, backups cannot be opened.
4. **Nightly dump:** see `docs/examples/nightly-db-backup.yml.example`. It needs a read-only Neon role and GitHub secrets, so
   enable it only with the owner's approval.
5. **Run the throwaway drill:** Actions, then "Restore drill (throwaway data)", then Run workflow. It must finish green.

## 4. Recovery scenarios

### A. Bad migration or accidental deletion (inside the history window)
1. Stop making changes. Note the exact time just before the problem.
2. In Neon, restore a **new branch** to that moment first and check the data there.
3. If correct, use instant restore on the production branch. Neon keeps a backup branch automatically; do not delete it until
   the school confirms everything is right.
4. Check `/_health`, sign in, and open a recent report card.

### B. The database is gone or damaged (outside the window, or the Neon project is lost)
1. Create a new Neon project (or database) that is **empty**.
2. Download the latest `school-db-*.dump.gpg` and its `.sha256` from the backup bucket.
3. Restore with the script (it refuses to run without explicit confirmation):
   `RESTORE_TARGET_URL=... BACKUP_ARCHIVE_PASSPHRASE=... CONFIRM_OVERWRITE_TARGET=yes scripts/db-restore.sh <file>`
   Add `PRODUCTION_DB_HOST=<old host>` so it can never point at the wrong database.
4. Put the new connection strings in Render (`DB_URL`, `DB_URL_DIRECT`) and redeploy. Rotate the old Neon credentials.

### C. Files are missing from R2
Restore the objects from the second copy, or from a bucket-locked backup if you keep one. Student photos are referenced by path,
so restored files must keep their original paths.

### D. A credential or passphrase leaked
Rotate it straight away: Neon role password, R2 token, `APP_KEY` (this signs out everyone and breaks old encrypted sessions),
`BACKUP_ARCHIVE_PASSPHRASE` (old backups still need the old one, so keep it), and the mail and payment keys.

### E. The backup passphrase is lost
Encrypted backups cannot be recovered. Make a new passphrase, take a fresh dump straight away, and fix the storage of the new one.

## 5. Staging restore drill (the real one, quarterly and before go-live)
Purpose: prove that a real backup of this school restores and the app works on it. Do **not** run this against production.

1. Create a separate **staging Neon project** (not a branch of production, because a branch would copy live student data into
   an environment with weaker controls).
2. Restore the latest dump into it with `scripts/db-restore.sh`, setting `PRODUCTION_DB_HOST` to the live host as a safety stop.
3. Deploy a staging Render service pointing at the staging database and a **staging R2 bucket**, with outgoing email and payments
   switched off (leave the mail, Paystack and Flutterwave keys empty).
4. Verify: `/_health` is ok; the admin signs in; student, teacher and result counts match the production numbers recorded at
   backup time; a report card opens; photos load; `php artisan migrate:status` shows nothing pending.
5. Delete the staging project, bucket and service, and record the drill below.

| Date | Backup file | Restore time | Counts matched | Problems | Done by |
|---|---|---|---|---|---|

## 6. Limits to be aware of
- A restore overwrites the target: that is why the scripts need explicit confirmation and refuse the source database.
- The scripts were not run against a real Neon database in this repository's history. The throwaway drill proves the format
  and the safety checks; the first real staging drill proves the rest.
- Dumps contain everything in the database, including password hashes and student data. Keep the passphrase separate from the files.

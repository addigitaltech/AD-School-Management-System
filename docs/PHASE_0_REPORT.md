# Phase 0 report

Scope: make the codebase an independent, per-school installation with safe deployment, security, backups and tests, without
removing existing functionality. Written on 11 December 2026.

## What changed, by stage
| Stage | Change |
|---|---|
| 1 | `baseline.yml` workflow to record the real test baseline. |
| 2 | `ci.yml` (tests on SQLite and PostgreSQL, style and audit report) and `scripts/branding-guard.sh`. |
| 3 | Neutral branding: package name, defaults, seeders, CSS, tests, docs. New migration changes column defaults only. Backup header renamed; the old header is still accepted. |
| 4 | `render.yaml`, pre-deploy migrations, entrypoint runs supplied commands, worker for scheduler and queue, `/_health`. |
| 5 | `school:preflight` start-up check, AES-256 encrypted emailed backups, backup passphrase required. |
| 6 | `scripts/db-backup.sh`, `scripts/db-restore.sh`, restore-drill workflow, recovery runbook. |
| 7 | Go-live checklist, this report, README links. |

## Verification status (be honest)
| Item | Status |
|---|---|
| Test baseline before changes | **Not recorded.** The baseline workflow has not been reported back. |
| PHP unit and feature tests, old and new | **Not run.** The authoring environment had no PHP. |
| New migration (`->change()` defaults) on SQLite and PostgreSQL | **Not run.** |
| Render Blueprint | **Not validated** against Render. |
| Backup encryption and restore guard (gpg part) | Checked locally with dummy data. |
| Full dump and restore cycle | **Not run.** Needs the restore-drill workflow. |
| PHP files | Bracket balance checked only; no real syntax check. |
| YAML and shell files | Syntax valid. |
| Branding guard | Passes on the final tree. |
| Secrets scan | No secrets or `.env` found in the patch. |

## Behaviour changes
1. Term backups are **not emailed** until `BACKUP_ARCHIVE_PASSPHRASE` is set (the nightly job logs an error until then).
2. In production the container refuses to start with `APP_DEBUG=true` or no `APP_KEY` (`PREFLIGHT_STRICT=false` overrides).
3. On Render, migrations run in the pre-deploy step instead of at container start.
4. New installations default to the name "My School" and Student ID prefix `SCH`. Existing rows are untouched.
5. The demo seeders now produce neutral "Demo School" placeholder content on first start.

## Known gaps and open decisions
- **Administrator two-factor sign-in:** not built. Needs a new package, a lockfile update and a new table **[approval]**.
- **Content Security Policy:** `unsafe-eval` stays (Filament 3). `img-src https:` and `form-action https:` left as they were,
  because payment redirects may depend on them. Needs staging tests before tightening.
- **Weekly security scan and Dependabot** are described in `docs/SECURITY.md` but their files are not in this repository.
- Filament 3 is on a legacy line; plan a Filament 4 upgrade separately.
- The admin colour palette (navy and gold) is still the original school's; make it a per-school setting later.
- Student IDs, report cards, analytics, QR verification, signatures, Excel sheets and the system guide (Phases 1 to 4) are not started.

## Rollback
Every change is additive or a rename. To roll back, revert the Phase 0 commits. The only database change is the defaults
migration, which has a `down()` method and changes no existing rows.

# Deploying one school on Render, Neon and Cloudflare R2

One school = one installation: its own Render services, its own Neon database and its own R2 bucket.
Never share a database or bucket between schools. Never run tests against a live school's database.

> Status: written from the code, not yet run against real Render, Neon or R2 accounts. Treat the first
> deployment as a staging rehearsal and note anything that differs.

## 1. Neon (database)
1. Create a **new Neon project** for the school. Use a region close to the Render region.
2. Copy two connection strings from the Neon dashboard:
   - **Pooled** (host contains `-pooler`) goes in `DB_URL`, used by the running app and worker.
   - **Direct** (no `-pooler`) goes in `DB_URL_DIRECT`, used only by the pre-deploy migration.
3. Keep `sslmode=require`. For staging, create a **Neon branch**; never point staging at the live branch.
4. Neon may pause an idle database, so the first request after a quiet period can be slow.

## 2. Cloudflare R2 (files)
1. Create a **bucket for this school only**, with public access left off.
2. Create an API token limited to that bucket (Object Read & Write). Do not use an account-wide key.
3. Note the S3 endpoint `https://<ACCOUNT_ID>.r2.cloudflarestorage.com`, the bucket name, and the key pair.
4. Student photos are stored under the private prefix and served through signed links. Nothing is public by default.

## 3. Render
1. Copy `render.yaml` and rename the services for this school.
2. In Render choose **New > Blueprint**, select the repository and branch, and review what it will create.
3. Fill in every `sync: false` value. Generate `APP_KEY` once (`php artisan key:generate --show`, run anywhere)
   and store it safely: losing it makes encrypted sessions and backup credentials unreadable.
4. Set `SCHOOL_ADMIN_NAME`, `SCHOOL_ADMIN_EMAIL` and a strong `SCHOOL_ADMIN_PASSWORD` for the first sign-in, then
   **delete those three variables after the first successful deploy**.
5. Auto-deploy is off. Press **Manual Deploy** when ready.
6. Keep the web service at **one instance** until multi-instance start-up has been tested.

## 4. After the first deploy
- Open `https://<your-domain>/_health`; it should show `{"status":"ok"}`.
- Sign in as the Super Admin, open School settings, and set the school name, Student ID prefix, logo and colours.
- Check Render's worker logs for a running `schedule:work` and `queue:work`.
- Upload a test photo and confirm it appears in the R2 bucket, not on the Render disk.
- Send a test email from the admin to confirm SMTP works.

## 5. Rollback and safety
- Migrations only add or change structure in this repository's current history. Still, take a Neon branch or
  snapshot **before** each release that includes a new migration.
- To roll back code, redeploy the previous commit from Render. Do not roll back the database without a restore plan.
- Backups and restore procedures are covered in the Stage 6 documentation.

## 6. Environment reference
See `.env.example` for every variable. Secrets belong only in the Render dashboard.

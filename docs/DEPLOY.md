# Deploying to Railway

This system deploys on Railway as a Docker web service, with Railway's
managed MySQL as the database and a Railway Volume holding uploaded
documents.

## 1. Push the repo to GitHub

Railway deploys from a Git repo.

```
cd c:/xampp/htdocs/permit-system
git init
git add .
git commit -m "Initial deployment"
git branch -M main
git remote add origin https://github.com/<your-username>/permit-system.git
git push -u origin main
```

If the `git push` asks for credentials, either sign in with GitHub CLI
(`gh auth login`) or create a personal access token in GitHub settings
and paste it as the password.

## 2. Create the Railway project

- railway.com → sign in → **New Project** → **Deploy from GitHub repo**.
- Grant access to your GitHub if prompted, pick the `permit-system` repo.
- Railway reads [railway.json](../railway.json), sees `builder: DOCKERFILE`,
  and starts a Docker build. First build takes 3–5 minutes.

## 3. Add managed MySQL

In the project:

- Click **+ New** → **Database** → **MySQL**.
- Wait ~30 seconds for it to go green.

## 4. Link the MySQL variables to the web service

Railway doesn't share service env vars automatically. On the web service:

- Click the web service tile → **Variables** tab → **+ New Variable** →
  **Add Reference** → pick the MySQL service → add these five:
  `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD`.
- Add one plain variable: `APP_ENV` = `production`.
- Optionally `APP_LGU_NAME` = your city name.

The web service will redeploy automatically once the MySQL references are
saved.

## 5. Add a persistent volume for uploads

Still on the web service:

- **Settings** tab → **Volumes** → **+ New Volume**.
- Mount path: `/var/www/html/storage`
- Size: 1 GB

Redeploy. The container's `storage/uploads`, `storage/cache`, and
`storage/logs` now live on the volume and survive every redeploy.

## 6. Load the schema and demo seed

The web container is running but talking to an empty MySQL. Load data one
of two ways.

**Easier — paste into Railway's query runner:**

1. Click the MySQL service tile → **Data** tab.
2. Open the SQL runner, paste the entire contents of
   [database/schema_render.sql](../database/schema_render.sql), run.
3. Paste [database/seed_demo.sql](../database/seed_demo.sql), run.

**From your machine via `mysql`:**

1. MySQL service → **Settings** → **Networking** → **Public Networking** →
   enable. Copy the host, port, user, password and database (defaults to
   `railway`).
2. From the project root:
   ```
   c:/xampp/mysql/bin/mysql -h <public-host> -P <public-port> -u root -p<password> railway < database/schema_render.sql
   c:/xampp/mysql/bin/mysql -h <public-host> -P <public-port> -u root -p<password> railway < database/seed_demo.sql
   ```

## 7. Open the app

Web service → **Settings** → **Networking** → **Generate Domain**. Railway
gives you a `https://<something>.up.railway.app` URL. Visit it.

## Verification checklist

- `GET /` — landing page renders.
- `GET /permits` — six permit types listed.
- `POST /login` as `admin@lgu.gov.ph` / `Demo@12345` → `/dashboard` loads.
- `/register` → create an applicant → `/my/profile` → complete (two demo
  barangays exist) → file a draft → upload a PDF.
- Push a commit to trigger a redeploy; the uploaded PDF is still reachable
  after the new deploy goes live — proves the volume is mounted.
- Railway → web service → **Deploy Logs**: no PHP errors, no SQLSTATE
  connection errors.

## Demo credentials

All seeded by [database/seed_demo.sql](../database/seed_demo.sql). Password
for every one is `Demo@12345`.

| Role | Email |
|---|---|
| Administrator | `admin@lgu.gov.ph` |
| Receiving, BPLO | `csimbulan3@bplo.gov.ph` |
| Evaluator, CHO | `bdeguzman23@cho.gov.ph` |
| Inspector, CHO | `aamante26@cho.gov.ph` |
| Cashier, CTO | `vbernardo32@cto.gov.ph` |
| Approver, Mayor | `nmercado39@mayor.gov.ph` |

**Replace or deactivate these before any real exposure.**

## What is deliberately missing

- Full 100,000 / 2.57M-row synthetic dataset. Load later by running
  `database/load.sql` against the Railway MySQL from a machine that supports
  `LOAD DATA LOCAL INFILE` (Railway's MySQL has it enabled).
- Full PSGC Caraga / PSIC 2019 reference data. `seed_demo.sql` seeds two
  placeholder barangays and two PSIC classes so the filing flow works.
- Nightly jobs (`database/jobs/*.sql`). Schedule later via Railway Cron.

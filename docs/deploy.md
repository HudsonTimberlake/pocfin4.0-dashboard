# Putting dashboard changes live at dashboard.pocfin.com

The dashboard lives in `~/pocfin-dashboard` on the same HostAfrica account as the API (`pocfinuser2026`; the `dashboard.pocfin.com` subdomain points at `~/pocfin-dashboard/public`). One command on the Mac puts the last commit live over SSH, the same way as the API (`../pocfin4.0-api/docs/deploy.md`, which also explains the SSH link).

## Every time you put changes live

```bash
cd ~/dev/pocfin4.0/pocfin4.0-dashboard
```

1. **Commit it.** Only committed work goes live (usually: merge the pull request into `main`, then `git checkout main && git pull`).
2. **Put it live:**
   ```bash
   scripts/deploy.sh
   ```
   It builds the CSS and JavaScript and the zip, shows the commit it's about to put live and asks **Go ahead? [y/N]**. Type `y` and Enter. It ends with `Live: https://dashboard.pocfin.com`.
3. **Reload the dashboard** in the browser (the built files have new names, so there's nothing to clear).

If an API change goes with it, deploy the API first: the dashboard calls the API's new endpoints.

### What the script does

On the Mac, from the last commit in a temporary folder (your own folder is untouched): `npm run build` (reusing your `node_modules` when `package-lock.json` hasn't changed), installs the PHP packages without dev tools and zips it, leaving out tests, `.env`, `node_modules`, `scripts`, `docs` and the Claude notes. About 9.5 MB.

On the server, in one go:

1. `php artisan down` (a short "Service Unavailable" for a few seconds)
2. deletes `public/build` (old built files) and extracts the zip over `~/pocfin-dashboard`: `.env`, sessions and logs are kept (the zip has none of them), so nobody is signed out
3. clears the old caches and runs `php artisan optimize`
4. `php artisan up`, always, even when a step fails

There is no database, so there are no migrations.

## Other handy commands

- `scripts/deploy.sh --check`: tests the connection. Changes nothing.
- `scripts/deploy.sh --dry-run`: builds the zip (left in `deploy-out/`) and shows what would go live. Changes nothing.
- `scripts/deploy.sh --yes`: no "Go ahead?" question. Claude uses this only after you've said "put it live" in chat.
- Read the server log after an error:
  ```bash
  ssh pocfin 'tail -50 ~/pocfin-dashboard/storage/logs/laravel.log'
  ```
- After changing `.env` on the server (`nano ~/pocfin-dashboard/.env`):
  ```bash
  ssh pocfin 'cd ~/pocfin-dashboard && php artisan optimize'
  ```

## If something goes wrong

The same answers as the API's guide: a locked key (`ssh-add --apple-use-keychain ~/.ssh/pocfin`), uncommitted changes and "not main" are warnings, and going back is `git checkout <commit>`, `scripts/deploy.sh`, `git checkout main`. The old cPanel upload way (`scripts/package-for-hostafrica.sh`) still works.

# HRMS deployment checklist

1. **Environment.** Set `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_KEY`, the production database, `MAIL_MAILER` (the default `log` sends no email), and `SESSION_SECURE_COOKIE=true` behind HTTPS. Back up `APP_KEY`: encrypted identity and bank fields cannot be read without it.
2. **Install.** `composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`.
3. **Database.** `php artisan migrate --force`, then `php artisan db:seed --class=CoreAccessSeeder --force` and `--class=HrmsAccessSeeder --force`. Both are safe to re-run and add new permissions to the right roles. Optionally seed starter lists with `--class=HrmsSampleConfigurationSeeder`.
4. **Storage.** `php artisan storage:link` is not needed for HRMS files; they live on the private `local` disk. Make `storage/` writable and include `storage/app/private` in backups.
5. **Scheduler.** Run `php artisan schedule:run` every minute. HRMS jobs: `hrms:accrue-leave` (monthly), `hrms:document-reminders` (daily 07:00), `hrms:celebrations` (daily 08:00).
6. **Caches.** `php artisan config:cache`, `route:cache`, `event:cache`, `view:cache`.
7. **First login.** Assign a user the HR Admin role, link employees to logins (optional), then review HRMS Settings: policy values, number sequences and notification wording.
8. **Smoke test.** Sign in, open HRMS Dashboard, create an employee, apply and approve a leave, and confirm a notification arrives.
9. **Documentation.** Regenerate `docs/hrms/*` with `php artisan hrms:docs` after any API change; import `postman_collection.json` and set `base_url` and `token`.

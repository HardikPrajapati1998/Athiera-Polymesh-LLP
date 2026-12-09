# Access control upgrade deployment

## Requirements

- PHP 8.4.1 or newer, matching the Composer platform requirement.
- MySQL 8.0 or newer with InnoDB enabled.
- A database backup and a tested recovery path before applying schema changes.

## Deployment steps

1. Back up the application database.
2. Deploy the application code and run Composer install using the locked dependencies.
3. Apply the additive migration. On this WAMP workstation, use PHP 8.4 explicitly because the system `php` command resolves to PHP 8.3:

   ```powershell
   & 'C:\wamp64\bin\php\php8.4.15\php.exe' artisan migrate --no-interaction
   ```

4. Register missing core permissions and starter roles. The seeder is idempotent and does not overwrite existing role details or permission assignments:

   ```powershell
   & 'C:\wamp64\bin\php\php8.4.15\php.exe' artisan db:seed --no-interaction
   ```

5. Build the frontend assets:

   ```powershell
   npm run build
   ```

6. Confirm `migrate:status` lists the access-control migration as applied. Inspect `modules`, `permissions`, and `users` with `db:table`, then sign in as an ERP Super Admin and verify module, permission, role, user-role, and audit screens.

## Data compatibility

- Existing `roles`, `permissions`, `user_roles`, `role_permissions`, `user_permissions`, and `audit_logs` tables are reused.
- The migration creates `modules`, backfills it from existing `permissions.module` group values, and adds `permissions.module_id` without deleting or changing permission codes or pivot assignments.
- `permissions.module` remains for older API clients. New permission writes set it to the canonical module code alongside `module_id`.
- `users.employee_id` is nullable and unique; existing accounts remain valid without an employee ID.
- The starter HR, accounting, sales, and employee roles have no initial grants. Administrators must assign permissions before those roles provide access.

## Rollback notes

The migration's `down()` removes the newly added `employee_id`, module relationship columns, and `modules` table. Existing role rows, permission rows, legacy `permissions.module` values, role assignments, and user assignments remain intact. Any module names, hierarchy, icons, route metadata, or employee IDs added after deployment are lost when rolling back. Back up the database and prefer a forward-fix migration once administrators have started using the new module registry.

Do not use `migrate:fresh`, `migrate:refresh`, `migrate:reset`, or `db:wipe` on an existing ERP database.

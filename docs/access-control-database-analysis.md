# ERP access control database analysis

Analysis date: 2026-12-08. Database inspection used Laravel's read-only `db:show`, `db:table`, and `migrate:status` commands against the configured `athiera_erp` MySQL 8.4.7 database. No migration or write query was run during this analysis.

## Existing authorization tables

| Table | Current columns and types | Keys and relationships | Current rows |
| --- | --- | --- | ---: |
| `roles` | `id` bigint unsigned; `name`, `slug` varchar(255); `description` text nullable; `is_system`, `is_active` tinyint(1); nullable timestamps | PK `id`; unique `slug` | 3 |
| `permissions` | `id` bigint unsigned; `name`, `code`, `module` varchar(255); `description` text nullable; `is_active` tinyint(1); nullable timestamps | PK `id`; unique `code`; index `module` | 23 |
| `user_roles` | `user_id`, `role_id` bigint unsigned; nullable `assigned_by`; nullable timestamps | Composite PK (`user_id`, `role_id`); FKs to users and roles cascade on delete; `assigned_by` references users and sets null on delete | 1 |
| `role_permissions` | `role_id`, `permission_id` bigint unsigned; nullable timestamps | Composite PK (`role_id`, `permission_id`); FKs to roles and permissions cascade on delete | 47 |
| `user_permissions` | `user_id`, `permission_id` bigint unsigned; `is_granted` tinyint(1); nullable `assigned_by`; nullable timestamps | Composite PK (`user_id`, `permission_id`); FKs to users and permissions cascade on delete; `assigned_by` references users and sets null on delete | 0 |
| `audit_logs` | `id` bigint unsigned; nullable `actor_id`; `action` varchar(120); nullable polymorphic `subject_type`/`subject_id`; nullable JSON `old_values`, `new_values`, `context`; nullable `ip_address` varchar(45), `user_agent` text; `occurred_at` timestamp; nullable timestamps | PK `id`; actor FK to users sets null on delete; indexes for action/time, actor/time, subject, and occurred time | 5 |
| `users` | `id` bigint unsigned; `name`, `email`, `password` varchar(255); nullable email verification timestamp; `is_active` tinyint(1); nullable deactivation/login timestamps; nullable remember token; nullable timestamps | PK `id`; unique email; index `is_active` | 2 |

All authorization pivot tables use InnoDB and have composite primary keys, so duplicate assignments are rejected by the database. `roles.slug` and `permissions.code` are globally unique. These constraints prevent duplicate role codes, permission codes, and role/user assignment pairs in the inspected database.

## Existing application authorization

- `User::roles()` and `Role::users()` use `user_roles`; users can hold multiple roles.
- `Role::permissions()` and `Permission::roles()` use `role_permissions`.
- `User::permissions()` and `Permission::users()` use `user_permissions`; direct grants and denials already exist and a direct decision overrides role-derived access.
- `User::hasPermissionTo()` currently queries direct assignments and active roles/permissions on each check. `PermissionService` exposes effective permission codes, but effective access is not cached.
- `Gate::before` delegates registered ability keys to `PermissionService`. API routes are behind Sanctum and the active-user middleware; resource policies enforce role, permission, and user access.
- `RoleService`, `UserManagementService`, and existing permission endpoints use database transactions and write to the existing generic `audit_logs` table through `AuditLogger`.
- System roles are protected from policy-level update/delete. User access changes already reject self-assignment through `UserPolicy`.

## Gaps and planned compatible extension

1. There is no `modules` table. `permissions.module` is a free-text grouping value, so module/submodule metadata cannot be managed or validated in the database.
2. Add a `modules` table with a nullable self-reference for submodules. Add a nullable `permissions.module_id` FK and backfill it from the existing `permissions.module` values. Keep `permissions.module` in place for API compatibility and existing consumers.
3. Add an optional unique `users.employee_id` for server-side employee-ID search; the current `users` table has no employee identifier.
4. Reuse `audit_logs`; a second audit table would duplicate the existing immutable-by-application audit stream.
5. Keep the existing direct user-permission override table because it is already in active application code and has zero rows in the inspected live database. Do not replace it with a second authorization package or polymorphic table.
6. Existing unique and composite primary constraints already cover duplicate role, permission, and assignment records. Existing FK delete behavior is retained.

## Existing entity relationship diagram

```mermaid
erDiagram
    USERS ||--o{ USER_ROLES : assigned
    ROLES ||--o{ USER_ROLES : contains
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : included
    USERS ||--o{ USER_PERMISSIONS : overrides
    PERMISSIONS ||--o{ USER_PERMISSIONS : overridden
    USERS ||--o{ AUDIT_LOGS : performs
    ROLES {
        bigint id PK
        varchar name
        varchar slug UK
        boolean is_system
        boolean is_active
    }
    PERMISSIONS {
        bigint id PK
        varchar code UK
        varchar module "legacy grouping string"
        boolean is_active
    }
    USERS {
        bigint id PK
        varchar email UK
        boolean is_active
    }
    USER_ROLES {
        bigint user_id PK,FK
        bigint role_id PK,FK
        bigint assigned_by FK
    }
    ROLE_PERMISSIONS {
        bigint role_id PK,FK
        bigint permission_id PK,FK
    }
    USER_PERMISSIONS {
        bigint user_id PK,FK
        bigint permission_id PK,FK
        boolean is_granted
    }
    AUDIT_LOGS {
        bigint id PK
        bigint actor_id FK
        varchar action
        json old_values
        json new_values
    }
```

## Upgraded entity relationship diagram

```mermaid
erDiagram
    MODULES o|--o{ MODULES : contains
    MODULES ||--o{ PERMISSIONS : organizes
    USERS ||--o{ USER_ROLES : assigned
    ROLES ||--o{ USER_ROLES : contains
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : included
    USERS ||--o{ USER_PERMISSIONS : overrides
    PERMISSIONS ||--o{ USER_PERMISSIONS : overridden
    USERS ||--o{ AUDIT_LOGS : performs
    MODULES {
        bigint id PK
        bigint parent_id FK
        varchar name
        varchar code UK
        varchar icon
        varchar route_prefix
        int sort_order
        boolean is_active
    }
    PERMISSIONS {
        bigint id PK
        bigint module_id FK
        bigint parent_permission_id FK
        varchar code UK
        varchar module "legacy compatibility grouping"
        int sort_order
        boolean is_active
    }
    ROLES {
        bigint id PK
        varchar name
        varchar slug UK
        boolean is_system
        boolean is_active
    }
    USERS {
        bigint id PK
        varchar email UK
        varchar employee_id UK "nullable"
        boolean is_active
    }
    USER_ROLES {
        bigint user_id PK,FK
        bigint role_id PK,FK
        bigint assigned_by FK
    }
    ROLE_PERMISSIONS {
        bigint role_id PK,FK
        bigint permission_id PK,FK
    }
    USER_PERMISSIONS {
        bigint user_id PK,FK
        bigint permission_id PK,FK
        boolean is_granted
    }
    AUDIT_LOGS {
        bigint id PK
        bigint actor_id FK
        varchar action
        json old_values
        json new_values
    }
```

## Database and migration status

- The application schema is `athiera_erp`, running MySQL 8.4.7 with InnoDB tables.
- All 11 Laravel migrations currently present are recorded as applied.
- The CLI's default PHP is 8.3.28, below the Composer platform requirement. Artisan inspection and later verification must use `C:\\wamp64\\bin\\php\\php8.4.15\\php.exe` (PHP 8.4.15).
- No destructive migration, `migrate:fresh`, or `db:wipe` was used.

## Post-upgrade live database check

After applying the additive migration and idempotent access seeder:

- 1 registered module exists (`core`), and all 27 permissions have a `module_id`.
- The 23 existing permission records and their existing role/user assignments were retained; four module-management permission records were added.
- 8 roles exist: the original 3 roles plus 5 unconfigured starter roles. The 5 starter roles have no permissions until an administrator assigns them.
- The existing ERP Admin role retains its original 23 assignments. ERP Super Admin has the 27 registered core permissions.
- The existing direct user permission table remains empty; it is retained for compatibility with the existing grant/deny feature.
- The app continues to write access events to `audit_logs`; no duplicate audit table was added.

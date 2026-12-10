# HRMS implementation report

Written for: the project owner and engineers who will maintain or deploy the HRMS module.

## Scope delivered

All 16 HRMS submenus are implemented as a modular package under `app/Modules/HRMS` (models, services, form requests, resources, policies and thin controllers), exposed as a versioned REST API under `/api/v1/hrms` and as pages in the web app (`frontend/apps/web/src/pages/hrms`).

| Area | What it covers |
|---|---|
| Organization | Companies, branches, departments, designations, grades, user data scopes |
| Employees | Profiles, identity and bank data (encrypted), history, documents, import/export |
| Recruitment and onboarding | Requisitions, postings, candidates, interviews, offers, onboarding checklists |
| Attendance, shifts and rosters | Check-in/out, corrections, shifts, rosters, shift-change requests, holidays |
| Leave | Types, policies, accrual command, balances, multi-level approval |
| Payroll | Salary structures, runs (calculate, review, approve, process, lock), payslips (PDF), advances, adjustments, statutory policies |
| Expenses | Categories, claims, receipts, approval and payment |
| Performance | Cycles, goals, KPIs, reviews, feedback, improvement plans |
| Training | Programs, enrollments, attendance, outcomes, certificates (PDF), feedback |
| Documents and separation | Categories, verification, renewal chain, expiry reminders; resignation workflow, clearances, assets, settlement, relieving and experience letters |
| Dashboard and reports | Personal and organization widgets; 9 reports with CSV/XLSX export |
| Settings and notifications | Policy values, number sequences, editable notification wording, in-app and email notices |

Numbers at the time of writing: 301 API endpoints, 73 `hrms_` tables, 54 services, 47 policies, 17 HRMS feature-test files.

## Design decisions

- **Authorization is server-side only.** Permission codes follow `hrms.{resource}.{action}` and are resolved by a Gate before-hook. Policies add data scope (company, branch, department, own record, direct reports). Nothing relies on the frontend hiding a button.
- **Separation of duties.** Nobody approves their own leave, correction, expense, payroll step or separation, except a super administrator.
- **Workflows are transactional.** Status changes use row locks and write an audit record.
- **No company-specific rules in code.** Notice periods, claim windows, reminder windows, ID prefixes and notification wording live in HRMS Settings. Payroll rates live in statutory policy records, not in source.
- **Sensitive data.** PAN, Aadhaar, passport, other ID numbers and bank account numbers are encrypted at rest and masked unless the user holds the identity permission. Uploaded files sit on a private disk and are served only through authorised endpoints with `nosniff`.
- **Notifications** reuse the core notification table and dropdown. They are sent synchronously; a delivery failure is reported but never fails the business action.

## Security hardening in this phase

- A route-level audit test (`HrmsSecurityTest`) walks every HRMS route and proves: guests get 401; deactivated users are refused everywhere; a signed-in user with no permissions receives no successful response from any endpoint.
- The "active user" check now runs before route-model binding, so a deactivated user can no longer learn which record IDs exist from 404 versus 403.
- All HRMS endpoints are rate limited per user (240 per minute); exports are limited to 10 per minute.
- `composer audit` reports no known vulnerabilities. `route:cache` and `config:cache` both succeed.

## Mobile app

All 18 HRMS menu items have screens in the Expo app (`frontend/apps/mobile/src/hrms`), driven by the same API and permissions as the web app. Dates use a built-in calendar picker (no extra package). Limits: no file downloads (payslip PDFs, certificates, exports), uploads are photos only, employee creation covers required fields only, and per-day training attendance and the hierarchy view are web-only.

## Known limits

- Notifications are synchronous. Move to a queue worker if volume grows (the `database` queue is already configured).
- Mobile cannot download PDFs or exports; use the web app for those.
- The frontend has no lockfile in `frontend/`, so `npm audit` could not run; generate one before release.
- The web and mobile screens were checked through their API traffic (a sweep of every list endpoint plus replayed form payloads), not by clicking through them on a device.

## Verification

Backend feature tests run on in-memory SQLite (`php artisan test`). The web build is `npm run build` from the project root. API reference, Postman collection and database reference are regenerated with `php artisan hrms:docs`.

# Quickstart: Validate LMS User Approval & Course Authorization

Contract details are in [contracts/api.md](contracts/api.md); data and seed accounts are in
[data-model.md](data-model.md).

## Prerequisites

- PHP ^8.3, Composer, SQLite (default) or MySQL configured in `.env` (copied from `.env.example`).
- `composer install`, `php artisan key:generate` done.

## 1. Reset and seed

```bash
php artisan migrate:fresh --seed
```

Expected: completes without errors; the `users` table has `role` and `status` columns and contains
the admin, pending student and approved student from the seed table, plus published and
unpublished courses.

## 2. Automated tests

```bash
composer test   # or: php artisan test
```

Expected: all tests pass, including the Task 1 suites and the new ones covering registration,
pending students, admin approval, course authorization, published visibility, and the
401/403/404/422 cases.

## 3. End-to-end scenario (curl or the Postman collection)

Start the server with `php artisan serve`, then with base URL `http://127.0.0.1:8000/api`:

| Step | Request | Expected |
|------|---------|----------|
| 1 | `POST /register` as Ahmed, body also has `"role": "admin"` | 201, `data.role = student`, `data.status = pending` |
| 2 | `POST /login` as Ahmed | 200, token returned |
| 3 | `GET /courses` with Ahmed's token | 403, message `Your account is pending admin approval.` |
| 4 | `POST /login` as `admin@example.com` / `password` | 200, `data.user.role = admin` |
| 5 | `GET /students?status=pending` with the admin token | 200, Ahmed is listed with `status: pending` |
| 6 | `PATCH /students/{ahmed_id}/approve` with the admin token | 200, `Student approved successfully.`, `status: approved` |
| 7 | `GET /courses` with Ahmed's (same) token | 200, only courses with `is_published: true` |
| 8 | `GET /courses/{unpublished_id}` with Ahmed's token | 404 |
| 9 | `POST`, `PUT`, `DELETE /courses…` with Ahmed's token | 403 each, data unchanged |
| 10 | `GET /courses` with the admin token | 200, published and unpublished courses |
| 11 | `GET /students` with Ahmed's token | 403 |

## 4. Documentation check

- README lists the roles, the approval workflow, the seeded test accounts, `migrate:fresh --seed`,
  `php artisan test`, and all endpoints above.
- The Postman collection has the Authentication, Admin — Students, Admin — Courses, Student
  folders and the refused-case requests, and no hard-coded token value.

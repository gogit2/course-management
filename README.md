# Course Management API

A REST API for managing courses, built with Laravel and Laravel Sanctum for
token-based authentication. Users are either **Admins** or **Students**, and
new students must be approved by an admin before they can see courses.

## Tech Stack

- PHP 8.3+ / Laravel 13
- Laravel Sanctum (API token authentication)
- SQLite by default (MySQL or any database supported by Laravel also works)
- PHPUnit feature tests

## Features

- User registration and login (Sanctum tokens)
- Two roles: Admin and Student
- Student approval workflow (pending → approved)
- Admin-only course management (create, update, delete)
- Approved students can browse published courses only
- Consistent JSON response format for success and error cases

## Installation

```bash
git clone <your-repo-url>
cd course-management
composer install
```

## Environment

```bash
cp .env.example .env
php artisan key:generate
```

Never commit your `.env` file. `.env.example` is the template.

## Database

SQLite is the default (`DB_CONNECTION=sqlite`). Laravel uses
`database/database.sqlite`; create it if it doesn't exist:

```bash
touch database/database.sqlite
```

To use MySQL instead, set `DB_CONNECTION=mysql` and the `DB_HOST`, `DB_PORT`,
`DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` values in `.env`.

## Migration & Seeding

```bash
php artisan migrate:fresh --seed
```

This drops all tables, runs every migration and seeds the demo accounts and
courses listed below.

Then start the server:

```bash
php artisan serve
```

The API will be available at `http://127.0.0.1:8000/api`.

## Authentication

The API uses Laravel Sanctum personal access tokens. `POST /api/login` returns
a token; send it in the `Authorization` header on protected routes:

```
Authorization: Bearer YOUR_TOKEN_HERE
```

`POST /api/logout` revokes the current token.

## Roles

| Role | How it is created | Can do |
|------|-------------------|--------|
| **Admin** | Only by the database seeder (never through registration) | List and approve students; list, view, create, update and delete **all** courses (published and unpublished) |
| **Student** | Every registration through `POST /api/register` | After approval: list and view **published** courses only. Can never create, update or delete courses |

Registration always creates a **Student** with status **pending**. Any `role`
or `status` sent to `/api/register` is ignored, so nobody can register as an
admin or approve themselves.

## Student Approval Workflow

```
Register
   ↓
Pending          → can log in, but every course request returns 403
   ↓
Admin Approval   → PATCH /api/students/{id}/approve
   ↓
Approved
   ↓
Access Published Courses
```

A pending student calling any course endpoint gets:

```json
{
    "success": false,
    "message": "Your account is pending admin approval.",
    "data": null,
    "errors": null
}
```

## Admin Test Account

| Name | Email | Password | Role | Status |
|------|-------|----------|------|--------|
| Admin | `admin@example.com` | `password` | admin | approved |

## Test Accounts

| Name | Email | Password | Role | Status |
|------|-------|----------|------|--------|
| Pending Student | `pending@example.com` | `password` | student | pending |
| Approved Student | `student@example.com` | `password` | student | approved |

The seeder also creates 3 published and 2 unpublished courses. These
credentials are for local development and testing only.

## Running Tests

```bash
php artisan test
```

(or `composer test`). The feature tests cover registration, pending students,
admin approval, course authorization, published-course visibility and the
401 / 403 / 404 / 422 error cases.

## API Response Format

All responses, including errors (401, 403, 404, 405, 422, 429, 500), follow this
shape. `errors` is `null` unless there are validation errors:

```json
{
    "success": true,
    "message": "Some message",
    "data": {},
    "errors": null
}
```

Validation errors (422) list the messages for each field in `errors`:

```json
{
    "success": false,
    "message": "Validation Error",
    "data": null,
    "errors": {
        "field": ["Error message"]
    }
}
```

## API Endpoints

### Auth

| Method | Endpoint         | Description                    | Access |
|--------|------------------|--------------------------------|--------|
| POST   | `/api/register`  | Register (always pending student) | Public |
| POST   | `/api/login`     | Log in and get a token         | Public (pending students too) |
| POST   | `/api/logout`    | Revoke the current token       | Any logged-in user |
| GET    | `/api/user`      | Current user (incl. role/status) | Any logged-in user |

### Students (admin only)

| Method | Endpoint                        | Description |
|--------|---------------------------------|-------------|
| GET    | `/api/students`                 | List students (paginated). Optional `?status=pending` or `?status=approved` |
| PATCH  | `/api/students/{id}/approve`    | Approve a student |

### Courses

Pending students get `403` on every course endpoint.

| Method | Endpoint             | Description                  | Admin | Approved student |
|--------|----------------------|------------------------------|-------|------------------|
| GET    | `/api/courses`       | List courses (paginated)     | All courses | Published only |
| GET    | `/api/courses/{id}`  | Show a single course         | Any course | Published only (404 otherwise) |
| POST   | `/api/courses`       | Create a course              | ✓ | 403 |
| PUT    | `/api/courses/{id}`  | Update a course              | ✓ (any course) | 403 |
| DELETE | `/api/courses/{id}`  | Delete a course              | ✓ (any course) | 403 |

Course fields: `title` (required), `description` (optional), `price`
(required on create, numeric, ≥ 0), `is_published` (boolean).

## Postman Collection

`Course Management API.postman_collection.json` contains folders for
Authentication, Admin — Students, Admin — Courses, Student, and the Refused
Cases (pending student → courses, student → create/update/delete course).
After seeding, run the **Login as …** requests first: they store
`admin_token`, `student_token` and `pending_token` in collection variables.

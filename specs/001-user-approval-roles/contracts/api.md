# API Contract: LMS User Approval & Course Authorization

Base URL: `/api`. Protected routes need `Authorization: Bearer <token>` (Sanctum).
Every response uses the envelope `{ "success", "message", "data", "errors" }` (constitution I).
`errors` is `null` except on 422.

## Shared payloads

**User** (`UserResource`): `{ "id", "name", "email", "role": "admin"|"student",
"status": "pending"|"approved", "created_at" }`

**Student** (`StudentResource`): `{ "id", "name", "email", "status", "created_at" }`

**Course** (`CourseResource`): `{ "id", "user_id", "title", "description", "price",
"is_published", "created_at", "updated_at" }`

**Paginated data**: the Laravel paginator shape already used by Task 1:
`{ "current_page", "data": [ … ], "per_page": 10, "total", "last_page", "links", … }`.

## Standard errors

| Status | When | message |
|--------|------|---------|
| 401 | missing/invalid token | `Unauthenticated` |
| 403 | pending user on any course route | `Your account is pending admin approval.` |
| 403 | non-admin on student routes | `This action is unauthorized.` |
| 403 | student creates/updates/deletes a course | `You are not allowed to create/update/delete this course` (per action) |
| 404 | missing course, or unpublished course for a student | `Course not found with ID {id}` |
| 404 | missing user id, or id of an admin, on approve | `Student not found with ID {id}` |
| 422 | validation | `Validation Error`, `errors: { field: [messages] }` |

## Auth (unchanged routes; payload changes)

### POST /register
- Body: `name`, `email`, `password`, `password_confirmation`. Any `role`/`status` is ignored.
- 201 `User registered successfully`, `data`: User with `role: "student"`, `status: "pending"`.
- 422 on validation errors.

### POST /login
- 200 `Login successful`, `data: { "user": User, "token": "<plain text token>" }`.
  Pending students can log in.
- 401 `Invalid credentials`.

### POST /logout (auth)
- 200 `Logged out successfully`, `data: null`.

### GET /user (auth)
- 200 `data`: User (now wrapped in the envelope).

## Students (auth, admin only)

### GET /students
- Query: `status` optional, one of `pending`, `approved`; `page` optional.
- 200 `Students retrieved successfully`, `data`: paginated Student list, newest first, admins
  excluded.
- 403 `This action is unauthorized.` for students, checked before validation (so a student with
  an invalid `status` also gets 403); 422 for an admin sending an invalid `status`.

### PATCH /students/{id}/approve
- 200 `Student approved successfully.`, `data`: Student with `status: "approved"`.
  Re-approving an approved student also returns 200.
- 403 for students; 404 if `{id}` doesn't exist or is an admin.

## Courses (auth + approved)

Pending users get the pending 403 on every route below, before any lookup or validation.

### GET /courses
- 200 `Courses retrieved successfully`, paginated Course list, newest first.
  Admin: all courses; student: `is_published = true` only.

### GET /courses/{id}
- 200 `Course retrieved successfully`. Student + unpublished → 404.

### POST /courses (admin)
- Body: `title` (required, ≤255), `description` (nullable), `price` (required, numeric, ≥0),
  `is_published` (boolean, optional). `user_id` in the body is ignored.
- 201 `Course created successfully`. 403 for students. 422 on validation.

### PUT /courses/{id} (admin)
- Same fields, each `sometimes`. 200 `Course updated successfully`. 403 for students. 404, 422.

### DELETE /courses/{id} (admin)
- 200 `Course deleted successfully`, `data: null`. 403 for students. 404.

## Authorization order for course write routes

- POST / PUT: `auth:sanctum` (401) → `approved` (403 pending) → FormRequest `authorize()`
  (`create`/`update` policy, admin only → 403) → validation (422) → course lookup (404, PUT only).
  So a student sending an invalid body gets 403, not 422. The 404-after-422 order for admins is
  unchanged from Task 1.
- DELETE: `auth:sanctum` → `approved` → course lookup (404) → `delete` policy (403).
- `BaseFormRequest::failedAuthorization()` is overridden to throw an `HttpResponseException` built
  with `errorResponse(..., 403)`, keeping the envelope and allowing per-action messages.

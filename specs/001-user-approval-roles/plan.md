# Implementation Plan: LMS User Approval & Course Authorization

**Branch**: `001-user-approval-roles` | **Date**: 2026-11-28 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `specs/001-user-approval-roles/spec.md`

## Summary

Extend the existing Task 1 Laravel API with two roles (admin, student) and an approval status
(pending, approved) on users. Registration always creates a pending student; a route middleware
blocks pending users from all course routes with a clear 403; policies limit course writes and
student management to admins and limit students to published courses. Admins list and approve
students through two new endpoints. API Resources, seed data, tests, README and the Postman
collection are updated. Design decisions are in [research.md](research.md).

## Technical Context

**Language/Version**: PHP ^8.3

**Primary Dependencies**: Laravel framework ^13.17, Laravel Sanctum ^4 (no new dependencies)

**Storage**: SQLite by default (tests use SQLite); MySQL supported

**Testing**: PHPUnit ^12 feature tests (`composer test` / `php artisan test`), `RefreshDatabase`

**Target Platform**: Linux server, JSON REST API

**Project Type**: web-service (Laravel API, no frontend)

**Performance Goals**: no specific targets; small demo/learning LMS. Lists stay paginated (10/page)

**Constraints**: Unified response envelope; additive migrations only; no Breeze/Jetstream/UI;
Task 1 auth endpoints and tests must keep working

**Scale/Scope**: 2 roles, 2 statuses, 2 new endpoints, 5 changed course endpoints, ~3 auth
endpoints with updated payloads

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Gate | Pre-design | Post-design |
|-----------|------|-----------|-------------|
| I. Uniform response contract | All new/changed responses use `ApiResponseTrait` or the exception handler; 403/404 messages defined | PASS | PASS: contracts/api.md lists all outcomes in the envelope; `/api/user` fixed (R10) |
| II. Authenticated & authorized by default | All new routes behind `auth:sanctum`; role rules in Policies; role/status not mass-assignable; allow + deny tests | PASS | PASS: `CoursePolicy`, `UserPolicy`; approval gate as middleware (account-wide rule, R3) |
| III. Validation at the boundary | New input validated by FormRequests on `BaseFormRequest` | PASS | PASS: `ListStudentsRequest`; course requests unchanged |
| IV. Feature-tested behavior | New feature tests for every story + 401/403/404/422; Task 1 tests kept, edited only where rules changed | PASS | PASS: test plan in R9 and the source tree below |
| V. Laravel conventions & simplicity | New migration only; no new packages; no service/repository layers | PASS | PASS: enums + policies + one middleware; no packages |
| Tech & security constraints | Secrets not committed; paginated lists; README + Postman updated | PASS with action | PASS with action: remove the hard-coded token from the Postman collection (research "Security note") |

No violations, so Complexity Tracking is empty.

## Project Structure

### Documentation (this feature)

```text
specs/001-user-approval-roles/
├── plan.md              # This file
├── research.md          # Phase 0: decisions R1–R10
├── data-model.md        # Phase 1: entities, state machine, access matrix, seed data
├── quickstart.md        # Phase 1: validation guide
├── contracts/
│   └── api.md           # Phase 1: endpoint contract
├── checklists/
│   └── requirements.md  # Spec quality checklist
└── tasks.md             # Phase 2 (/speckit-tasks, not created here)
```

### Source Code (repository root)

```text
app/
├── Enums/
│   ├── UserRole.php                      # NEW
│   └── UserStatus.php                    # NEW
├── Http/
│   ├── Controllers/Api/
│   │   ├── AuthController.php            # CHANGED: UserResource output, explicit student/pending
│   │   ├── CourseController.php          # CHANGED: visibleTo scope, admin policies, CourseResource
│   │   └── StudentController.php         # NEW: index, approve
│   ├── Middleware/
│   │   └── EnsureUserIsApproved.php      # NEW (alias `approved`)
│   ├── Requests/
│   │   ├── BaseFormRequest.php           # CHANGED: failedAuthorization() → 403 envelope
│   │   ├── Course/Store|UpdateCourseRequest.php  # CHANGED: authorize() uses CoursePolicy
│   │   └── Student/ListStudentsRequest.php       # NEW
│   └── Resources/
│       ├── UserResource.php              # NEW
│       ├── StudentResource.php           # NEW
│       └── CourseResource.php            # NEW
├── Models/
│   ├── User.php                          # CHANGED: casts, helpers, students() scope
│   └── Course.php                        # CHANGED: visibleTo() scope
└── Policies/
    ├── CoursePolicy.php                  # CHANGED: admin-only writes, published-only view
    └── UserPolicy.php                    # NEW: viewStudents, approve

bootstrap/app.php                         # CHANGED: register `approved` middleware alias
routes/api.php                            # CHANGED: students routes; courses behind `approved`; /user wrapped

database/
├── migrations/<timestamp>_add_role_and_status_to_users_table.php   # NEW
├── factories/UserFactory.php             # CHANGED: role/status defaults, admin(), pending()
└── seeders/DatabaseSeeder.php            # CHANGED: admin, pending, approved, courses

tests/Feature/
├── AuthTest.php                          # CHANGED: role/status assertions, role ignored
├── CourseTest.php                        # CHANGED: acting user becomes admin for writes
├── CourseAuthorizationTest.php           # CHANGED: owner rules → admin vs student rules
├── ApiResponseShapeTest.php              # CHANGED where acting users need a role
├── PendingStudentTest.php                # NEW
├── StudentApprovalTest.php               # NEW
├── PublishedCoursesTest.php              # NEW
├── CoursePolicyTest.php                  # NEW: allow/deny per CoursePolicy rule
└── DatabaseSeederTest.php                # NEW

README.md                                 # CHANGED
Course Management API.postman_collection.json   # CHANGED (token blanked, new folders/requests)
```

**Structure Decision**: Single Laravel project, following its existing layout (`app/Http/...`,
`database/...`, `tests/Feature`). New code goes in standard Laravel locations; there are no new
architectural layers.

## Complexity Tracking

No constitution violations to justify.

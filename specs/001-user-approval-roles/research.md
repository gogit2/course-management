# Research: LMS User Approval & Course Authorization

All Technical Context items were resolvable from the existing codebase; no open
NEEDS CLARIFICATION items remain. Each decision below was checked against the current code
(Laravel ^13.17, Sanctum ^4, PHPUnit ^12, SQLite for tests).

## R1. Storing role and status

- **Decision**: Two string columns on `users`, `role` (`admin` | `student`) and `status`
  (`pending` | `approved`), added by a new migration
  `add_role_and_status_to_users_table`, backed by PHP enums `App\Enums\UserRole` and
  `App\Enums\UserStatus` used as Eloquent casts. Neither column is in `#[Fillable]`.
- **Rationale**: Exactly two fixed roles (FR-001) don't justify a roles table or a permission
  package. Enums give type-safe checks (`$user->isAdmin()`), readable JSON values, and one place
  for the allowed values (also reused by the `status` filter validation). Strings instead of DB
  enum types keep SQLite and MySQL behavior identical.
- **Alternatives considered**: `is_admin` + `approved_at` columns (rejected: the brief asks for an
  explicit status, and two booleans allow meaningless combinations); a `roles` table or
  spatie/laravel-permission (rejected: new dependency and abstraction for two fixed roles,
  constitution V).

## R2. Existing users when the migration runs

- **Decision**: The migration adds `role` with default `student` and `status` with default
  `pending`, then updates every pre-existing row to `status = approved` in the same `up()`.
  `down()` drops both columns.
- **Rationale**: Matches the spec assumption that Task 1 users keep access. The DB default for new
  rows stays `pending`, so registration is safe even if code forgets to set it.
- **Alternatives considered**: Leave existing users pending (rejected: locks current users out
  with no admin to approve until seeding).

## R3. Where each access rule is enforced

- **Decision**:
  - **Approval gate**: new route middleware `EnsureUserIsApproved` (alias `approved`) on the
    course routes. It calls `abort(403, 'Your account is pending admin approval.')` for pending
    users. Admins are always approved, so they pass.
  - **Role rules on courses**: `CoursePolicy` gains `viewAny`, `view`, `create`; `update`/`delete`
    change from owner-only to admin-only. `view` allows admins, or students when the course is
    published.
  - **Student management**: new `UserPolicy` methods `viewStudents` and `approve` (admin only),
    registered automatically by Laravel's policy discovery for `User`.
- **Rationale**: The constitution (II) asks for policies for resource access rules; the
  pending-approval rule applies to the account across a whole route group, not to a single
  resource, so middleware is the natural Laravel fit. It also gives the spec's required behavior
  for free: a pending student opening any course id gets the pending message before any lookup.
- **Alternatives considered**: All checks in policies (rejected: the pending check would have to
  be repeated in every policy method and runs after the course lookup, giving 404 instead of the
  pending message); Gates in `AppServiceProvider` (rejected: policies are the existing pattern).

## R4. 403 rendering in the unified shape

- **Decision**: For course create/update, the policy check moves into the FormRequest
  `authorize()` (Store/UpdateCourseRequest), so it runs before validation. `BaseFormRequest`
  overrides `failedAuthorization()` to throw an `HttpResponseException` with
  `errorResponse(message, 403)`. The same applies to the student list: `ListStudentsRequest`
  `authorize()` calls `UserPolicy::viewStudents`, so a student sending an invalid `?status=` gets
  403, not 422. Course list, show, delete and student approve keep the existing controller pattern
  `if ($request->user()->cannot(...)) return ...;`. The middleware uses `abort(403, $message)`.
- **Rationale**: Verified in `vendor/laravel/framework/.../Exceptions/Handler.php`: `render()` calls
  `prepareException()` (which converts `AuthorizationException` to `AccessDeniedHttpException`)
  before the render callbacks, so the handler in `bootstrap/app.php` already renders any 403
  `HttpException` with its message in the `{success, message, data, errors}` shape.
- **Alternatives considered**: A custom exception class (rejected: unnecessary).

## R5. Hiding unpublished courses from students

- **Decision**: A local scope `Course::scopeVisibleTo(User $user)` adds
  `where('is_published', true)` for non-admins. `index` and `findCourse` both use it, so a student
  requesting an unpublished id gets the existing 404 "Course not found with ID {id}".
  The controller also checks `CoursePolicy::viewAny` in `index` and `CoursePolicy::view` in `show`
  as a second layer (a denied `view` returns the same 404), so the rule is expressed in and checked
  through the policy, as constitution II requires.
- **Rationale**: One rule for list and show; a 404 doesn't reveal that a draft exists (FR-015).
- **Alternatives considered**: A global scope (rejected: hides rows from admins and seeders
  implicitly); returning 403 for unpublished (rejected: reveals existence).

## R6. API Resources

- **Decision**: Introduce `UserResource` (id, name, email, role, status, created_at),
  `StudentResource` (id, name, email, status, created_at) and `CourseResource` (existing course
  fields). Paginated lists use `$paginator->through(fn ($m) => new XResource($m))` inside
  `successResponse`, so the current paginator shape (`data.data`, `data.total`, links, …) that Task 1
  tests and clients rely on doesn't change.
- **Rationale**: FR-022 and the brief's deliverables ("Updated API Resources"); Task 1 had none, so
  they are added once, minimally. `through()` avoids the different `data/links/meta` envelope that
  `Resource::collection()` would introduce.
- **Alternatives considered**: `ResourceCollection` responses (rejected: changes the existing
  paginated JSON shape and breaks Task 1 tests); no resources (rejected: role/status must be shown
  consistently and password data hidden).

## R7. Registration ignores role and status

- **Decision**: `AuthController::register` keeps creating the user from explicit `name`, `email`,
  `password` fields only; role and status are not fillable and come from the column defaults
  (`student`, `pending`), also set explicitly on the model for clarity. `RegisterRequest` doesn't
  validate `role`/`status`: extra input is silently ignored rather than rejected.
- **Rationale**: FR-003/FR-004; ignoring (not 422-ing) extra fields matches the brief's example and
  Laravel's normal treatment of unvalidated input.
- **Alternatives considered**: Reject requests that contain `role` with 422 (rejected: the brief
  only requires that the role can't be chosen; either passes, ignoring is simpler).

## R8. Student list filter and pagination

- **Decision**: `GET /api/students?status=pending|approved`, validated by a new
  `ListStudentsRequest` (`status` → `nullable|in:pending,approved`), ordered newest first,
  paginated 10 per page like courses.
- **Rationale**: FR-007–FR-009; consistent with the course list.

## R9. Test data setup

- **Decision**: `UserFactory` default state becomes Student / Approved, with new states `admin()`
  and `pending()`. Task 1 course tests that create, update or delete courses switch their acting
  user to `User::factory()->admin()`; owner-only tests in `CourseAuthorizationTest` are rewritten
  as admin-vs-student tests (the behavior they tested is intentionally replaced by FR-017).
- **Rationale**: Keeps most Task 1 tests unchanged (approved students still list and view
  courses); only tests whose rule changed are edited, as allowed by FR-027.

## R10. Out-of-scope fix for constitution compliance

- **Decision**: The existing `GET /api/user` closure route returns the raw user, breaking
  constitution principle I. Wrap it with `successResponse(new UserResource(...))`.
- **Rationale**: Small, already touched by adding role/status to user output.

## Security note

`Course Management API.postman_collection.json` (tracked in git) contains a hard-coded value in the
`auth_token_cm` collection variable. It looks like a real Sanctum token. The collection update
should blank it, and that token should be revoked if it was ever issued in a shared environment.

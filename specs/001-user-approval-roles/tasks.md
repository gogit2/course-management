---

description: "Task list for LMS User Approval & Course Authorization"
---

# Tasks: LMS User Approval & Course Authorization

**Input**: Design documents from `specs/001-user-approval-roles/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api.md, quickstart.md

**Tests**: REQUIRED. Spec FR-027 and constitution principle IV (NON-NEGOTIABLE) require PHPUnit
feature tests in `tests/Feature`. In each story, write the tests first and confirm they fail, then
implement. Every response assertion MUST check the envelope `success`/`message`/`data`/`errors`, not
only the status code.

**Organization**: Tasks are grouped by user story (US1–US5 from spec.md). US3 also contains the
course-test migration needed because students now see published courses only.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies on incomplete tasks)
- **[Story]**: US1–US5 as in spec.md
- Paths are relative to the repository root (single Laravel project)

## Conventions for every task

- Build responses only through `App\Traits\ApiResponseTrait` (`successResponse`, `errorResponse`,
  `notFoundResponse`); never call `response()->json()` in controllers.
- Never edit existing migrations; never make `role` or `status` mass-assignable.
- Run `./vendor/bin/pint` on touched PHP files before finishing a phase.
- Run `php artisan test` at every checkpoint; Task 1 tests not listed for change must still pass
  unmodified.

---

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: Confirm a green baseline before changing anything

- [X] T001 Create and switch to the git branch `001-user-approval-roles` from `main` (do not commit unrelated untracked files such as `package-lock.json` or the task PDF)
- [X] T002 Run `php artisan test` on the unchanged code and record the result as the Task 1 baseline (all tests in `tests/Feature/*.php` and `tests/Unit/*.php` expected to pass; if any fail, stop and report before continuing)

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Role/status storage, model helpers, factories, resources and request-level 403 rendering that every story uses

**⚠️ CRITICAL**: No user story work can begin until this phase is complete

- [X] T003 [P] Create backed enum `App\Enums\UserRole: string` with cases `Admin = 'admin'` and `Student = 'student'` in `app/Enums/UserRole.php`
- [X] T004 [P] Create backed enum `App\Enums\UserStatus: string` with cases `Pending = 'pending'` and `Approved = 'approved'` in `app/Enums/UserStatus.php`
- [X] T005 Create migration via `php artisan make:migration add_role_and_status_to_users_table` in `database/migrations/<timestamp>_add_role_and_status_to_users_table.php`: `up()` adds `role` string default `'student'` after `password`, `status` string default `'pending'` after `role`, and an index on `['role', 'status']`, then runs `DB::table('users')->update(['status' => 'approved'])` so pre-existing users keep access; `down()` drops the index and both columns. Do not edit any existing migration
- [X] T006 Update `app/Models/User.php`: keep `#[Fillable(['name', 'email', 'password'])]` unchanged (role/status must NOT be fillable); add casts `'role' => UserRole::class`, `'status' => UserStatus::class`; add `protected $attributes = ['role' => 'student', 'status' => 'pending'];`; add helpers `isAdmin()`, `isStudent()`, `isApproved()`, `isPending()`, `approve(): void` (sets status Approved and saves) and local scope `scopeStudents($query)` (`where('role', UserRole::Student)`) (depends on T003, T004)
- [X] T007 Update `database/factories/UserFactory.php`: default state adds `'role' => UserRole::Student` and `'status' => UserStatus::Approved`; add states `admin()` (role Admin, status Approved) and `pending()` (status Pending) (depends on T003, T004)
- [X] T008 [P] Create `App\Http\Resources\UserResource` in `app/Http/Resources/UserResource.php` returning `id`, `name`, `email`, `role` (enum `->value`), `status` (enum `->value`), `created_at`; never password or remember_token
- [X] T009 [P] Create `App\Http\Resources\CourseResource` in `app/Http/Resources/CourseResource.php` returning `id`, `user_id`, `title`, `description`, `price`, `is_published`, `created_at`, `updated_at` (same keys and casts the API returns today)
- [X] T010 Override `failedAuthorization()` in `app/Http/Requests/BaseFormRequest.php` to throw `new HttpResponseException($this->errorResponse($this->authorizationMessage(), 403))`, with a protected `authorizationMessage(): string` defaulting to `'This action is unauthorized.'` that subclasses can override
- [X] T011 Run `php artisan migrate:fresh` and `php artisan test`; all Task 1 tests must still pass (the factory default is an approved student, so behavior is unchanged at this point)

**Checkpoint**: Schema, enums, model helpers, factories and resources are ready; Task 1 suite still green

---

## Phase 3: User Story 1 - New registrants become pending students with no course access (Priority: P1) 🎯 MVP

**Goal**: Registration always creates Student/Pending (ignores any `role`/`status`), pending students can log in, and every course route returns 403 `Your account is pending admin approval.`

**Independent Test**: Register (including with `"role": "admin"`, `"status": "approved"`), log in, call `GET /api/courses` and `GET /api/courses/{id}` and get 403 with the pending message; login works.

### Tests for User Story 1 ⚠️ write first, confirm they fail

- [X] T012 [P] [US1] Add tests to `tests/Feature/AuthTest.php`: `test_registered_user_is_pending_student` (response `data.role = 'student'`, `data.status = 'pending'`, DB row matches); `test_register_ignores_role_and_status_from_request` (send `role: admin`, `status: approved` → stored and returned as student/pending); `test_login_returns_role_and_status` (`data.user.role`, `data.user.status` present, `data.user.password` missing). Keep all existing AuthTest tests unchanged
- [X] T013 [P] [US1] Create `tests/Feature/PendingStudentTest.php` (RefreshDatabase): pending student (`User::factory()->pending()`) can log in via `POST /api/login` with password `password` and receives a token; `GET /api/courses` → 403 with `success=false`, `message='Your account is pending admin approval.'`, `data=null`, `errors=null`; `GET /api/courses/{existing id}` → same 403 (not 404); `GET /api/courses/999` → same 403; `POST /api/courses` with a valid body → same 403 and no course created; pending student can still `POST /api/logout`; an approved student (factory default) gets 200 on `GET /api/courses`

### Implementation for User Story 1

- [X] T014 [US1] Create middleware `App\Http\Middleware\EnsureUserIsApproved` in `app/Http/Middleware/EnsureUserIsApproved.php`: if `$request->user()?->isPending()` then `abort(403, 'Your account is pending admin approval.')`, else `$next($request)`
- [X] T015 [US1] Register alias `'approved' => EnsureUserIsApproved::class` in the `withMiddleware` callback in `bootstrap/app.php` via `$middleware->alias([...])`; don't change the existing exception handler
- [X] T016 [US1] In `routes/api.php`, nest `Route::apiResource('courses', CourseController::class)` inside `Route::middleware('approved')->group(...)` within the existing `auth:sanctum` group; leave `/logout` outside the `approved` group. Replace the `/user` closure with `Route::get('/user', [AuthController::class, 'me'])` inside the `auth:sanctum` group (outside `approved`)
- [X] T017 [US1] Update `app/Http/Controllers/Api/AuthController.php`: `register` keeps creating with only `name`, `email`, `password` and returns `new UserResource($user)` (role/status come from model defaults); `login` returns `['user' => new UserResource($user), 'token' => $token]`; add `me(Request $request)` returning `successResponse(new UserResource($request->user()), 'User retrieved successfully')`. Do not add `role`/`status` to `RegisterRequest` rules (`app/Http/Requests/Auth/RegisterRequest.php` stays unchanged)
- [X] T018 [US1] Run `php artisan test --filter='AuthTest|PendingStudentTest|ApiResponseShapeTest'`; all pass

**Checkpoint**: US1 works on its own: new users are pending and locked out of courses with a clear message

---

## Phase 4: User Story 2 - Admin reviews and approves students (Priority: P1)

**Goal**: Admin lists students (id, name, email, status, created_at), optionally filtered by status, paginated, admins excluded; admin approves a student; non-admins get 403

**Independent Test**: As `User::factory()->admin()`, `GET /api/students?status=pending`, `PATCH /api/students/{id}/approve`, then that student's `GET /api/courses` returns 200.

### Tests for User Story 2 ⚠️ write first, confirm they fail

- [X] T019 [US2] Create `tests/Feature/StudentApprovalTest.php` (RefreshDatabase) covering: admin lists students, getting 200 with message `Students retrieved successfully`, items with exactly `id`, `name`, `email`, `status`, `created_at`, no admin accounts listed, paginated 10 per page (`data.data`, `data.total`), newest first; `?status=pending` returns only pending and `?status=approved` only approved; `?status=banned` gives 422 `Validation Error` with `errors.status`; admin approves pending student, getting 200 with `message='Student approved successfully.'`, `data.status='approved'`, DB status approved; re-approving an approved student gives 200 and stays approved; approve id 999 gives 404 `Student not found with ID 999`; approve an admin's id gives 404; approved student and pending student each get 403 on `GET /api/students` and on `PATCH /api/students/{id}/approve` with the target's status unchanged; guest gets 401 on both; after approval the same student gets 200 on `GET /api/courses` (FR-010, SC-005)

### Implementation for User Story 2

- [X] T020 [P] [US2] Create `App\Http\Resources\StudentResource` in `app/Http/Resources/StudentResource.php` returning exactly `id`, `name`, `email`, `status` (enum `->value`), `created_at`
- [X] T021 [P] [US2] Create `App\Http\Requests\Student\ListStudentsRequest` extending `App\Http\Requests\BaseFormRequest` in `app/Http/Requests/Student/ListStudentsRequest.php` with `authorize()` returning `$this->user()->can('viewStudents', User::class)` (admin check before validation, so students get 403, not 422) and rules `'status' => ['nullable', Rule::enum(UserStatus::class)]` (accepts only `pending` and `approved`)
- [X] T022 [P] [US2] Create `App\Policies\UserPolicy` in `app/Policies/UserPolicy.php` with `viewStudents(User $user): bool` and `approve(User $user): bool`, both `return $user->isAdmin();`. Neither takes a target model, so the check can run before the student lookup. Call them with `can('viewStudents', User::class)` and `can('approve', User::class)`; Laravel auto-discovers the policy for `App\Models\User`
- [X] T023 [US2] Create `App\Http\Controllers\Api\StudentController` in `app/Http/Controllers/Api/StudentController.php` using `ApiResponseTrait`: `index(ListStudentsRequest $request)` (admin check already done by the request) returns `User::students()->when($request->validated('status'), fn ($q, $s) => $q->where('status', $s))->latest()->paginate(10)->through(fn ($u) => new StudentResource($u))` in `successResponse(..., 'Students retrieved successfully')`; `approve(Request $request, $id)` checks `$request->user()->cannot('approve', User::class)` first (403 `This action is unauthorized.`), then finds `User::students()->find($id)`; if missing returns `notFoundResponse('Student', $id)`; calls `$student->approve()` and returns `successResponse(new StudentResource($student), 'Student approved successfully.')` (depends on T020–T022)
- [X] T024 [US2] Add to `routes/api.php` inside the `auth:sanctum` group (NOT inside `approved`, though admins pass it anyway): `Route::get('/students', [StudentController::class, 'index'])` and `Route::patch('/students/{id}/approve', [StudentController::class, 'approve'])`
- [X] T025 [US2] Run `php artisan test --filter=StudentApprovalTest` then the full suite; all pass

**Checkpoint**: US1 + US2 give the minimum viable workflow: register → pending → admin approves → access

---

## Phase 5: User Story 3 - Approved students see only published courses, read-only (Priority: P2)

**Goal**: Students list and view only `is_published = true` courses; an unpublished id returns 404; admins see everything. Course output uses `CourseResource`.

**Independent Test**: With one published and one unpublished course, an approved student's list contains only the published one, and opening the unpublished id returns 404.

### Tests for User Story 3 ⚠️ write first, confirm they fail

- [X] T026 [P] [US3] Create `tests/Feature/PublishedCoursesTest.php` (RefreshDatabase): approved student, given published A and unpublished B, gets a list (`data.data`) containing A's id and not B's, `data.total = 1`; `GET /api/courses/{A}` gives 200 with `data.id`; `GET /api/courses/{B}` gives 404 `Course not found with ID {B}`; admin list contains both A and B (`data.total = 2`); admin `GET /api/courses/{B}` gives 200
- [X] T027 [US3] Update Task 1 course tests that rely on seeing random `is_published` values, so they act as an admin (behavior under test, listing, ordering, CRUD and validation, is now admin behavior): in `tests/Feature/CourseTest.php` change `setUp()` to `User::factory()->admin()->create()`; in `tests/Feature/ApiResponseShapeTest.php` use `User::factory()->admin()->create()` in `test_course_success_responses` and `test_validation_responses_on_every_form_request`; in `tests/Feature/CourseAuthorizationTest.php` `setUp()` add `'is_published' => true` to the course factory attributes, so the owner (an approved student) can still see it until US4 rewrites this file. Change nothing else in those tests

### Implementation for User Story 3

- [X] T028 [US3] Add local scope `scopeVisibleTo(Builder $query, User $user)` to `app/Models/Course.php`: no-op for `$user->isAdmin()`, otherwise `where('is_published', true)`
- [X] T029 [US3] Add to `app/Policies/CoursePolicy.php`: `viewAny(User $user): bool` → `$user->isAdmin() || $user->isApproved()`; `view(User $user, Course $course): bool` → `$user->isAdmin() || ($user->isApproved() && $course->is_published)`. Leave `update`/`delete` as they are for now (changed in US4)
- [X] T030 [US3] Update `app/Http/Controllers/Api/CourseController.php`: `index` uses `Course::query()->visibleTo($request->user())->latest()->paginate(10)->through(fn ($c) => new CourseResource($c))`; `findCourse($id, User $user)` uses `Course::visibleTo($user)->find($id)` (404 via `notFoundResponse('Course', $id)` when null); `show`, `update`, `destroy` pass `$request->user()` (add `Request $request` to `show`); wrap single-course responses in `new CourseResource($course)` for `show`, `store`, `update`
- [X] T031 [US3] Run the full suite `php artisan test`; all pass

**Checkpoint**: Students see published courses only; admins see all

---

## Phase 6: User Story 4 - Admin manages all courses (Priority: P2)

**Goal**: Only admins can create, update and delete courses (any course, any creator); students get 403 before validation; course validation from Task 1 is unchanged

**Independent Test**: Admin creates, updates and deletes a course created by another admin (200/201); an approved student gets 403 on POST/PUT/DELETE, including with an invalid body, and data is unchanged.

### Tests for User Story 4 ⚠️ write first, confirm they fail

- [X] T032 [US4] Rewrite `tests/Feature/CourseAuthorizationTest.php` to replace the Task 1 owner-only rule (intentionally replaced by FR-017): `setUp()` creates `$this->admin = User::factory()->admin()->create()` and a course owned by a *different* admin. Tests: admin can update another admin's course (200, title changed); admin can delete another admin's course (200, model missing); admin can create a course (201, `data.user_id` = acting admin); approved student cannot create (403, `success=false`, message `You are not allowed to create courses`, no row created); approved student cannot update (403, message `You are not allowed to update this course`, title/price unchanged); approved student cannot delete (403, message `You are not allowed to delete this course`, model exists); approved student with an invalid body (`price: 'abc'`) on POST and PUT gets 403 not 422; keep `test_guest_cannot_update_or_delete_course` (401)
- [X] T033 [US4] Update `test_course_not_found_and_forbidden_responses` in `tests/Feature/ApiResponseShapeTest.php`: the acting user stays an approved student (factory default) and the course is `Course::factory()->create(['is_published' => true])`, so the 403 on DELETE comes from the admin-only rule; the 404 on `/api/courses/999` stays as is

### Implementation for User Story 4

- [X] T034 [US4] Update `app/Policies/CoursePolicy.php`: add `create(User $user): bool` → `$user->isAdmin()`; change `update` and `delete` to `return $user->isAdmin();` (remove owner comparison and update the doc comments)
- [X] T035 [P] [US4] Update `app/Http/Requests/Course/StoreCourseRequest.php`: `authorize()` returns `$this->user()->can('create', Course::class)`; override `authorizationMessage()` to return `'You are not allowed to create courses'`. Keep rules exactly: `'title' => 'required|string|max:255'`, `'description' => 'nullable|string'`, `'price' => 'required|numeric|min:0'`, `'is_published' => 'boolean'`
- [X] T036 [P] [US4] Update `app/Http/Requests/Course/UpdateCourseRequest.php`: `authorize()` returns `$this->user()->isAdmin()` (equivalent to `CoursePolicy::update` for every course, and doesn't need the course lookup, so 403 happens before 422 and 404); override `authorizationMessage()` to return `'You are not allowed to update this course'`. Keep rules exactly: `'title' => 'sometimes|required|string|max:255'`, `'description' => 'sometimes|nullable|string'`, `'price' => 'sometimes|required|numeric|min:0'`, `'is_published' => 'sometimes|boolean'`
- [X] T037 [US4] In `app/Http/Controllers/Api/CourseController.php` keep the `cannot('update', $course)` check in `update` (defense in depth) and the `cannot('delete', $course)` check in `destroy` with message `You are not allowed to delete this course`; `store` keeps `$request->user()->courses()->create($request->validated())` so `user_id` is never taken from input
- [X] T038 [US4] Run the full suite `php artisan test`; all pass

**Checkpoint**: Course writes are admin-only; all course stories are complete

---

## Phase 7: User Story 5 - Ready-to-test demo data and documentation (Priority: P3)

**Goal**: `php artisan migrate:fresh --seed` produces the demo accounts and courses; README and Postman collection document the full workflow

**Independent Test**: Fresh `migrate:fresh --seed`, then log in as each seeded account and walk through quickstart.md section 3.

- [X] T039 [US5] Rewrite `database/seeders/DatabaseSeeder.php` (remove the `Test User` seed): create admin `Admin` / `admin@example.com` / password `password` with `role` admin and `status` approved; pending student `Pending Student` / `pending@example.com` / `password` (student, pending); approved student `Approved Student` / `student@example.com` / `password` (student, approved); at least 3 published and 2 unpublished courses owned by the admin via `Course::factory()->for($admin)`. Set role/status with `forceFill` or factory states (`admin()`, `pending()`), never via fillable
- [X] T040 [US5] Add a test `tests/Feature/DatabaseSeederTest.php` that runs `$this->seed()` and asserts: the three accounts exist with the expected role/status, at least one published and one unpublished course exist, and `POST /api/login` with `admin@example.com` / `password` succeeds
- [X] T041 [P] [US5] Update `README.md` (keep the existing Response Format section): fix "Laravel 11" to match `composer.json` (Laravel 13); sections Installation, Environment (`cp .env.example .env`, `php artisan key:generate`), Database (SQLite default / MySQL), Migration & Seeding (`php artisan migrate:fresh --seed`), Authentication (Sanctum bearer tokens), Roles (Admin, Student), Student Approval workflow (Register → Pending → Admin Approval → Approved → Access Published Courses), Admin Test Account and Test Accounts (table of the three seeded accounts, marked demo-only), Running Tests (`php artisan test`), API Endpoints table including `GET /api/students`, `PATCH /api/students/{id}/approve` and the role column for each course endpoint, plus the 403 pending example response from `specs/001-user-approval-roles/contracts/api.md`
- [X] T042 [P] [US5] Update `Course Management API.postman_collection.json` (edit, don't recreate): set the `auth_token_cm` variable value to `""` (remove the hard-coded token) and add variables `admin_token`, `student_token`, `pending_token`, `student_id`; organize folders `Authentication` (Register, Login, Logout), `Admin — Students` (List Students with `?status=pending`, Approve Student `PATCH {{base_url}}/students/{{student_id}}/approve`), `Admin — Courses` (List, Show, Create, Update, Delete using `{{admin_token}}`), `Student` (List Courses, Show Course using `{{student_token}}`), and `Refused Cases` (Pending Student → GET /courses → 403 with `{{pending_token}}`; Student → Create/Update/Delete Course → 403 with `{{student_token}}`). Remove the Task 1 `Search Courses` (`?search=`) and `Filter Published Courses` (`?published=`) requests: the API doesn't support those parameters (they're silently ignored) and they aren't in `contracts/api.md`. Validate it is still valid JSON with `python3 -m json.tool`

**Checkpoint**: A reviewer can reproduce the end-to-end scenario from README and Postman alone

---

## Phase 8: Polish & Cross-Cutting Concerns

- [X] T043 Run `./vendor/bin/pint` over `app/`, `database/`, `routes/`, `tests/`, `bootstrap/app.php` and commit-ready formatting fixes only
- [X] T044 Run `php artisan migrate:fresh --seed` and `php artisan test`; every test passes. Report the real pass/fail counts and paste any failures verbatim; don't mark this task done on failures
- [X] T045 Walk through `specs/001-user-approval-roles/quickstart.md` section 3 against `php artisan serve` (curl), confirming each of the 11 expected outcomes, and record any deviation
- [X] T046 Review every changed file against `.specify/memory/constitution.md` principles I–V (envelope on all responses incl. `/api/user`, no mass-assignable role/status, FormRequests on new input, allow + deny tests per rule, no new dependencies, no edited old migrations) and fix gaps

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: none
- **Foundational (Phase 2)**: after Setup; BLOCKS all stories
- **US1 (Phase 3)**: after Foundational
- **US2 (Phase 4)**: after Foundational; its final assertion (approved student reaches courses) relies on the `approved` middleware from US1 (T014–T016), so implement US1 first or accept that check passes trivially without it
- **US3 (Phase 5)**: after Foundational; independent of US1/US2
- **US4 (Phase 6)**: after US3 (T027 moves Task 1 course tests to admin, and T030 changes the same controller)
- **US5 (Phase 7)**: after US1–US4 (seed data and docs describe the final behavior); T040–T042 can run in parallel
- **Polish (Phase 8)**: after all stories

### Within Each Story

- Tests first, and they must fail → models/scopes → policies/requests/resources → controller → routes → run tests
- Same-file tasks are sequential: `routes/api.php` (T016, T024), `CourseController.php` (T030, T037), `CoursePolicy.php` (T029, T034), `ApiResponseShapeTest.php` (T027, T033)

### Parallel Opportunities

- Phase 2: T003 ∥ T004, then T008 ∥ T009 ∥ T010 alongside T006/T007
- US1: T012 ∥ T013
- US2: T020 ∥ T021 ∥ T022
- US3: T026 ∥ T027
- US4: T035 ∥ T036 (after T034)
- US5: T041 ∥ T042

---

## Parallel Example: User Story 2

```bash
Task: "Create StudentResource in app/Http/Resources/StudentResource.php"
Task: "Create ListStudentsRequest in app/Http/Requests/Student/ListStudentsRequest.php"
Task: "Create UserPolicy in app/Policies/UserPolicy.php"
# then, sequentially:
Task: "Create StudentController in app/Http/Controllers/Api/StudentController.php"
Task: "Add /students routes in routes/api.php"
```

---

## Implementation Strategy

### MVP First

1. Phase 1 + Phase 2
2. Phase 3 (US1): the security baseline, so nobody new gets course access
3. Phase 4 (US2): without it US1 locks every new student out, so ship US1 + US2 together as the MVP
4. **STOP and VALIDATE** with quickstart steps 1–7

### Incremental Delivery

1. MVP (US1 + US2) → validate
2. US3 → published-only visibility → validate
3. US4 → admin-only course writes → validate
4. US5 → seed data, README, Postman → full quickstart run
5. Polish

---

## Notes

- Task 1 tests changed on purpose: `CourseTest` (acting user → admin), `ApiResponseShapeTest` (acting user → admin in two tests; forbidden case re-based), `CourseAuthorizationTest` (owner rule → admin rule). No Task 1 test is deleted without replacement.
- Never report a test run as passing unless it was actually run and passed.
- Commit after each phase checkpoint with a focused message.

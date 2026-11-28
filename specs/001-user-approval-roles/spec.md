# Feature Specification: LMS User Approval & Course Authorization

**Feature Branch**: `001-user-approval-roles`

**Created**: 2026-11-28

**Status**: Draft

**Input**: User description: "from Task-2-LMS-User-Approval-Course-Authorization.pdf" — extend the
existing Course Management API (Task 1) with two roles (Admin, Student), an admin approval workflow
for newly registered students, and role/status-based access to courses.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - New registrants become pending students with no course access (Priority: P1)

A new person registers. Their account is always created as a Student awaiting approval, whatever
they send in the registration request. They can log in, but any attempt to see courses is refused
with a clear message telling them their account is waiting for admin approval.

**Why this priority**: This is the security foundation of the feature. Without it, anyone could
register (or register as an admin) and immediately see course content.

**Independent Test**: Register a new user (including one that tries to send `role: admin`), log
in, request the course list and a single course, and confirm both requests are refused with the
"pending approval" message while login still succeeds.

**Acceptance Scenarios**:

1. **Given** no account exists for an email, **When** a visitor registers with name, email, and
   password, **Then** the account is created with role Student and status Pending, and the response
   shows that role and status.
2. **Given** a visitor registers and includes a role of "admin" (or any role) in the request,
   **When** the account is created, **Then** it is still a Student with status Pending.
3. **Given** a visitor registers and includes a status of "approved", **When** the account is
   created, **Then** its status is still Pending.
4. **Given** a pending student, **When** they log in with correct credentials, **Then** login
   succeeds and they receive an access token.
5. **Given** a logged-in pending student, **When** they request the course list or any single
   course, **Then** the request is refused as forbidden with the message
   "Your account is pending admin approval." in the standard response format.

---

### User Story 2 - Admin reviews and approves students (Priority: P1)

An admin, using a pre-provisioned admin account, sees the list of registered students with each
student's status, can tell pending from approved students, and approves a pending student. From
that moment the student can access courses.

**Why this priority**: Without approval, Story 1 locks every student out permanently; together
they form the minimum viable workflow.

**Independent Test**: Log in as the seeded admin, list students, approve a pending student, then
log in as that student and confirm the course list is now available.

**Acceptance Scenarios**:

1. **Given** a logged-in admin and several students with mixed statuses, **When** the admin lists
   students, **Then** each student is shown with id, name, email, status, and registration date,
   and no admins appear in the list.
2. **Given** a logged-in admin, **When** they list students filtered by status (pending or
   approved), **Then** only students with that status are returned.
3. **Given** a logged-in admin and a pending student, **When** the admin approves that student,
   **Then** the student's status becomes Approved and the response confirms with
   "Student approved successfully." and the updated student details.
4. **Given** a student was just approved, **When** that student requests the course list, **Then**
   the request succeeds.
5. **Given** a logged-in student (pending or approved), **When** they try to list students or
   approve any student, **Then** the request is refused as forbidden.
6. **Given** a logged-in admin, **When** they try to approve an id that does not exist or belongs
   to an admin, **Then** the request fails with "not found".

---

### User Story 3 - Approved students see only published courses, read-only (Priority: P2)

An approved student can browse the course list and open individual courses, but only courses that
are published. They cannot create, update, or delete any course.

**Why this priority**: Delivers the actual learner value once the approval gate is in place, and
protects unpublished (draft) content.

**Independent Test**: With one published and one unpublished course, log in as an approved student,
list courses and open each by id; then attempt create, update, and delete.

**Acceptance Scenarios**:

1. **Given** published Course A and unpublished Course B, **When** an approved student lists
   courses, **Then** Course A is listed and Course B is not.
2. **Given** an approved student, **When** they open published Course A by id, **Then** its details
   are returned.
3. **Given** an approved student, **When** they open unpublished Course B by id, **Then** the
   request fails with "not found" (the draft's existence is not revealed).
4. **Given** an approved student, **When** they try to create, update, or delete any course,
   **Then** each request is refused as forbidden and no data changes.

---

### User Story 4 - Admin manages all courses (Priority: P2)

An admin can list and view every course, published or not, and is the only role that can create,
update, and delete courses.

**Why this priority**: Course management already exists from Task 1; this story moves it under
admin control rather than adding new capability.

**Independent Test**: Log in as admin, list courses (both published and unpublished appear), create
a course, update it, delete it.

**Acceptance Scenarios**:

1. **Given** published and unpublished courses, **When** an admin lists courses, **Then** both
   appear.
2. **Given** an unpublished course, **When** an admin opens it by id, **Then** its details are
   returned.
3. **Given** a logged-in admin, **When** they create a course with valid data, **Then** it is
   created and returned.
4. **Given** any existing course, including one created by a different admin, **When** an admin
   updates or deletes it, **Then** the change succeeds.
5. **Given** a logged-in admin, **When** they create or update a course with a missing title,
   a non-numeric price, or a non-boolean published flag, **Then** the request fails with a
   validation error listing the problem fields.

---

### User Story 5 - Ready-to-test demo data and documentation (Priority: P3)

A reviewer resets and seeds the database and immediately has an admin account, a pending student,
an approved student, and a mix of published and unpublished courses. The README and the shared API
request collection explain the roles, the approval workflow, the test accounts, and every endpoint
including the refused cases.

**Why this priority**: Needed for evaluation and onboarding, but adds no runtime behavior.

**Independent Test**: Reset and seed a fresh database, then use the documented accounts to walk
through the end-to-end scenario (register → refused → admin approves → published courses only).

**Acceptance Scenarios**:

1. **Given** a freshly reset and seeded database, **When** the reviewer logs in with the
   documented admin credentials, **Then** login succeeds with an admin, approved account.
2. **Given** the seeded data, **When** the reviewer logs in as the documented pending and approved
   students, **Then** each behaves as described in Stories 1 and 3.
3. **Given** the updated request collection, **When** the reviewer runs the refused-case requests
   (pending student lists courses; student creates, updates, deletes a course), **Then** each
   returns forbidden.

---

### Edge Cases

- Approving a student who is already approved: succeeds without error and leaves them approved
  (idempotent).
- Approving with a non-existent id, or the id of an admin: "not found".
- Student list request with an unknown status filter value: validation error.
- Unauthenticated requests to any protected endpoint (students, courses, logout): "unauthenticated"
  in the standard response format.
- A pending student opening a specific course id that exists: refused with the pending-approval
  message (not "not found"), so the student understands why.
- Existing users created before this feature (Task 1 data): handled by the data migration
  described in the Assumptions.
- A student tries to change their own role or status through any endpoint: no endpoint allows it;
  role and status are never taken from user input.
- Course create/update validation failures by an admin: validation error with per-field messages.

## Requirements *(mandatory)*

### Functional Requirements

**Roles & registration**

- **FR-001**: The system MUST support exactly two roles: Admin and Student.
- **FR-002**: The system MUST support exactly two approval statuses: Pending and Approved, and every
  user MUST have one.
- **FR-003**: Registration MUST always create a Student with status Pending, and MUST ignore any role
  or status supplied in the request.
- **FR-004**: There MUST be no way for a user to create an admin account, become an admin, or change
  their own role or status through the API.
- **FR-005**: Registration, login, and logout MUST keep working as in Task 1; pending students MUST
  be able to log in and log out.
- **FR-006**: User details returned by registration and login MUST include the user's role and
  status, and MUST NOT include password data.

**Student approval**

- **FR-007**: Admins MUST be able to list students, each with id, name, email, status, and
  registration date. Admin accounts MUST NOT appear in this list.
- **FR-008**: Admins MUST be able to filter the student list by status (pending, approved).
- **FR-009**: The student list MUST be paginated.
- **FR-010**: Admins MUST be able to approve a student by id, changing their status from Pending to
  Approved, with the confirmation message "Student approved successfully." and the updated student.
- **FR-011**: Approving an already-approved student MUST succeed and leave the status Approved.
- **FR-012**: Listing and approving students MUST be refused (forbidden) for any non-admin user.

**Course access**

- **FR-013**: A pending student MUST be refused (forbidden) on all course endpoints with the message
  "Your account is pending admin approval."
- **FR-014**: An approved student MUST be able to list courses and view a single course, limited to
  published courses only.
- **FR-015**: An approved student requesting an unpublished course by id MUST receive "not found".
- **FR-016**: Admins MUST be able to list and view all courses, published and unpublished.
- **FR-017**: Only admins MUST be able to create, update, and delete courses; students (any status)
  MUST be refused (forbidden). Any admin MAY update or delete any course, replacing the Task 1
  owner-only rule.
- **FR-018**: Course validation from Task 1 MUST be preserved: title required, description optional,
  price numeric, published flag boolean; failures return a validation error with per-field messages.
- **FR-019**: The course list MUST remain paginated.

**Enforcement & responses**

- **FR-020**: All role and status rules MUST be enforced by the server on every request, not by any
  client.
- **FR-021**: Every response, success or error (unauthenticated, forbidden, not found, validation,
  server error), MUST use the existing unified response format (`success`, `message`, `data`,
  `errors`).
- **FR-022**: User and course data returned by the API MUST be presented in a consistent, defined
  shape across all endpoints.

**Data, demo data & documentation**

- **FR-023**: Storing role and status MUST be done through new, additive database changes; existing
  schema change files MUST NOT be edited.
- **FR-024**: Resetting and seeding the database MUST produce at least: one admin (Approved) with
  known demo credentials, one pending student, one approved student, and several courses including
  at least one published and one unpublished.
- **FR-025**: The README MUST document installation, environment setup, database setup, reset and
  seed, authentication, roles, the approval workflow, the admin and student test accounts, running
  tests, and the endpoints.
- **FR-026**: The existing API request collection MUST be updated (not replaced) with grouped
  requests for authentication, admin student management, admin course management, student course
  access, and the refused cases.
- **FR-027**: All Task 1 automated tests MUST keep passing (updated only where the new rules
  intentionally change behavior, e.g. course creation by non-admins), and new automated tests MUST
  cover registration, pending student, admin approval, course authorization, published-course
  visibility, and unauthenticated / forbidden / not found / validation errors.

### Key Entities

- **User**: A person with an account. Has name, email, password, **role** (Admin or Student), and
  **status** (Pending or Approved). Students start Pending; admins are created administratively and
  are always Approved.
- **Course**: Existing entity from Task 1 with title, description, price, published flag, and the
  user who created it. The published flag now controls student visibility; the creator no longer
  determines who may edit it.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: 100% of new registrations, including those that attempt to submit a role or status,
  result in a Pending Student account.
- **SC-002**: 0 course records are visible to pending students across all course endpoints.
- **SC-003**: 0 unpublished courses are visible to students across all course endpoints.
- **SC-004**: 100% of create, update, delete, list-students, and approve requests by non-admins are
  refused, and no data changes as a result.
- **SC-005**: A newly approved student can access published courses on their very next request,
  with no re-registration or re-login.
- **SC-006**: A reviewer can go from a fresh database to the complete end-to-end scenario
  (register → refused → approve → published courses) in under 10 minutes using only the README
  and request collection.
- **SC-007**: 100% of Task 1 tests that cover behavior this feature does not change, plus all new
  tests, pass.
- **SC-008**: 100% of error responses across the new and existing endpoints use the unified
  response format.

## Assumptions

- **Mandated interface**: The task brief fixes these endpoints, which this spec keeps:
  `POST /api/register`, `POST /api/login`, `POST /api/logout`, `GET /api/students`,
  `PATCH /api/students/{id}/approve`, and the course endpoints `GET/POST /api/courses`,
  `GET/PUT/DELETE /api/courses/{id}`. The forbidden status for pending students is 403.
- Rejecting, un-approving, suspending, or deleting students, and promoting users to admin, are out
  of scope for this task. Only the Pending → Approved transition exists.
- Admins are created only by database seeding (or other administrative means); the seeded admin is
  Name "Admin", email `admin@example.com`, password `password`, for demo and testing only.
- Existing users from before this feature are migrated as Student / Approved, so current Task 1
  users don't lose access when the change is deployed. New registrations are always Pending.
- Course ownership (who created a course) is kept as recorded data but no longer limits editing:
  any admin can manage any course.
- A pending student requesting a specific course gets the pending-approval message rather than
  "not found", because the approval gate is checked before the course is looked up.
- Email verification, password reset, and notifying students when approved are out of scope.
- The existing token-based authentication from Task 1 is reused unchanged.
- Changes to the Task 1 tests are limited to those whose expected behavior this feature
  intentionally changes (for example, a non-admin creating a course is now refused).

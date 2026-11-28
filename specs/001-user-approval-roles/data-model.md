# Data Model: LMS User Approval & Course Authorization

## User (table `users`, existing; extended)

| Field | Type | Rules |
|-------|------|-------|
| id | bigint PK | existing |
| name | string(255) | required on registration (existing) |
| email | string(255), unique | required, valid email (existing) |
| password | string (hashed) | min 8, confirmed (existing); never serialized |
| **role** | string, default `student` | enum `UserRole`: `admin` \| `student`; **not mass-assignable** |
| **status** | string, default `pending` | enum `UserStatus`: `pending` \| `approved`; **not mass-assignable** |
| created_at / updated_at | timestamps | existing |

- New migration: `add_role_and_status_to_users_table` (adds both columns with defaults, index on
  `(role, status)` for the student list, sets existing rows to `approved`). No existing migration
  is edited.
- Helpers on the model: `isAdmin()`, `isStudent()`, `isApproved()`, `isPending()`, `approve()`;
  query scope `students()` (`role = student`).
- Invariants:
  - Registration always produces `role = student`, `status = pending`.
  - Admins are created only by the seeder (or other administrative means) and are always
    `approved`.
  - No API endpoint writes `role`; the only endpoint that writes `status` is the admin approve
    action.

### Status state machine

```text
(register) ──► pending ──(admin approves)──► approved
                              approved ──(admin approves again)──► approved (no-op, 200)
```

No other transitions exist in this feature (rejection and suspension are out of scope).

## Course (table `courses`, existing; unchanged schema)

| Field | Type | Rules |
|-------|------|-------|
| id | bigint PK | |
| user_id | FK → users, cascade delete | set server-side to the creating admin; not taken from input |
| title | string(255) | required |
| description | text, nullable | optional |
| price | decimal(8,2), default 0 | required on create, numeric, ≥ 0 |
| is_published | boolean, default false | boolean |

- Behavior changes only: local scope `visibleTo(User $user)` (admins: all rows; students:
  `is_published = true`). `user_id` stays in `$fillable` only because it's set through the
  `$user->courses()->create()` relation; request data never supplies it (validated input excludes
  it).

## Access matrix

| Action | Guest | Pending student | Approved student | Admin |
|--------|-------|-----------------|------------------|-------|
| register / login | ✓ | — | — | — |
| logout | 401 | ✓ | ✓ | ✓ |
| list / show courses | 401 | 403 (pending msg) | published only; unpublished id → 404 | all |
| create / update / delete course | 401 | 403 (pending msg) | 403 | ✓ (any course) |
| list students / approve student | 401 | 403 | 403 | ✓ |

## Seed data (`php artisan migrate:fresh --seed`)

| Account | Email | Password | Role | Status |
|---------|-------|----------|------|--------|
| Admin | admin@example.com | password | admin | approved |
| Pending Student | pending@example.com | password | student | pending |
| Approved Student | student@example.com | password | student | approved |

Plus several courses owned by the admin, including published and unpublished ones.
These credentials are for local demo and testing only.

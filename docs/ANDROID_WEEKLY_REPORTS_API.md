# Rattil Android API — Weekly Follow-up & Monthly Reports handoff

> **Audience:** Android app team. **Status:** implemented server-side (Laravel), tests green.
> **Compatibility contract:** every change below is *additive*. No existing endpoint,
> field, route, or auth flow was removed or renamed. Old app builds keep working
> unchanged; new builds must simply consume the new endpoints/fields and follow the
> conflict-avoidance rules in §6.

Base URL: same as current v1 API. Auth: same Sanctum Bearer tokens, same roles.

---

## 1. What changed (summary)

1. **New endpoints (12)** for weekly follow-up, weekly minimums, and monthly reports (§3).
2. **Additive fields on existing responses (2):**
   - `GET /student/dashboard` → new key `weekly_plan` (current-week preview object or `null`).
   - Student object (`ApiTransformer::student`, used in student dashboard / teacher student
     profile / admin student lists) → new read-only field `current_page` (`int|null`), the
     Madinah mushaf page of `current_surah`/`current_ayah`, computed server-side.
   - `weekly_minimum_pages` is **not** part of the student object; it is exposed only via
     §3 endpoints and `GET /student/weekly-plan`.
3. **Week definition changed server-side:** weeks are now **Saturday–Friday**
   (previously Monday–Sunday for a short period). The app must not hardcode week
   boundaries; always render `week_start`/`week_end` returned by the server (§6.2).
4. **Memorization recording unchanged:** `POST /memorization` keeps the exact same request
   shape. Do **not** send a `status` field — the server defaults every new record to
   `approved` (any `status` sent by the client is ignored).

## 2. Domain rules the app must respect

- **The server is the only calculator.** Pages completed, progress %, remaining,
  start/target positions, commitment, monthly totals — all computed server-side from
  approved memorization records. The app displays values as received and must never
  recompute them from locally cached memorization records.
- **Memorization path is reverse:** new memorization starts at An-Nas (1) — mushaf
  page 604, juz 30 — and advances backwards through the surahs (… → Al-Falaq,
  Al-Ikhlas, Al-Falaq… in path order). `start_position` / `target_position` /
  `current_page` come from the server; the app only displays them.
- **Counting rules (server-side, for expectations only):** only `record_type=memorization`
  records count (revision never counts toward new pages); overlapping recitations are
  unioned (no double counting); a page counts only when *all* its ayahs are covered and
  is credited to the week its last ayah was recited.
- **Weekly minimum** is set per student by admin/teacher (pages/week). The weekly
  `target_position` is simulated server-side from the student's start until that
  minimum of *newly completed* pages is reached.

## 3. New endpoints

### 3.1 Admin/Teacher group (middleware `role:admin,teacher`)

| Method & path | Params | Success response |
|---|---|---|
| `GET /weekly-reports` | `week_of` (date, any day inside the desired week), `circle_id`, `status` | `{week_start, week_end, reports[]}` — board rows; stored report if generated, otherwise a live preview (see `id: null` note §6.5) |
| `POST /weekly-reports/generate` | body `{student_id* , week_of?}` | `201` newly created / `200` existing — single `WeeklyReport` object. Idempotent per student+week, safe to retry |
| `GET /weekly-reports/{id}` | — | `WeeklyReport` |
| `POST /weekly-reports/{id}/refresh` | — | recomputed `WeeklyReport`; approved reports → `422 {errors:{report:[…]}}` (frozen, §6.4) |
| `POST /weekly-reports/{id}/approve` | body `{teacher_notes?}` (max 5000) | approved `WeeklyReport` (refreshes first if not already approved) |
| `PUT /weekly-reports/{id}` | body `{teacher_notes}` (nullable, max 5000) | `WeeklyReport` with updated notes |
| `GET /weekly-minimums` | — | `{students:[{id, name, weekly_minimum_pages, active_circle_id, active_circle_name}]}` scoped to caller |
| `PUT /weekly-minimums/{student}` | body `{weekly_minimum_pages}` — integer `1..604`, or `null` to clear | the student-minimum object above |
| `GET /reports/monthly` | `year`, `month`, `student_id`, `circle_id`, `teacher_id` (all optional; default = current month) | `{year, month, month_start, month_end, totals{}, rows[]}` (§4.2) |

### 3.2 Student group (middleware `role:student`; identity taken from the token — never send `student_id`)

| Method & path | Params | Success response |
|---|---|---|
| `GET /student/weekly-plan` | — | `{weekly_minimum_pages (int\|null), current_week: WeeklyReport, history: WeeklyReport[]}` — history = latest 12 stored reports, newest first |
| `GET /student/weekly-reports` | — | `{reports: WeeklyReport[]}` — full stored history, newest first |
| `GET /student/reports/monthly` | `year`, `month` (optional) | the caller's monthly row object (§4.2) directly (no wrapper) |

### 3.3 Errors & scoping

- Role mismatch (e.g. student token on admin/teacher group): `403` (existing middleware).
- Teacher accessing a student outside their circles: `404` by design (existence hiding) —
  treat `403`/`404` as "not available", don't retry with other ids.
- Validation errors: standard Laravel `422` shape (`{message, errors:{field:[…]}}`).
- Student endpoints need no ids: a student always sees only their own data.

## 4. Response shapes

### 4.1 `WeeklyReport` object

```jsonc
{
  "id": 41,                                   // int|null — null for previews (not yet generated)
  "student_id": 7,
  "student_name": "…",
  "teacher_id": 3,                            // int|null
  "circle_id": 2,                             // int|null
  "circle_name": "…",                         // string|null
  "week_start": "2026-12-05",                 // Saturday (legacy frozen reports may start Monday)
  "week_end": "2026-12-11",                   // Friday
  "minimum_pages": 2,                         // 0 = not configured
  "start_position":  { "surah_number": 114, "surah": "الناس", "ayah": 1, "page": 604, "juz": 30 }, // Position|null when path exhausted
  "target_position": { "surah_number": 109, "surah": "الكافرون", "ayah": 1, "page": 603, "juz": 30 }, // Position|null — completing pages 604+603 along the reverse path
  "target_page_count": 2,
  "completed_pages": [604],                   // int[] — mushaf page numbers completed this week
  "completed_page_count": 1,
  "new_ayahs_count": 15,
  "progress_percent": 50.0,                   // float — may exceed 100
  "remaining_pages": 1,
  "week_result": "below_minimum",             // below_minimum | met_minimum | exceeded_minimum
  "week_result_label": "لم يحقق الحد الأدنى",
  "attendance_present_days": 4,
  "attendance_absent_days": 1,
  "commitment_evaluation": "good",            // no_sessions | excellent | good | acceptable | weak
  "commitment_label": "جيد",
  "teacher_notes": "…",                       // string|null
  "status": "pending_approval",               // in_progress | pending_approval | approved
  "status_label": "بانتظار الاعتماد",
  "approved_by_name": null,                   // string|null
  "approved_at": "2026-12-13 10:24"           // "Y-m-d H:i"|null
}
```

Notes:
- Weekly attendance counts **present/absent recorded days only** (late arrivals are not
  part of the weekly counts; they appear only in monthly rows).
- When `minimum_pages` is `0`, `progress_percent` is `0` — hide progress UI instead of
  deriving meaning from `week_result` (server result with minimum 0 is not meaningful).

### 4.2 Monthly row object (`/reports/monthly` → `rows[]`; `/student/reports/monthly` → object itself)

```jsonc
{
  "student_id": 7, "student_name": "…",
  "circle_id": 2, "circle_name": "…",
  "teacher_id": 3, "teacher_name": "…",
  "year": 2026, "month": 12,
  "month_start": "2026-12-01", "month_end": "2026-12-31",
  "attendance_present": 12, "attendance_absent": 1, "attendance_late": 1,
  "attendance_total": 14,
  "scheduled_days": 13,                       // distinct days that have attendance records
  "attendance_rate": 85.71,                   // float|null — null when zero recorded days (show "no records", not 0%)
  "memorization_sessions": 9,                 // approved memorization record count in month
  "revision_sessions": 2,                     // approved revision record count in month
  "completed_pages": [603, 604],              // pages completed *within this month*
  "completed_page_count": 2,
  "new_ayahs_count": 29,
  "start_position": {…},                      // Position|null — position at month start
  "end_position":   {…},                      // Position|null — furthest approved position by month end
  "weekly_breakdown": [                       // Saturday–Friday slices overlapping the month
    {"week_start":"2026-11-28","week_end":"2026-12-04","completed_page_count":0,"new_ayahs_count":0},
    {"week_start":"2026-12-05","week_end":"2026-12-11","completed_page_count":2,"new_ayahs_count":29}
  ],
  "weekly_reports_count": 4,
  "weekly_result_counts": {"met_minimum": 2, "below_minimum": 2},
  "goal_pages": 9,                            // sum of stored weekly minimums overlapping the month; null if none stored
  "goal_achievement_percent": 22.22,          // float|null (null when goal_pages null/0)
  "teacher_notes": "…",                       // latest stored weekly note in month, or null
  "commitment_evaluation": "excellent"        // based on present vs absent+late
}
```

`totals` in the list endpoint: `{students_count, attendance_present, attendance_absent,
attendance_late, attendance_total, attendance_rate (float|null), memorization_sessions,
revision_sessions, completed_page_count, new_ayahs_count}`.

## 5. Enum reference (use codes for logic, labels for display — labels come from the server)

| Field | Values → Arabic label |
|---|---|
| `status` | `in_progress` قيد المتابعة · `pending_approval` بانتظار الاعتماد · `approved` معتمد (frozen) |
| `week_result` | `below_minimum` لم يحقق الحد الأدنى · `met_minimum` حقق الحد الأدنى · `exceeded_minimum` تجاوز الحد الأدنى |
| `commitment_evaluation` | `no_sessions` لا توجد جلسات مسجلة · `excellent` ممتاز · `good` جيد · `acceptable` مقبول · `weak` ضعيف |

## 6. Conflict-avoidance rules (data integrity — please follow exactly)

1. **Never compute locally.** Do not derive completed pages, progress, positions, or
   commitment on-device from memorization/attendance records. Display server values.
   (Local recomputation was the original source of web/app mismatch.)
2. **Weeks come from the server.** Render `week_start`/`week_end` as returned. To ask
   for a week, send any date inside it as `week_of`. Never assume Monday–Sunday or
   compute Saturday boundaries yourself for storage/display decisions.
3. **Legacy frozen reports exist.** Reports approved under the old Monday–Sunday
   calendar keep Monday starts forever and appear in history as-is. Render dates from
   the payload; do not "correct" them.
4. **Approved = frozen.** After `approve`, backdated records never change the snapshot.
   `refresh` on an approved report returns `422`. After approving, re-fetch
   `show`/`studentReports` from the server instead of patching local state.
5. **Previews have `id: null`.** Board rows (`GET /weekly-reports` for not-yet-generated
   weeks), `current_week`, and dashboard `weekly_plan` are live previews: `id` may be
   `null`, `status` is `in_progress`/`pending_approval` depending on whether the week
   ended. Handle `null` id in UI (no navigation by id until `generate` returns one).
6. **Idempotent generation.** `POST /generate` is safe to retry (unique
   student+week_start). On `200` use the returned report as-is — it may be a re-based
   legacy draft or a frozen approved report.
7. **Recording memorization is unchanged.** Keep sending the current `POST /memorization`
   payload (`record_type`: `memorization`|`revision`, `surah` name, `from_ayah`,
   `to_ayah`, `recited_at`, …). Server-side, only approved memorization records count;
   revision is excluded from new-progress. Do not send `status`.
8. **Nullables to handle gracefully:** `current_page`, `weekly_minimum_pages`,
   `attendance_rate`, `goal_pages`, `goal_achievement_percent`, `start_position` /
   `target_position` (null when the reverse path is exhausted / no minimum),
   `approved_by_name`, `approved_at`, `teacher_id`, `circle_id`.
9. **`weekly_breakdown` may start before the 1st** (the Saturday of the week containing
   the 1st) — counts are clipped to the month. Don't assume `week_start >= month_start`.
10. **Tolerate unknown fields.** Parse leniently: ignore keys you don't know (future
    additive fields must never crash old/new builds). Numbers may arrive as int/float.
11. **Cache discipline:** re-fetch `weekly-plan`/`current_week` on dashboard load and
    after any memorization write or approve; never cache computed weekly/monthly
    numbers across a Saturday boundary.

## 7. Suggested app implementation checklist

- [ ] Models: `WeeklyReport`, `Position`, `MonthlyRow`, `MonthlyTotals` (all fields §4, lenient parsing).
- [ ] Teacher/Admin: weekly board (`GET /weekly-reports` + `week_of` picker), generate,
      refresh, approve with notes, notes edit, minimums list + set/clear.
- [ ] Student: `weekly-plan` screen (current week + history), monthly own report,
      dashboard `weekly_plan` card, student header `current_page` display.
- [ ] Confirm old flows untouched: memorization record creation, attendance, dashboards,
      login/tokens (`ApiV1` contract tests pass on server).
- [ ] QA cases: (a) approve then add backdated record → report unchanged;
      (b) generate twice same week → same id; (c) student with no records →
      `attendance_rate: null`, `minimum_pages: 0` UI state; (d) legacy Monday-start
      approved report renders in history; (e) teacher sees only own-circle students
      in board/minimums/monthly, others → `404`.

## 8. Server deployment prerequisite (for the backend owner, not the app)

New endpoints need migration `2026_12_11_000001_create_weekly_followup_tables`
(+ `QuranPagesSeeder`) applied on the server before app testing against production.
Until then, previews still compute (catalog is config-based) but stored history is empty.

*Web-only note: the PDF export on the web reports page is not part of the
mobile API — no app work needed for it.*

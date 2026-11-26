# SNU-GM Students Voting Management System — v2 Database Design

Built from the approved system architecture (*Naqshadda Rasmiga ah ee System-ka*).
This is the step before PHP development: **schema, ERD and role-permission matrix**.

| File | What it is |
|---|---|
| [`database/schema_v2.sql`](../database/schema_v2.sql) | Complete MySQL/MariaDB schema: 26 tables, 14 triggers, seed data |
| [`database/tests/test_schema_v2.php`](../database/tests/test_schema_v2.php) | 60 tests proving the rules hold (all pass on XAMPP MariaDB 10.4) |

The v2 schema creates its own database, **`snugm_v2`**. The running app
(`snugm_voting`) is untouched until the PHP is rebuilt on v2.

---

## 1. Tables

The 20 tables from the approved architecture, plus 6 support tables.

| # | Table | Purpose |
|---|---|---|
| 1 | `users` | Login accounts (one per person) |
| 2 | `roles` | Social Affairs, Chairperson, Committee Member, Faculty Manager, Student |
| 3 | `students` | Student records — manual Student ID, automatic permanent Voter ID |
| 4 | `faculties` | Faculties; each has at most one Faculty Manager (`manager_user_id`) |
| 5 | `departments` | Departments; each belongs to one faculty |
| 6 | `batches` | Intake cohorts |
| 7 | `semesters` | Semester 1–8 |
| 8 | `committee_members` | Election Committee (Chairperson is `member_type = chairperson`) |
| 9 | `committee_assignments` | Task given to a member for one election, optionally one faculty |
| 10 | `elections` | Elections with application window and voting window |
| 11 | `positions` | Positions of one election (ballot order = `priority`) |
| 12 | `candidates` | One application per student per election, with approval trail |
| 13 | `candidate_documents` | The 4 required documents and their review |
| 14 | `faculty_clearances` | Faculty Manager's transcript check and Clearance decision |
| 15 | `election_attendance` | Election-day attendance |
| 16 | `voter_verifications` | Identity verification |
| 17 | `voting_status` | **Who** voted (participation record) |
| 18 | `votes` | **What** was voted (anonymous record) |
| 19 | `election_results` | Counted results, Provisional → Certified |
| 20 | `audit_logs` | Append-only log of user actions |
| + | `permissions` | Every action the system can authorise |
| + | `role_permissions` | Permissions each role always has |
| + | `task_permissions` | Extra permissions a Committee Member gets per assigned task |
| + | `system_settings` | Name, logo, Voter ID prefix, required document list |
| + | `remember_tokens`, `password_resets` | "Remember me" and forgot-password support |

---

## 2. ERD

```mermaid
erDiagram
    ROLES ||--o{ USERS : "has"
    ROLES ||--o{ ROLE_PERMISSIONS : "grants"
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : ""
    PERMISSIONS ||--o{ TASK_PERMISSIONS : ""

    USERS ||--o| STUDENTS : "student account"
    USERS ||--o| FACULTIES : "manages (Faculty Manager)"
    USERS ||--o| COMMITTEE_MEMBERS : "serves as"

    FACULTIES ||--o{ DEPARTMENTS : "contains"
    FACULTIES ||--o{ STUDENTS : ""
    DEPARTMENTS ||--o{ STUDENTS : "belongs to"
    BATCHES ||--o{ STUDENTS : ""
    SEMESTERS ||--o{ STUDENTS : "studies in"

    COMMITTEE_MEMBERS ||--o{ COMMITTEE_ASSIGNMENTS : "assigned"
    ELECTIONS ||--o{ COMMITTEE_ASSIGNMENTS : "for"
    TASK_PERMISSIONS }o--o{ COMMITTEE_ASSIGNMENTS : "task gives"

    ELECTIONS ||--o{ POSITIONS : "contains"
    POSITIONS ||--o{ CANDIDATES : "contested by"
    STUDENTS ||--o{ CANDIDATES : "applies (max 1 per election)"
    CANDIDATES ||--|{ CANDIDATE_DOCUMENTS : "submits 4"
    CANDIDATES ||--o| FACULTY_CLEARANCES : "requires"

    ELECTIONS ||--o{ ELECTION_ATTENDANCE : ""
    STUDENTS ||--o{ ELECTION_ATTENDANCE : "attends"
    ELECTIONS ||--o{ VOTER_VERIFICATIONS : ""
    STUDENTS ||--o{ VOTER_VERIFICATIONS : "verified"
    ELECTIONS ||--o{ VOTING_STATUS : ""
    STUDENTS ||--o{ VOTING_STATUS : "participates (once)"

    ELECTIONS ||--o{ VOTES : ""
    CANDIDATES ||--o{ VOTES : "receives"
    CANDIDATES ||--o{ ELECTION_RESULTS : "result"
    USERS ||--o{ AUDIT_LOGS : "did"
```

**There is no line between `VOTING_STATUS` and `VOTES`.** That gap is the secret ballot.

---

## 3. Role-Permission Matrix

✅ = always · 🟡 = only while assigned that task · — = never

| Permission | Social Affairs | Chairperson | Committee Member | Faculty Manager | Student |
|---|:-:|:-:|:-:|:-:|:-:|
| Manage users & roles (`users.manage`) | ✅ | — | — | — | — |
| System settings, backup, audit log | ✅ | — | — | — | — |
| Faculties / departments / batches | ✅ | — | — | — | — |
| View committee (`committee.view`) | ✅ | ✅ | ✅ | — | — |
| Manage committee & assign tasks | ✅ | ✅ | — | — | — |
| View students | ✅ | ✅ | 🟡 registration / attendance / verification | ✅ own faculty | — |
| Register students (`students.register`) | ✅ | ✅ | 🟡 registration | — | — |
| View candidates | ✅ | ✅ | ✅ | ✅ own faculty | — |
| Register candidate (`candidates.register`) | — | ✅ | 🟡 registration | — | — |
| Review candidate documents (`candidates.review`) | — | ✅ | ✅ (Review) | — | — |
| **Final candidate approval** | — | ✅ | — | — | — |
| **Faculty Clearance** (`clearance.decide`) | — | — | — | ✅ own faculty | — |
| Create elections / positions / schedule | ✅ | — | — | — | — |
| Election monitoring | ✅ | ✅ | 🟡 monitoring | — | — |
| Election attendance | — | ✅ | 🟡 attendance | — | — |
| Voter verification | — | ✅ | 🟡 verification | — | — |
| Voter guidance | — | ✅ | 🟡 guidance | — | — |
| View reports | ✅ | ✅ | 🟡 reports | — | — |
| Count provisional results | ✅ | ✅ | — | — | — |
| Certify & publish results | ✅ | — | — | — | — |
| **Change election results** | — | — | — | — | — |
| Own profile & Voter ID, vote, apply as candidate | — | — | — | — | ✅ |

"Change election results" has **no permission code at all**, and the database
refuses edits to cast votes and to certified results (see §4).

A Committee Member's effective permissions are:
`role_permissions(committee_member)` ∪ `task_permissions` of their **Active**
assignments for the current election (limited to `faculty_id` if one is set).

---

## 4. How each non-negotiable rule is enforced

| # | Rule | Enforced by |
|---|---|---|
| 1–2 | Social Affairs highest, Chairperson second | `roles.level`; role permissions above |
| — | Only one active Chairperson | DB: unique key on generated column `committee_members.active_chair_flag` |
| 3 | Members work only on assigned tasks | `committee_assignments` + `task_permissions` (checked in PHP) |
| 4 | Faculty Manager gives Faculty Clearance | `faculty_clearances`; DB: `Cleared` needs verified transcript + eligibility, `Rejected` needs reason |
| 5 | Committee gives Final Approval | DB trigger: `Approved` needs Faculty Clearance = Cleared, 4 verified documents and a recorded decider |
| — | Rejection reason stored | DB: CHECK on `candidates`, `faculty_clearances`, `candidate_documents` |
| — | One position per student per election | DB: UNIQUE(student_id, election_id) on `candidates` |
| 6 | No Lecturer role | Not in `roles` |
| 7 | Student ID entered manually | `students.student_id`, UNIQUE |
| 8–9 | Voter ID automatic & permanent | PHP generates `SNU26` + 5 random digits; DB: format CHECK, UNIQUE, trigger blocks any change, trigger blocks deleting students (so an ID is never freed for reuse) |
| 10 | No attendance → no vote | DB trigger on `voting_status`: needs Present attendance, Verified identity, Active student |
| 11 | No second vote for the same position | DB: UNIQUE(election_id, student_id) on `voting_status` (one ballot per election) and UNIQUE(ballot_ref, position_id) on `votes` |
| 12 | Votes are secret | `votes` has no student, no timestamp and no sequential id; random `vote_ref`/`ballot_ref` from `random_bytes()` |
| 13 | Results can't be changed informally | DB: votes and participation rows can't be updated/deleted; Certified results frozen; `audit_logs` append-only |
| — | Votes only for approved candidates, in the right position | DB: trigger + composite FK (candidate, election, position) |

### How a ballot must be written (PHP, one transaction)

1. Re-check permissions and that the election is `Voting Open` within its window.
2. `INSERT INTO voting_status (election_id, student_id, positions_voted)` — the trigger
   checks attendance + verification; the unique key stops a second ballot.
3. `$ballot = bin2hex(random_bytes(16))`; for each position
   `INSERT INTO votes (vote_ref = bin2hex(random_bytes(16)), ballot_ref = $ballot, …)`.
4. Commit. Never log the candidate choice, never return `ballot_ref` to the browser.

---

## 5. Required PHP settings

- **Strict SQL mode.** XAMPP's MariaDB runs without strict mode, which silently
  truncates over-long values (in testing, an 11-character Voter ID was cut to 10).
  The PDO connection must run:
  ```php
  PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'"
  ```
- Upload candidate documents outside the web root, with random file names and the
  SHA-256 stored in `candidate_documents`.

---

## 6. Changes from the current app (v1, `snugm_voting`)

| v1 | v2 |
|---|---|
| Roles: admin, lecturer, student | Social Affairs, Chairperson, Committee Member, Faculty Manager, Student |
| Daily class attendance by lecturers | Election-day attendance by the Attendance Member |
| Voter ID `SNU26` + 6 digits | `SNU26` + **5** digits, permanent |
| Admin registers candidates, auto-approved | Application → Faculty Clearance → Committee review → Chairperson approval |
| `votes` table holds the student id | Participation and votes stored separately (secret ballot) |
| Admin "Reset Votes" | Not possible; votes are immutable |
| Positions shared across elections | Positions belong to one election |

---

## 7. Open questions (please confirm)

1. **The 4 required documents.** The design names Transcript, Recommendation Letter
   and Permission Letter. The schema assumes the 4th is the **Application Form**.
   Is that right?
2. **Who creates elections and publishes results?** Assumed: Social Affairs creates
   elections and certifies/publishes results; the Chairperson can count provisional
   results but not publish.
3. **Does a student vote every position in one go?** Assumed yes (one ballot per
   election, like the current app). This is what makes "no second vote" airtight.
4. **Can the Chairperson also do election-day tasks without an assignment?**
   Assumed yes (matrix shows "Yes" for attendance and verification).
5. **Gender** is kept as optional on `students` (for default profile pictures only).

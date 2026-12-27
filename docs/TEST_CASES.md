# BugTrail — Test Case Booklet

Version: 2026-11-02. Editable source for `docs/TEST_CASES.pdf` (regenerate with
`node tools/make_test_pdf.js`). The complete booklet is generated from this file
plus `includes/sql_queries.php` with `node tools/make_complete_booklet.js`.

**Execution status: partially executed.** All cases are authored against the
code and schema. The SQL-course cases added on 2026-11-02 (TC-64 to TC-73) were
executed against the live MariaDB through the SQL library page and a CLI
harness; their real results are recorded below. Every other case is still
`Not executed` / `Not Run`. Execute the rest on your local XAMPP and record
real results (never pre-fill them).

Run order: A → M. Record evidence (screenshot / SQL output file) and its
filename in `Notes`.

## Summary

| Status  | Count |
|---|---|
| Passed  | 10 |
| Failed  | 0 |
| Blocked | 0 |
| Not Run | 63 |

Fill this table in after execution. Keep original timestamps in `Notes`
(e.g. `2026-10-26 14:02 PASS`).

## 0 · How to run

1. Start Apache + MySQL in the XAMPP control panel (MariaDB 10.4+ / MySQL 8.0.16+ — CHECK constraints must be enforced).
2. Import `database/schema.sql` then `database/seed.sql` in phpMyAdmin (or run `http://localhost/bugtrail/install.php` once).
3. Sign in at `http://localhost/bugtrail/`. All demo accounts use password `Demo@1234`:
   admin@bugtrail.local (Administrator), manager@bugtrail.local (Project Manager),
   omar@bugtrail.local + lina@bugtrail.local (Developer), qa@bugtrail.local (QA Tester),
   rafi@bugtrail.local + sara@bugtrail.local (Reporter).
4. SQL steps can be run in phpMyAdmin > SQL on the `bugtrail` database.
5. After completing destructive tests (block G), re-run the admin
   "Reset demo data" (or re-import `seed.sql`) so the demo stays clean.

## A · Database import and seed data

### TC-01 · Authoritative schema import
- Module: Setup / schema
- Preconditions: MariaDB/MySQL running; `bugtrail` database does not exist yet (or may be dropped).
- Input/SQL: import `database/schema.sql` (phpMyAdmin Import, or `mysql -u root < database/schema.sql`).
- Steps: 1. Import schema.sql 2. Run `SHOW TABLES;` 3. Run `SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='bugtrail' AND table_type='BASE TABLE';` 4. Same query with `table_type='VIEW'`.
- Expected: 12 base tables (users, projects, project_members, components, releases, defects, defect_history, fix_attempts, test_cases, test_runs, comments, attachments) + 4 views and no import errors; CREATE TRIGGER statements succeed.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-02 · Seed data import
- Module: Setup / seed
- Preconditions: TC-01 passed.
- Input/SQL: import `database/seed.sql`.
- Steps: 1. Import seed.sql 2. `SELECT COUNT(*) FROM users;` 3. `SELECT COUNT(*) FROM defects;` 4. `SELECT COUNT(*) FROM projects;` 5. `SELECT defect_key, status FROM defects ORDER BY defect_id LIMIT 3;`
- Expected: users=7, defects=17, projects=3; first rows are BT-000001 Closed, BT-000002 Reopened, BT-000003 In Progress; no FK errors.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-03 · Reset demo data to seed
- Module: Admin utility
- Preconditions: Signed in as admin@bugtrail.local when the database is NOT in pristine seed state.
- Input/SQL: UI (Admin > Reset demo data, type `RESET`).
- Steps: 1. Change one defect title via UI 2. Admin > Reset demo data 3. Type RESET and confirm 4. `SELECT title FROM defects WHERE defect_id=1;`
- Expected: flash message reports number of statements; defect titles match seed again; probe records are gone.
- Actual: Not executed
- Status: Not Run
- Notes: 

## B · Login, logout, session behaviour

### TC-04 · Successful sign-in
- Module: Authentication
- Preconditions: seed installed.
- Input/SQL: UI form on login.php.
- Steps: 1. Open /bugtrail/ unauthenticated 2. Enter qa@bugtrail.local / Demo@1234 3. Submit.
- Expected: redirect to Dashboard; sidebar shows "Nadia QA (DEMO) · QA Tester"; session cookie `bugtrail_sid` set (HttpOnly, SameSite=Lax per bootstrap.php).
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-05 · Failed sign-in
- Module: Authentication
- Preconditions: on login page.
- Input/SQL: UI form.
- Steps: 1. Enter qa@bugtrail.local / wrong-password 2. Submit.
- Expected: message "Email or password is incorrect."; no session user set; response does not reveal which half failed.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-06 · Login throttling
- Module: Authentication
- Preconditions: on login page (same session).
- Input/SQL: UI form.
- Steps: 1. Submit a wrong password 5 times quickly 2. Submit a 6th attempt within 30 s.
- Expected: 6th attempt is rejected with "Too many attempts. Please wait 30 seconds." even with the correct password.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-07 · Logout destroys the session
- Module: Authentication
- Preconditions: signed in as any role.
- Input/SQL: UI (sidebar Log out button, POST with CSRF token).
- Steps: 1. Click Log out 2. Land on login.php 3. Use the browser Back button, then reload the dashboard URL.
- Expected: back-navigation shows a stale cache warning or redirects to login; the application session is destroyed; visiting index.php redirects to login.php.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-08 · Deactivated user cannot sign in
- Module: Authentication
- Preconditions: signed in as admin.
- Input/SQL: UI (Admin > deactivate sara@bugtrail.local) then SQL check.
- Steps: 1. Deactivate Sara 2. In a second browser try to sign in as sara@bugtrail.local 3. `SELECT is_active FROM users WHERE email='sara@bugtrail.local';`
- Expected: login fails with the generic incorrect-credentials message; is_active=0; a still-open Sara session stops working (current_user() re-checks is_active).
- Actual: Not executed
- Status: Not Run
- Notes: 

## C · Role-based authorization

### TC-09 · Administrator has read-only defect access
- Module: Authorization
- Preconditions: signed in as admin; defect BT-000004 is New.
- Input/SQL: UI defect page + forged POST.
- Steps: 1. As admin open defect.php?id=4 2. Observe no comment/transition/fix forms render 3. Forged POST defect.php?id=4 action=transition to=Triaged.
- Expected: UI hides write forms; forged POST rejected with a role-gate error; status stays New in `SELECT status FROM defects WHERE defect_id=4;`
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-10 · Only a Project Manager can triage (Developer rejected)
- Module: Authorization
- Preconditions: signed in as omar@bugtrail.local; BT-000003 is In Progress.
- Input/SQL: forged POST to defect.php?id=3 with action=triage, severity=Critical, priority=Urgent.
- Steps: 1. From the developer session POST action=triage 2. Reload the defect 3. SQL: `SELECT severity,priority FROM defects WHERE defect_id=3;`
- Expected: "Only a Project Manager can triage or assign defects."; severity/priority unchanged (still Critical/Urgent).
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-11 · Reporter cannot submit a fix
- Module: Authorization
- Preconditions: signed in as rafi@bugtrail.local; open own New defect from TC-18.
- Input/SQL: forged POST defect.php?id=N with action=fix.
- Steps: 1. POST action=fix with summary/version_reference filled 2. SQL check fix_attempts.
- Expected: "Only developers record fix attempts."; no fix_attempts row added.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-12 · QA can record runs; other roles cannot see "Run a test"
- Module: Authorization
- Preconditions: qa@bugtrail.local and manager@bugtrail.local sessions.
- Steps: 1. Visit qa.php as QA 2. Confirm tabs "Test cases", "Run a test", "Results & failures" 3. Visit qa.php?tab=run as manager.
- Expected: QA sees all three tabs and can submit runs; the manager session is forced back to tab=cases and cannot POST action=run ("Only QA Testers can record test runs.").
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-13 · PM cannot create releases in a project they do not own
- Module: Authorization
- Preconditions: manager signed in; a second project exists that the manager does NOT own (admin creates project X2 via admin-managed membership first, then removes the manager from it in Admin > Project membership).
- Input/SQL: forged POST releases.php (action=create, project=<not-owned id>).
- Steps: 1. As manager POST the create-release form with project=<not-owned id> 2. SQL: `SELECT COUNT(*) FROM releases WHERE project_id=<not-owned id>;`
- Expected: "Choose one of your projects."; count unchanged.
- Actual: Not executed
- Status: Not Run
- Notes: 

## D · Project-membership restrictions

### TC-14 · Manager sees only projects they belong to
- Module: Authorization / visibility
- Preconditions: seed state; manager is a member of CP and PG only.
- Steps: 1. Sign in as manager@bugtrail.local 2. Visit Projects, Defects, Reports, Releases, QA, Dashboard 3. `SELECT project_id FROM project_members WHERE user_id=2;`
- Expected: only CP and PG appear everywhere; Legacy Tools (LT) is not listed; Dashboard aggregates exclude LT (LT has no defects so totals match the SQL cross-check).
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-15 · Developer scope: only assigned/reported defects
- Module: Authorization / visibility
- Preconditions: signed in as lina@bugtrail.local (Developer, member of CP+PG).
- Input/SQL: UI defects.php; SQL cross-check.
- Steps: 1. Visit Defects 2. Compare with `SELECT defect_key FROM defects WHERE project_id IN (1,2) AND (assignee_id=4 OR reporter_id=4);` 3. Open defect.php?id=7 (assigned to Omar) directly.
- Expected: list equals the SQL result (BT-000002, BT-000008, BT-000010, BT-000014 among seed rows); direct URL for another developer's defect shows "Defect not found".
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-16 · Cross-project defect access by URL is rejected
- Module: Authorization / object-level
- Preconditions: admin created probe user probe@bugtrail.local (Reporter) with NO project membership.
- Input/SQL: UI + `SELECT defect_id FROM defects WHERE defect_key='BT-000004';` (id=4, project CP).
- Steps: 1. Sign in as probe 2. Open defect.php?id=4 directly 3. Open defects.php, qa.php, releases.php, reports.php.
- Expected: defect.php returns the "Defect not found" error page; list pages show zero rows, zero test cases, zero releases; Reports show zero defects; no counters leak CP data.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-17 · Non-member cannot create a defect in somebody else's project
- Module: Authorization / form-level
- Preconditions: probe Reporter user (no membership) signed in.
- Input/SQL: forged POST defect_new.php (project=1, valid title/description).
- Steps: 1. POST the new-defect form with project=1 2. SQL: `SELECT COUNT(*) FROM defects WHERE title LIKE 'Probe%';`
- Expected: rejected with "Choose a project you belong to."; no defect row created; the form's project dropdown stays empty.
- Actual: Not executed
- Status: Not Run
- Notes: 

## E · CRUD operations

### TC-18 · Create project (PM)
- Module: Projects CRUD
- Preconditions: signed in as manager.
- Input/SQL: UI projects.php.
- Steps: 1. Create project key `CRS`, name "Classroom Recordings" 2. SQL: `SELECT project_key,name FROM projects WHERE project_key='CRS';` 3. Check project_members.
- Expected: success flash; row exists; the manager is auto-added as `Owner`; the project appears on the Projects page.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-19 · Create component (PM, own project) and duplicates rejected
- Module: Components CRUD
- Preconditions: TC-18 project CRS exists.
- Steps: 1. Add component "Player" to CRS 2. Add "Player" again 3. Check the project dropdown contents.
- Expected: first insert succeeds and appears in Components; duplicate rejected with "That component already exists in the project."; dropdown lists only manager-owned projects.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-20 · Create release and change its status
- Module: Releases CRUD
- Preconditions: manager owns CP.
- Input/SQL: UI releases.php; SQL: `SELECT status,released_at FROM releases WHERE project_id=1 AND version='9.9.0';`
- Steps: 1. Create version 9.9.0 Planned for CP 2. Change status to Released without the override checkbox 3. Tick "release anyway" and set Released 4. Try to change a Released release again.
- Expected: create OK (Planned, released_at NULL); blocking because unresolved High/Critical = 2; with override status=Released and released_at set; further changes rejected ("A released version cannot change status.").
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-21 · Reporter edits own New defect, then loses the right
- Module: Defects CRUD
- Preconditions: reporter has a defect in status New (see TC-18 flow).
- Steps: 1. Reporter opens the defect while status=New 2. Edit title/description within limits 3. Manager triages it to Assigned 4. Reporter returns to the same defect and forges an edit POST.
- Expected: edit succeeds while New (an `edited` history row appears); after triage the Edit form disappears and a forged POST is rejected ("You may not edit this defect.").
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-22 · Comments on a defect
- Module: Defects CRUD
- Preconditions: signed in as qa on a CP defect.
- Steps: 1. Post a short comment 2. Try an empty comment 3. SQL: `SELECT COUNT(*) FROM comments WHERE defect_id=<id>;`
- Expected: comment saved and rendered; empty comment rejected ("Write something before posting a comment."); count increased by exactly 1.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-23 · Deactivate (not delete) a user keeps history
- Module: Users (admin)
- Preconditions: admin signed in; the deactivated user has history rows.
- Input/SQL: UI admin.php then SQL.
- Steps: 1. Deactivate sara@bugtrail.local 2. `SELECT COUNT(*) FROM defect_history WHERE actor_id=7;` 3. Try deactivating your own admin account.
- Expected: user row kept (is_active=0); history rows untouched and still render; self-deactivation rejected ("You cannot deactivate your own account.").
- Actual: Not executed
- Status: Not Run
- Notes: 

## F · Required and maximum-length validation

### TC-24 · Project key upper boundary accepted (10 chars)
- Module: Validation / projects
- Preconditions: manager signed in; schema has `projects.project_key VARCHAR(10)`.
- Input/SQL: UI projects.php.
- Steps: 1. Create project with key `ABCD123456` (exactly 10) and a valid name 2. `SELECT CHAR_LENGTH(project_key) FROM projects WHERE project_key='ABCD123456';`
- Expected: accepted; stored untruncated; the Projects page header shows the key.
- Actual: Not executed
- Status: Not Run
- Notes: The migration widened the column from VARCHAR(6); a fresh schema.sql already has VARCHAR(10).

### TC-25 · Project key over-limit rejected (11 chars)
- Module: Validation / projects
- Preconditions: manager signed in.
- Steps: 1. Forge an 11-char key (bypass maxlength) and POST 2. Also try lowercase `ab2`.
- Expected: server-side rejection "Project key must be 2–10 letters/digits starting with a letter (e.g. CP)."; no project row; lowercase key rejected too.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-26 · Defect title at exactly 200 characters accepted
- Module: Validation / defects
- Preconditions: reporter signed in, member of CP.
- Input/SQL: UI defect_new.php with a 200-char title; SQL: `SELECT CHAR_LENGTH(title), CHAR_LENGTH(title_norm) FROM defects ORDER BY defect_id DESC LIMIT 1;`
- Steps: 1. Submit the form with the 200-char title 2. Verify SQL lengths.
- Expected: defect created; title length exactly 200; title_norm length <= 200 (normalization only shrinks); no truncation.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-27 · Defect title 201+ rejected without truncation
- Module: Validation / defects
- Preconditions: reporter signed in.
- Steps: 1. Forge a 201-char title and POST defect_new.php 2. Repeat with 5000 chars.
- Expected: server-side error "Title must be 200 characters or fewer."; `SELECT COUNT(*) FROM defects WHERE project_id=<x> AND title LIKE 'T201%';` returns 0 — input never truncated to DB width and no raw SQL error page shown.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-28 · Defect title below minimum rejected
- Module: Validation / defects
- Preconditions: reporter signed in.
- Steps: 1. Submit title `bad` (3 chars) with description filled.
- Expected: "Title is required (at least 5 characters)."; no row created.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-29 · Defect environment 200/201 characters
- Module: Validation / defects
- Preconditions: reporter signed in.
- Steps: 1. Submit a defect with environment exactly 200 chars 2. Repeat with 201 chars.
- Expected: 200 accepted and stored at full length; 201 rejected with "Environment must be 200 characters or fewer."; the step-1 row is untouched after step 2.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-30 · QA test-case title boundary and empty required fields
- Module: Validation / QA
- Preconditions: qa signed in.
- Steps: 1. Create a test case with a 200-char title 2. Try a 201-char title (forged) 3. Submit without steps/expected 4. Submit an empty title.
- Expected: 200 accepted; 201 rejected ("Title must be 200 characters or fewer."); missing steps/expected rejected; empty title rejected; `SELECT CHAR_LENGTH(title) FROM test_cases WHERE test_case_id=<id>;` = 200.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-31 · Over-long TEXT fields rejected with readable messages
- Module: Validation / defects
- Preconditions: reporter + developer sessions.
- Steps: 1. Submit a defect with a 6000-char description 2. Submit a 6000-char fix summary as developer 3. Post a 2500-char comment.
- Expected: each rejected with a human-readable message ("...limited to 5000 characters.", "Fix summary is limited to 5000 characters.", "Comments are limited to 2000 characters."); no 500 page; no truncated rows.
- Actual: Not executed
- Status: Not Run
- Notes: The TEXT columns would otherwise allow ~65,000 bytes; the app enforces stricter limits first.

## G · Keys, unique constraints, foreign keys and CHECK constraints

### TC-32 · Primary / unique keys reject duplicates
- Module: Integrity
- Preconditions: database console (phpMyAdmin SQL tab).
- Input/SQL: `INSERT INTO projects (project_key,name,created_by) VALUES ('CP','Dup',2);` and `INSERT INTO defects (defect_key,project_id,reporter_id,title,title_norm,description) VALUES ('BT-000001',1,6,'x','x','x');`
- Steps: run both 2. `SELECT COUNT(*) FROM projects WHERE name='Dup';`
- Expected: each fails with a duplicate-key error (1062); counts unchanged.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-33 · FK rejects a defect in a non-existent project
- Module: Integrity
- Input/SQL: `INSERT INTO defects (defect_key,project_id,reporter_id,title,title_norm,description) VALUES ('X-1',999999,1,'x','x','x');`
- Steps: 1. Execute 2. `SELECT COUNT(*) FROM defects WHERE defect_key='X-1';`
- Expected: error 1452 (foreign key); count 0. The in-app SQL library Live demo (Administrator) shows the same rejection rolled back.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-34 · ENUM / NOT NULL / CHECK domain rules enforced
- Module: Integrity
- Input/SQL: `INSERT INTO defects (defect_key,project_id,reporter_id,title,title_norm,description,severity) VALUES ('X-2',1,6,'x','x','x','Blocker');` then `INSERT INTO releases (project_id,version,status) VALUES (1,'CHK','Released');` then `UPDATE defects SET closed_at=NOW() WHERE defect_id=4;`
- Steps: run each 2. `SELECT COUNT(*) FROM defects WHERE defect_key='X-2';` 3. `SELECT status FROM releases WHERE version='CHK';`
- Expected: first rejected (invalid ENUM value under strict mode); second rejected by chk_release_released (Released requires released_at); third rejected by chk_defect_closed (status New must not have closed_at); no rows changed.
- Actual: Not executed
- Status: Not Run
- Notes: CHECK constraints require MariaDB 10.2+ / MySQL 8.0.16+ (documented requirement).

### TC-35 · History immutability triggers
- Module: Integrity / audit
- Input/SQL: `UPDATE defect_history SET note='tampered' WHERE history_id=1;` then `DELETE FROM defect_history WHERE history_id=1;`
- Steps: run both 2. `SELECT note FROM defect_history WHERE history_id=1;`
- Expected: each rejected with "defect_history is immutable...", error 1644 (SQLSTATE 45000); row unchanged and still present.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-36 · Cross-project component reference rejected (composite FK)
- Module: Integrity / same-project rules
- Preconditions: components: id 4 (Checkout) belongs to project PG (id 2); id 1 (Login) belongs to CP.
- Input/SQL: `INSERT INTO defects (defect_key,project_id,component_id,reporter_id,title,title_norm,description) VALUES ('X-3',1,4,6,'x','x','x');`
- Steps: 1. Execute 2. `SELECT COUNT(*) FROM defects WHERE defect_key='X-3';` 3. Repeat the insert with component_id=1 (control).
- Expected: step 1 rejected by fk_defects_component_project (1452); count 0; the control insert succeeds (delete it afterward).
- Actual: Not executed
- Status: Not Run
- Notes: Composite FK (component_id, project_id) references components(component_id, project_id).

### TC-37 · Cross-project target / discovered release rejected (composite FK)
- Module: Integrity / same-project rules
- Input/SQL: `INSERT INTO defects (defect_key,project_id,reporter_id,title,title_norm,description,target_release_id) VALUES ('X-4',1,6,'x','x','x',5);` (release 5 belongs to PG); second insert with `discovered_release_id=4` in project CP.
- Steps: run both 2. verify both counts are 0.
- Expected: both rejected (fk_defects_target_project / fk_defects_discovered_project); no rows.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-38 · Reporter / assignee must be project members (composite FK)
- Module: Integrity / membership rules
- Preconditions: admin created probe user (role Developer, id N) WITHOUT adding it as a member.
- Input/SQL: `INSERT INTO defects (defect_key,project_id,reporter_id,title,title_norm,description) VALUES ('X-5',1,N,'x','x','x');` and `UPDATE defects SET assignee_id=N WHERE defect_id=4;`
- Steps: 1. Run the INSERT 2. Run the UPDATE 3. Add the probe user to CP via Admin, retry the UPDATE 4. Revert.
- Expected: both fail with 1452 (fk_defects_project_reporter / fk_defects_project_assignee); after the membership row is added the UPDATE succeeds (revert it). Side effect: Admin > Remove member fails while a member still has a defect or test case in that project — intended, documented behaviour.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-39 · Test case component and creator must match the project
- Module: Integrity / same-project rules
- Input/SQL: `INSERT INTO test_cases (project_id,component_id,title,steps,expected_result,created_by) VALUES (1,4,'x','s','e',5);` (component 4 belongs to PG) and `INSERT INTO test_cases (project_id,title,steps,expected_result,created_by) VALUES (1,'x','s','e',7);` (user 7 is a Reporter, not a CP member).
- Steps: run both 2. counts.
- Expected: both rejected (fk_tc_component_project / fk_tc_project_creator); the QA app flow (qa.php) validated the same rules transactionally at the server.
- Actual: Not executed
- Status: Not Run
- Notes: test_runs pairing of defect and test case project is enforced by the app transaction (qa.php), not by FK — see FIX_REPORT limitations.

### TC-40 · Release version unique per project
- Module: Integrity
- Input/SQL: `INSERT INTO releases (project_id,version) VALUES (1,'1.1.0');` (exists) and `INSERT INTO releases (project_id,version) VALUES (1,'3.3.3');` (control).
- Steps: run the first, then the second, then delete the control row.
- Expected: first rejected (uq_releases_project_version); second accepted then removed.
- Actual: Not executed
- Status: Not Run
- Notes: 

## H · Defect lifecycle transitions

### TC-41 · Authorized lifecycle run (create → close)
- Module: Lifecycle
- Preconditions: freshly reset seed; roles available in two browsers (reporter, manager, developer omar, QA).
- Steps: 1. Reporter files a defect in CP (title "Lifecycle probe") 2. Manager saves triage with assignee Omar (New→Triaged→Assigned) 3. Omar moves it In Progress 4. Omar submits fix v9.9.9-b1 (status Ready for QA) 5. QA records Pass against it 6. Manager closes it.
- Expected: each step allowed only for the acting role; status trail New→Triaged→Assigned→In Progress→Ready for QA→Verified→Closed; the fix row becomes Passed; closed_at filled; one immutable history row per step (no duplicates).
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-42 · Illegal transitions rejected
- Module: Lifecycle
- Input/SQL: forged POSTs on the TC-41 defect: action=transition to=Closed while In Progress (developer), to=Verified while In Progress (QA).
- Steps: 1. Developer posts action=transition to=Closed 2. QA posts action=transition to=Verified while the defect is In Progress 3. SQL: `SELECT status FROM defects WHERE defect_id=<id>;`
- Expected: "A defect must be Verified before it can be Closed." and "can only happen by recording a QA test run."; status unchanged; no extra history rows.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-43 · QA Fail returns a Ready-for-QA defect to development
- Module: Lifecycle / QA
- Preconditions: BT-000007 is Ready for QA (assignee Omar); test case TC-1 exists.
- Steps: 1. QA records Fail with build v9.9.9-b7 and an actual result 2. `SELECT status FROM defects WHERE defect_id=7;` 3. `SELECT status FROM fix_attempts WHERE fix_id=4;` 4. Inspect the history block.
- Expected: defect back to In Progress; the linked submitted fix marked Failed; history has qa_result Fail + status_change Ready for QA → In Progress.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-44 · Failed QA run reopens a closed defect
- Module: Lifecycle / QA
- Preconditions: BT-000001 is Closed; QA runs test case TC-1 against it with result Fail.
- Steps: 1. Record the Fail run 2. `SELECT status,reopen_count,closed_at FROM defects WHERE defect_id=1;` 3. Inspect history.
- Expected: status Reopened; reopen_count +1; closed_at NULL; the QA role is allowed to reopen; history keeps the earlier Closed event next to the Reopened event.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-45 · QA Pass on a defect that is not Ready for QA changes nothing
- Module: Lifecycle / QA
- Input/SQL: qa.php runs a Pass on BT-000002 (status Reopened).
- Steps: 1. Record the Pass 2. `SELECT status,reopen_count FROM defects WHERE defect_id=2;`
- Expected: run stored; message says the status is unchanged; status remains Reopened; no status_change history row for the unchanged case.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-46 · Manual reopen needs a note and increments reopen_count
- Module: Lifecycle
- Preconditions: a Closed defect and a manager session.
- Steps: 1. Try Closed→Reopened with an empty note 2. Repeat with a justification 3. Reopen another closed defect the same way.
- Expected: empty note rejected ("A note explaining why the defect is reopened is required."); with a note it succeeds; reopen_count increments; history keeps old and new values.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-47 · Manager justified outcomes require a note
- Module: Lifecycle
- Preconditions: manager signed in; pick a New defect.
- Steps: 1. Move to Duplicate / Not Reproducible / Won't Fix without a note 2. Move with a note 3. Verify rows.
- Expected: each empty-note attempt rejected; the final state has closed_at set; the manager (or QA, on a later failed run) can reopen it.
- Actual: Not executed
- Status: Not Run
- Notes: 

## I · Escaped defects and release readiness

### TC-48 · Mark a defect escaped into a released version
- Module: Defects / releases
- Input/SQL: UI defect page (manager) action=escape; SQL: `SELECT is_escaped,discovered_release_id FROM defects WHERE defect_id=<id>;`
- Steps: 1. Mark BT-000006 escaped into CP 1.0.0 with a note 2. Check the row 3. Check the Dashboard "Escaped to release" tile 4. Inspect the escape dropdown contents.
- Expected: is_escaped=1; discovered_release_id = release 1; history event `escaped`; the dropdown only lists Released versions of the defect's own project; tile count increased.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-49 · Release readiness view matches UI counts
- Module: Reports / views
- Input/SQL: open releases.php as manager; SQL: `SELECT * FROM v_release_readiness;`
- Steps: 1. Compare each release row with the Releases page 2. Release a Planned release whose unresolved High/Critical = 0 with no override checkbox.
- Expected: counts match; verdict shows Ready when unresolved_high_critical=0; releasing without override succeeds.
- Actual: Not executed
- Status: Not Run
- Notes: 

## J · Audit / history correctness

### TC-50 · One change writes exactly one history row
- Module: Audit
- Input/SQL: one triage save changing only priority; SQL: `SELECT COUNT(*) FROM defect_history WHERE defect_id=<id> AND created_at > NOW() - INTERVAL 10 MINUTE;`
- Steps: 1. Save a triage form changing nothing 2. Save changing only the priority 3. Count rows.
- Expected: unchanged save writes no history rows; the priority change writes exactly one priority_change row; no duplicate status_change rows.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-51 · Audit page filters and admin-only access
- Module: Audit
- Preconditions: admin signed in.
- Steps: 1. Admin audit trail lists the latest events across projects 2. Filter by defect key BT-000002 then by event status_change 3. Visit admin.php as a non-admin role.
- Expected: the list reflects real history; filters narrow it; non-admin roles get the 403 "Not allowed" page (server gate, not just hidden nav).
- Actual: Not executed
- Status: Not Run
- Notes: 

## K · SQL course topics (SQL library is Administrator-only)

### TC-52 · SQL library page is Administrator-only
- Module: Authorization / SQL library
- Preconditions: manager session and admin session.
- Steps: 1. As manager visit sql_library.php directly (its nav link is hidden) 2. As admin open it 3. Note the verification pills.
- Expected: manager receives the 403 "Not allowed" page (server gate); admin sees every example run live with green "reconciles" pills; the page still explains that this is an administrator-wide teaching view.
- Actual: Not executed
- Status: Not Run
- Notes: Fix 2026-10-25: the page was previously open to Project Managers (all-project leak) — see FIX_REPORT.

### TC-53 · JOIN examples
- Module: SQL course
- Input/SQL: SQL library > "Defect with project, reporter and assignee" example.
- Steps: 1. Open the example result 2. Compare the row count with `SELECT COUNT(*) FROM defects;` 3. Find an unassigned defect row.
- Expected: rows equal the defect count (17 after seed); LEFT JOIN keeps unassigned defects with a NULL assignee column.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-54 · Aggregates, GROUP BY and HAVING
- Module: SQL course
- Input/SQL: SQL library > "Defect counts by status" (GROUP BY) and "Components with at least five defects" (HAVING).
- Steps: 1. Run both examples 2. Confirm the reconciliation pill is green 3. Sum the status counts and compare with the total.
- Expected: GROUP BY counts sum to the total defects; HAVING lists components with >= 5 defects (seed expectation: Login, Grades, Checkout).
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-55 · Subqueries (scalar, IN, NOT EXISTS)
- Module: SQL course
- Input/SQL: SQL library subquery examples.
- Steps: 1. Run "Open defects older than the average open defect" 2. "Projects with no defects" 3. "Releases with unresolved critical defects".
- Expected: scalar subquery shows the average age and filters older rows; projects without defects list only Legacy Tools; the IN example lists every release targeted by an open Critical defect.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-56 · Views return sensible filtered data
- Module: SQL course / views
- Input/SQL: `SELECT COUNT(*) FROM v_open_defects;` `SELECT * FROM v_defect_summary_by_project ORDER BY project_key;` `SELECT * FROM v_qa_failure_summary WHERE failed_runs>0;` `SELECT * FROM v_release_readiness;`
- Steps: 1. Run each 2. Cross-check the summary open/closed numbers with `SELECT status,COUNT(*) FROM defects GROUP BY status;`
- Expected: v_open_defects excludes Closed/Duplicate/Not Reproducible/Won't Fix; the project summary shows 0 for Legacy Tools; the QA-failure view only shows defects with at least one run; release readiness matches the releases page.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-57 · Transaction with rollback leaves nothing behind
- Module: SQL course / transactions
- Input/SQL: UI SQL library > Run demo (rolls back); SQL: `SELECT COUNT(*) FROM projects WHERE project_key='ZZ';`
- Steps: 1. Run the live demo 2. Read the step table 3. Run the COUNT query.
- Expected: unique / FK / NOT NULL / ENUM / CHECK / immutable-history attempts all show "Rejected by the database"; after rollback the ZZ count is 0; the demo uses DML only (DDL would commit implicitly).
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-58 · Indexes and EXPLAIN match the real schema
- Module: SQL course / performance
- Input/SQL: SQL library > EXPLAIN example; SQL: `SELECT index_name, GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='defects' GROUP BY index_name;`
- Steps: 1. Open the example 2. Confirm the verification lists idx_defects_filter (project_id, status, priority, created_at) 3. Compare with the EXPLAIN key column 4. Run it twice after an OPTIMIZE TABLE if results vary.
- Expected: the verification lists idx_defects_filter; EXPLAIN typically shows possible_keys/key = idx_defects_filter for the equality prefix (project_id, status); the lesson explains that plans may differ — record what MariaDB actually chose (do not promise a specific plan).
- Actual: Not executed
- Status: Not Run
- Notes: The old lesson named a nonexistent idx_defects_project_status; corrected 2026-10-25.

### TC-59 · GRANT / REVOKE demonstration (manual, separate accounts)
- Module: SQL course / DB authorization
- Preconditions: phpMyAdmin or root console available.
- Input/SQL: run `database/grants_demo.sql` manually, then as bt_report@localhost: `SELECT COUNT(*) FROM bugtrail.defects;` and `UPDATE bugtrail.defects SET priority='Low' WHERE defect_id=1;`
- Steps: 1. Run the script as root 2. Read the SHOW GRANTS output 3. As bt_report run the two statements 4. Run the REVOKE DROP step 5. Optionally DROP USER to clean up.
- Expected: bt_report SELECT works; UPDATE fails with error 1142; GRANT/REVOKE outputs match; the demonstration stays separate from ordinary application operations (the web app itself never runs privilege statements).
- Actual: Not executed
- Status: Not Run
- Notes: Never point config/config.php at a privileged account in production.

## L · Security controls

### TC-60 · SQL injection resistance in the defect search
- Module: Security / input validation
- Input/SQL: UI defects.php search box: `' OR 1=1 -- ` then `%` then `\`.
- Steps: 1. Search each payload 2. Compare result counts with a benign search of the same visible string.
- Expected: LIKE wildcard/quote/backslash escaped; the payload matches nothing (or only literal text); row counts never jump to "all defects"; no SQL error pages.
- Actual: Not executed
- Status: Not Run
- Notes: Prepared statements with bound values everywhere; the SQL library has no free-form SQL box by design.

### TC-61 · XSS escaping on stored output
- Module: Security / output escaping
- Input/SQL: file a defect titled `<b>bug</b>`, description `<img src=x>`, comment `<script>alert(1)</script>`.
- Steps: 1. Open the defect page 2. View the page source where each value is rendered 3. Check the defects list row.
- Expected: markup displayed as text (`&lt;b&gt;...`); nothing executes; every dynamic value is run through e() (htmlspecialchars ENT_QUOTES).
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-62 · CSRF protection
- Module: Security / CSRF
- Input/SQL: curl / devtools POST of defect_new.php and a comment form without csrf, with an invalid csrf, then with a valid token.
- Steps: 1. POST without csrf 2. POST with an invalid value 3. Submit the normal UI form.
- Expected: missing/invalid token rejected with HTTP 419 and "Security check failed"; valid token accepted; logout also requires POST + CSRF.
- Actual: Not executed
- Status: Not Run
- Notes: 

### TC-63 · Passwords are hashed, never stored in clear text
- Module: Security / storage
- Input/SQL: `SELECT password_hash FROM users WHERE email='qa@bugtrail.local';`
- Steps: 1. Run the SELECT 2. Create a new user via Admin with password `Probe@1234` 3. SELECT that new row's hash 4. Search the codebase for plain-text password storage.
- Expected: hashes start with `$2y$` (bcrypt via password_hash); the clear-text password appears nowhere in tables, logs or pages.
- Actual: Not executed
- Status: Not Run
- Notes: 

## M · SQL EasyLab extended coverage

### TC-64 · Filtering extras: DISTINCT, IS NOT NULL, REGEXP
- Module: SQL course / filtering
- Input/SQL: SQL library > "Every severity/priority combination actually in use", "Resolved defects that really have a close timestamp", "Regular-expression match".
- Steps: 1. Open each card 2. Confirm the green "reconciles" pill 3. Compare each row count with its verification query.
- Expected: DISTINCT collapses duplicate pairs (no repeated severity/priority row); IS NOT NULL returns exactly the defects with a close timestamp; REGEXP matches the same titles as the three LIKE patterns in the verification.
- Actual: Executed 2026-11-02 — 6 distinct pairs, 5 closed defects, 4 REGEXP matches; all three pills green.
- Status: Pass
- Notes: Counts follow the seed data; the pass criterion is reconciliation, not the absolute number.

### TC-65 · SUM / MIN / MAX and numeric functions
- Module: SQL course / aggregates
- Input/SQL: SQL library > "Per-project totals and reporting window" and "ROUND / CEIL / FLOOR / ABS on grouped counts".
- Steps: 1. Open both cards 2. Count rows and compare with `SELECT COUNT(*) FROM projects;` 3. Check Legacy Tools (no defects) shows 0 closed, NULL first/latest report.
- Expected: one row per project (3); closed_defects sums to the closed total; MIN/MAX show the reporting window; ROUND/CEIL/FLOOR/ABS transform only the computed columns.
- Actual: Executed 2026-11-02 — 3 rows each; both pills green; Legacy Tools shows 0 and NULL timestamps.
- Status: Pass
- Notes: 

### TC-66 · RIGHT JOIN and FULL OUTER emulation
- Module: SQL course / joins
- Input/SQL: SQL library > "Every project, even those with no defects" and "Projects with defects or test cases — from both sides".
- Steps: 1. Open the RIGHT JOIN card; confirm Legacy Tools is present with 0 2. Open the FULL OUTER card; confirm no project appears twice and every project from either table appears once.
- Expected: RIGHT JOIN keeps all 3 projects (INNER JOIN would keep 2); the LEFT UNION RIGHT emulation returns the union of project ids in defects and test_cases without duplicates.
- Actual: Executed 2026-11-02 — 3 RIGHT JOIN rows; 2 FULL OUTER rows; both pills green.
- Status: Pass
- Notes: MariaDB has no FULL OUTER JOIN keyword; UNION of LEFT and RIGHT is the portable form.

### TC-67 · NATURAL JOIN / USING
- Module: SQL course / joins
- Input/SQL: SQL library > "Project members joined on their shared column name".
- Steps: 1. Open the card 2. Compare the row count with `SELECT COUNT(*) FROM project_members;` 3. Confirm project names resolve.
- Expected: one row per membership (13); the join happens on the shared project_id column.
- Actual: Executed 2026-11-02 — 13 rows; pill green.
- Status: Pass
- Notes: USING (project_id) is the explicit equivalent; NATURAL JOIN silently uses every same-named column.

### TC-68 · EXISTS and derived table
- Module: SQL course / subqueries
- Input/SQL: SQL library > "Projects that have at least one critical defect" and "Per-project counts computed first, then joined".
- Steps: 1. Open both cards 2. Compare row counts with the verification queries 3. Confirm the derived table returns one row per project that has defects.
- Expected: EXISTS returns only projects with a Critical defect (2); the derived-table query returns those same projects with their counts, newest report included.
- Actual: Executed 2026-11-02 — 2 rows each; both pills green.
- Status: Pass
- Notes: 

### TC-69 · Set operations: UNION ALL, INTERSECT, EXCEPT
- Module: SQL course / set operators
- Input/SQL: SQL library > "Activity feed: history events plus comments, duplicates kept", "People who both report and are assigned defects", "Developers/QA who have never been assigned a defect".
- Steps: 1. Open each card 2. For UNION ALL compare the row count with history + comments 3. For INTERSECT/EXCEPT compare with the JOIN / NOT EXISTS verification queries.
- Expected: UNION ALL keeps every row (94 = history + comments); INTERSECT returns the intersection of reporters and assignees (0 in the seed); EXCEPT returns Developer/QA users with no assigned defect (1).
- Actual: Executed 2026-11-02 — 94 / 0 / 1 rows; all three pills green.
- Status: Pass
- Notes: INTERSECT and EXCEPT require MariaDB 10.3+; both remove duplicates by default.

### TC-70 · CASE, string, date/time and NULL functions
- Module: SQL course / expressions
- Input/SQL: SQL library > "Risk band computed with CASE", "UPPER / LOWER / LENGTH / CONCAT / LEFT / SUBSTRING", "DATE_FORMAT / DATEDIFF / DATE_ADD INTERVAL", "Readable labels for missing values".
- Steps: 1. Open each card 2. Confirm every defect gets exactly one risk band 3. Check unassigned defects show "Unassigned" and missing components show "No component".
- Expected: one CASE row per defect (17); user rows equal `SELECT COUNT(*) FROM users;` (8: 7 seed + the email@gmail.com admin); 8 date rows; 10 COALESCE rows; every pill green.
- Actual: Executed 2026-11-02 — 17 / 8 / 8 / 10 rows; all four pills green.
- Status: Pass
- Notes: COALESCE/IFNULL only change display, never stored values.

### TC-71 · Metadata statements (SHOW / DESCRIBE / SHOW CREATE VIEW / SHOW TRIGGERS)
- Module: SQL course / metadata
- Input/SQL: SQL library > "List tables and views in the current database", "Column definitions of defects", "Read the stored definition of a view", "Triggers that protect the audit trail".
- Steps: 1. Open each card 2. Count rows against information_schema 3. Confirm the view definition and both history triggers appear.
- Expected: SHOW FULL TABLES lists 12 base tables and 4 views; DESCRIBE defects returns 23 columns; SHOW CREATE VIEW returns v_open_defects; SHOW TRIGGERS returns the two immutability triggers; all pills green.
- Actual: Executed 2026-11-02 — 16 objects, 23 columns, 1 view definition, 2 triggers; all pills green.
- Status: Pass
- Notes: 

### TC-72 · Temporary-table sandbox (DDL and DML)
- Module: SQL course / sandbox
- Preconditions: Administrator session; SQL library page.
- Steps: 1. Open "Live sandbox: DDL & DML on a temporary table" 2. Click "Run sandbox" 3. Read the 15-step table 4. Run `SHOW TABLES LIKE 'bt_sandbox';` afterward 5. Confirm the transaction demo still reports ZZ = 0.
- Expected: CREATE / multi-row INSERT / SELECT / UPDATE / ALTER ADD / MODIFY / CHANGE (rename) / CREATE INDEX all succeed; the CHECK violation and the SELECT after DROP are "Rejected as expected"; no unexpected error; `bt_sandbox` does not exist in the database afterwards (temporary table dropped with the connection); application tables untouched.
- Actual: Executed 2026-11-02 — 15 steps, 0 unexpected errors, 2 expected rejections (chk_bt_sandbox_qty, "table doesn't exist"); SHOW TABLES LIKE 'bt_sandbox' returned 0 rows; ZZ count 0.
- Status: Pass
- Notes: MariaDB 10.4 uses ALTER TABLE … CHANGE COLUMN to rename; RENAME COLUMN needs 10.5.2+ / MySQL 8.0. The sandbox therefore uses CHANGE COLUMN.

### TC-73 · Course coverage matrix is complete
- Module: SQL course / documentation
- Steps: 1. Scroll to "Course coverage matrix (SQL EasyLab → BugTrail)" 2. Check every SQL EasyLab category is present 3. Spot-check that each "Live query cards" / "sandbox" / "copy-ready" claim actually exists on the page.
- Expected: all 16 core course categories (Database Basics through Other Topics) appear with their topics and a destination; 19 matrix rows; every destination resolves to a card, sandbox step or copy-ready example.
- Actual: Executed 2026-11-02 — 19 rows, 16 categories, all destination claims verified (43 live cards, 12 copy-ready examples, 15 sandbox steps).
- Status: Pass
- Notes: The matrix is generated from sql_topic_coverage() in includes/sql_queries.php, so additions to the library stay visible.

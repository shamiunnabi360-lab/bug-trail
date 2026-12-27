-- ============================================================================
-- BugTrail  |  DEMO SEED DATA  (clearly labelled demo data, safe to re-run)
-- All accounts use the demo password:  Demo@1234
-- Running this file EMPTIES every BugTrail table first (admin "Reset" uses it).
-- Dates are relative to NOW() so the dashboard always looks current.
-- ============================================================================
USE bugtrail;
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE attachments;
TRUNCATE TABLE comments;
TRUNCATE TABLE test_runs;
TRUNCATE TABLE test_cases;
TRUNCATE TABLE fix_attempts;
TRUNCATE TABLE defect_history;
TRUNCATE TABLE defects;
TRUNCATE TABLE releases;
TRUNCATE TABLE components;
TRUNCATE TABLE project_members;
TRUNCATE TABLE projects;
TRUNCATE TABLE users;
SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO users (user_id, display_name, email, password_hash, role, is_active, created_at) VALUES
(1, 'Ada Admin (DEMO)', 'admin@bugtrail.local', '$2y$10$0nsC3kqsjUT5P7nCSzAuH.2NAG.m3Oaskfw6Jc7UZ77jvGqZcKlri', 'Administrator', 1, DATE_SUB(NOW(), INTERVAL 2160 HOUR)),
(2, 'Maya Manager (DEMO)', 'manager@bugtrail.local', '$2y$10$0nsC3kqsjUT5P7nCSzAuH.2NAG.m3Oaskfw6Jc7UZ77jvGqZcKlri', 'Project Manager', 1, DATE_SUB(NOW(), INTERVAL 2160 HOUR)),
(3, 'Omar Dev (DEMO)', 'omar@bugtrail.local', '$2y$10$0nsC3kqsjUT5P7nCSzAuH.2NAG.m3Oaskfw6Jc7UZ77jvGqZcKlri', 'Developer', 1, DATE_SUB(NOW(), INTERVAL 2160 HOUR)),
(4, 'Lina Dev (DEMO)', 'lina@bugtrail.local', '$2y$10$0nsC3kqsjUT5P7nCSzAuH.2NAG.m3Oaskfw6Jc7UZ77jvGqZcKlri', 'Developer', 1, DATE_SUB(NOW(), INTERVAL 2160 HOUR)),
(5, 'Nadia QA (DEMO)', 'qa@bugtrail.local', '$2y$10$0nsC3kqsjUT5P7nCSzAuH.2NAG.m3Oaskfw6Jc7UZ77jvGqZcKlri', 'QA Tester', 1, DATE_SUB(NOW(), INTERVAL 2160 HOUR)),
(6, 'Rafi Reporter (DEMO)', 'rafi@bugtrail.local', '$2y$10$0nsC3kqsjUT5P7nCSzAuH.2NAG.m3Oaskfw6Jc7UZ77jvGqZcKlri', 'Reporter', 1, DATE_SUB(NOW(), INTERVAL 2160 HOUR)),
(7, 'Sara Reporter (DEMO)', 'sara@bugtrail.local', '$2y$10$0nsC3kqsjUT5P7nCSzAuH.2NAG.m3Oaskfw6Jc7UZ77jvGqZcKlri', 'Reporter', 1, DATE_SUB(NOW(), INTERVAL 2160 HOUR));

INSERT INTO projects (project_id, project_key, name, description, created_by, created_at) VALUES
(1, 'CP', 'Campus Portal', '[DEMO] Student-facing web portal: login, grades, notifications.', 2, DATE_SUB(NOW(), INTERVAL 2160 HOUR)),
(2, 'PG', 'Pay Gateway', '[DEMO] Payment checkout and refund service.', 2, DATE_SUB(NOW(), INTERVAL 2160 HOUR)),
(3, 'LT', 'Legacy Tools', '[DEMO] Archived tooling project with no defects (used by the ''no defects'' subquery).', 2, DATE_SUB(NOW(), INTERVAL 2160 HOUR));

INSERT INTO project_members (project_id, user_id, project_role) VALUES
(1, 2, 'Owner'),
(1, 3, 'Member'),
(1, 4, 'Member'),
(1, 5, 'Member'),
(1, 6, 'Member'),
(1, 7, 'Member'),
(2, 2, 'Owner'),
(2, 3, 'Member'),
(2, 4, 'Member'),
(2, 5, 'Member'),
(2, 6, 'Member'),
(2, 7, 'Member'),
(3, 2, 'Owner');

INSERT INTO components (component_id, project_id, name) VALUES
(1, 1, 'Login'),
(2, 1, 'Grades'),
(3, 1, 'Notifications'),
(4, 2, 'Checkout'),
(5, 2, 'Refunds'),
(6, 1, 'Reports');

INSERT INTO releases (release_id, project_id, version, target_date, released_at, status) VALUES
(1, 1, '1.0.0', DATE(DATE_SUB(NOW(), INTERVAL 60 DAY)), DATE_SUB(NOW(), INTERVAL 1440 HOUR), 'Released'),
(2, 1, '1.1.0', DATE_ADD(CURDATE(), INTERVAL 7 DAY), NULL, 'In QA'),
(3, 1, '1.2.0', DATE_ADD(CURDATE(), INTERVAL 40 DAY), NULL, 'Planned'),
(4, 2, '0.9.0', DATE(DATE_SUB(NOW(), INTERVAL 30 DAY)), DATE_SUB(NOW(), INTERVAL 720 HOUR), 'Released'),
(5, 2, '1.0.0', DATE_ADD(CURDATE(), INTERVAL 21 DAY), NULL, 'Planned');

INSERT INTO defects (defect_id, defect_key, project_id, component_id, reporter_id, assignee_id, title, title_norm, description, reproduction_steps, expected_result, actual_result, environment, severity, priority, status, target_release_id, is_escaped, discovered_release_id, created_at, updated_at, closed_at, reopen_count) VALUES
(1, 'BT-000001', 1, 1, 6, 3, 'Login fails with trailing space in email', 'login fails with trailing space in email', 'Users whose email has a trailing space are told their credentials are wrong.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Users whose email has a trailing space are told their credentials are wrong.', 'Chrome 130 / XAMPP localhost', 'High', 'High', 'Closed', 1, 0, NULL, DATE_SUB(NOW(), INTERVAL 1680 HOUR), DATE_SUB(NOW(), INTERVAL 1320 HOUR), DATE_SUB(NOW(), INTERVAL 55 DAY), 0),
(2, 'BT-000002', 1, 2, 7, 4, 'Grade export shows wrong decimal rounding', 'grade export shows wrong decimal rounding', 'CSV export rounds 87.5 to 88 instead of keeping one decimal.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'CSV export rounds 87.5 to 88 instead of keeping one decimal.', 'Chrome 130 / XAMPP localhost', 'Medium', 'Medium', 'Reopened', 2, 0, NULL, DATE_SUB(NOW(), INTERVAL 1200 HOUR), DATE_SUB(NOW(), INTERVAL 480 HOUR), NULL, 1),
(3, 'BT-000003', 1, 1, 6, 3, 'Password reset link expires immediately', 'password reset link expires immediately', 'The emailed reset link is already invalid when the user clicks it.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'The emailed reset link is already invalid when the user clicks it.', 'Chrome 130 / XAMPP localhost', 'Critical', 'Urgent', 'In Progress', 2, 0, NULL, DATE_SUB(NOW(), INTERVAL 288 HOUR), DATE_SUB(NOW(), INTERVAL 120 HOUR), NULL, 0),
(4, 'BT-000004', 1, 3, 7, NULL, 'Notification badge count not cleared', 'notification badge count not cleared', 'The unread badge stays at 3 after all notifications are opened.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'The unread badge stays at 3 after all notifications are opened.', 'Chrome 130 / XAMPP localhost', 'Low', 'Low', 'New', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 48 HOUR), DATE_SUB(NOW(), INTERVAL 48 HOUR), NULL, 0),
(5, 'BT-000005', 1, 2, 6, NULL, 'Grade page slow for large classes', 'grade page slow for large classes', 'Grade page takes more than 8 seconds with 400+ students.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Grade page takes more than 8 seconds with 400+ students.', 'Chrome 130 / XAMPP localhost', 'Medium', 'High', 'Triaged', 2, 0, NULL, DATE_SUB(NOW(), INTERVAL 144 HOUR), DATE_SUB(NOW(), INTERVAL 120 HOUR), NULL, 0),
(6, 'BT-000006', 1, 6, 7, 4, 'Attendance report omits last row', 'attendance report omits last row', 'The attendance report is missing the final student row.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'The attendance report is missing the final student row.', 'Chrome 130 / XAMPP localhost', 'High', 'High', 'Assigned', 2, 0, NULL, DATE_SUB(NOW(), INTERVAL 120 HOUR), DATE_SUB(NOW(), INTERVAL 96 HOUR), NULL, 0),
(7, 'BT-000007', 1, 1, 6, 3, 'Session not invalidated after logout', 'session not invalidated after logout', 'After logout the old session cookie still allows back-button access.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'After logout the old session cookie still allows back-button access.', 'Chrome 130 / XAMPP localhost', 'Critical', 'Urgent', 'Ready for QA', 2, 0, NULL, DATE_SUB(NOW(), INTERVAL 216 HOUR), DATE_SUB(NOW(), INTERVAL 48 HOUR), NULL, 0),
(8, 'BT-000008', 1, 3, 7, 4, 'Email digest sent twice', 'email digest sent twice', 'Two identical digest emails arrive at 08:00.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Two identical digest emails arrive at 08:00.', 'Chrome 130 / XAMPP localhost', 'Medium', 'Medium', 'Verified', 2, 0, NULL, DATE_SUB(NOW(), INTERVAL 480 HOUR), DATE_SUB(NOW(), INTERVAL 192 HOUR), NULL, 0),
(9, 'BT-000009', 2, 4, 6, 3, 'Duplicate charge when Pay is double-clicked', 'duplicate charge when pay is double clicked', 'Clicking Pay twice quickly creates two charges.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Clicking Pay twice quickly creates two charges.', 'Chrome 130 / XAMPP localhost', 'Critical', 'Urgent', 'Closed', 5, 1, 4, DATE_SUB(NOW(), INTERVAL 600 HOUR), DATE_SUB(NOW(), INTERVAL 240 HOUR), DATE_SUB(NOW(), INTERVAL 10 DAY), 0),
(10, 'BT-000010', 2, 4, 7, 4, 'Coupon code accepts expired values', 'coupon code accepts expired values', 'Expired coupons are accepted at checkout.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Expired coupons are accepted at checkout.', 'Chrome 130 / XAMPP localhost', 'High', 'High', 'In Progress', 5, 0, NULL, DATE_SUB(NOW(), INTERVAL 192 HOUR), DATE_SUB(NOW(), INTERVAL 120 HOUR), NULL, 0),
(11, 'BT-000011', 2, 5, 6, NULL, 'Refund amount not rounded to 2 decimals', 'refund amount not rounded to 2 decimals', 'Refund of 10.005 is shown with three decimals.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Refund of 10.005 is shown with three decimals.', 'Chrome 130 / XAMPP localhost', 'Medium', 'Medium', 'New', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 24 HOUR), DATE_SUB(NOW(), INTERVAL 24 HOUR), NULL, 0),
(12, 'BT-000012', 2, 5, 7, 3, 'Refund email missing order id', 'refund email missing order id', 'Refund confirmation email does not include the order id.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Refund confirmation email does not include the order id.', 'Chrome 130 / XAMPP localhost', 'Low', 'Low', 'Won''t Fix', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 960 HOUR), DATE_SUB(NOW(), INTERVAL 720 HOUR), DATE_SUB(NOW(), INTERVAL 30 DAY), 0),
(13, 'BT-000013', 1, 1, 6, NULL, 'Login page footer has a typo', 'login page footer has a typo', 'Footer reads ''Copyrite''.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Footer reads ''Copyrite''.', 'Chrome 130 / XAMPP localhost', 'Low', 'Low', 'Duplicate', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 336 HOUR), DATE_SUB(NOW(), INTERVAL 312 HOUR), DATE_SUB(NOW(), INTERVAL 13 DAY), 0),
(14, 'BT-000014', 2, 4, 6, 4, 'Checkout crashes on empty cart', 'checkout crashes on empty cart', 'Opening checkout with an empty cart throws a server error.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Opening checkout with an empty cart throws a server error.', 'Chrome 130 / XAMPP localhost', 'High', 'High', 'Assigned', 5, 1, 4, DATE_SUB(NOW(), INTERVAL 216 HOUR), DATE_SUB(NOW(), INTERVAL 168 HOUR), NULL, 0),
(15, 'BT-000015', 2, 5, 7, NULL, 'Refund status label shows raw code', 'refund status label shows raw code', 'Refund status shows RF_PEND instead of ''Pending''.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Refund status shows RF_PEND instead of ''Pending''.', 'Chrome 130 / XAMPP localhost', 'Low', 'Low', 'Not Reproducible', NULL, 0, NULL, DATE_SUB(NOW(), INTERVAL 432 HOUR), DATE_SUB(NOW(), INTERVAL 384 HOUR), DATE_SUB(NOW(), INTERVAL 16 DAY), 0),
(16, 'BT-000016', 1, 2, 6, 3, 'Grade chart tooltip overlaps axis', 'grade chart tooltip overlaps axis', 'Tooltip covers the y-axis labels on small screens.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Tooltip covers the y-axis labels on small screens.', 'Chrome 130 / XAMPP localhost', 'Low', 'Medium', 'Ready for QA', 2, 0, NULL, DATE_SUB(NOW(), INTERVAL 192 HOUR), DATE_SUB(NOW(), INTERVAL 72 HOUR), NULL, 0),
(17, 'BT-000017', 1, 1, 7, NULL, 'Remember-me cookie ignored after browser restart', 'remember me cookie ignored after browser restart', 'Remember-me does not keep the user signed in.', '1. Open the page
2. Perform the action
3. Observe the result', 'Behaviour matches the specification.', 'Remember-me does not keep the user signed in.', 'Chrome 130 / XAMPP localhost', 'Medium', 'Medium', 'Triaged', 3, 0, NULL, DATE_SUB(NOW(), INTERVAL 96 HOUR), DATE_SUB(NOW(), INTERVAL 72 HOUR), NULL, 0);

INSERT INTO fix_attempts (fix_id, defect_id, developer_id, summary, version_reference, submitted_at, status) VALUES
(1, 1, 3, 'Trim whitespace from the email before lookup', 'v1.0.0-rc1', DATE_SUB(NOW(), INTERVAL 1440 HOUR), 'Passed'),
(2, 2, 4, 'Use decimal rounding helper in the CSV exporter', 'v1.0.0-rc3', DATE_SUB(NOW(), INTERVAL 1008 HOUR), 'Passed'),
(3, 3, 3, 'Extend reset-token lifetime to 60 minutes', 'v1.1.0-b2', DATE_SUB(NOW(), INTERVAL 168 HOUR), 'Failed'),
(4, 7, 3, 'Destroy the server session on logout', 'v1.1.0-b4', DATE_SUB(NOW(), INTERVAL 48 HOUR), 'Submitted'),
(5, 8, 4, 'De-duplicate the digest job with a lock', 'v1.1.0-b3', DATE_SUB(NOW(), INTERVAL 240 HOUR), 'Passed'),
(6, 9, 3, 'Disable Pay button after first click and add idempotency key', 'v0.9.0-rc1', DATE_SUB(NOW(), INTERVAL 336 HOUR), 'Passed'),
(7, 16, 3, 'Clamp tooltip position inside plot area', 'v1.1.0-b4', DATE_SUB(NOW(), INTERVAL 72 HOUR), 'Submitted');

INSERT INTO test_cases (test_case_id, project_id, component_id, title, preconditions, steps, expected_result, created_by, is_active) VALUES
(1, 1, 1, 'Login with an email that has trailing whitespace', 'A registered account exists.', '1. Open login
2. Enter ''user@x.com '' (trailing space)
3. Submit', 'User is signed in.', 5, 1),
(2, 1, 2, 'Grade export keeps one decimal place', 'Class has a grade of 87.5.', '1. Open Grades
2. Export CSV', 'CSV shows 87.5.', 5, 1),
(3, 1, 1, 'Password reset link stays valid for 60 minutes', 'User requested a reset.', '1. Request reset
2. Wait 5 minutes
3. Open link', 'Reset form opens.', 5, 1),
(4, 1, 1, 'Logout invalidates the session', 'User is signed in.', '1. Logout
2. Press browser Back
3. Reload', 'Login page is shown.', 5, 1),
(5, 1, 3, 'Digest email is sent exactly once', 'Digest enabled.', '1. Trigger digest job
2. Count emails', 'Exactly one email.', 5, 1),
(6, 2, 4, 'Pay button cannot double-charge', 'Cart has one item.', '1. Double-click Pay quickly', 'Exactly one charge is created.', 5, 1),
(7, 1, 2, 'Grade chart tooltip stays inside plot', 'Grades chart visible on a 360px screen.', '1. Hover a bar', 'Tooltip does not cover axis labels.', 5, 1);

INSERT INTO test_runs (test_run_id, test_case_id, defect_id, fix_id, tester_id, result, actual_result, build_reference, executed_at) VALUES
(1, 1, 1, 1, 5, 'Pass', 'User signed in as expected.', 'v1.0.0-rc1', DATE_SUB(NOW(), INTERVAL 1392 HOUR)),
(2, 2, 2, 2, 5, 'Pass', 'CSV shows 87.5.', 'v1.0.0-rc3', DATE_SUB(NOW(), INTERVAL 960 HOUR)),
(3, 3, 3, 3, 5, 'Fail', 'Link was already expired after 2 minutes.', 'v1.1.0-b2', DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(4, 5, 8, 5, 5, 'Pass', 'Single email received.', 'v1.1.0-b3', DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(5, 6, 9, 6, 5, 'Pass', 'One charge created.', 'v0.9.0-rc1', DATE_SUB(NOW(), INTERVAL 288 HOUR)),
(6, 7, 16, 7, 5, 'Blocked', 'Staging chart service was down.', 'v1.1.0-b4', DATE_SUB(NOW(), INTERVAL 24 HOUR));

INSERT INTO defect_history (defect_id, actor_id, event_type, old_value, new_value, note, created_at) VALUES
(1, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 1680 HOUR)),
(1, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 1656 HOUR)),
(1, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 1632 HOUR)),
(1, 2, 'assignment', NULL, 'Omar Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 1632 HOUR)),
(1, 3, 'status_change', 'Assigned', 'In Progress', NULL, DATE_SUB(NOW(), INTERVAL 1584 HOUR)),
(1, 3, 'status_change', 'In Progress', 'Ready for QA', NULL, DATE_SUB(NOW(), INTERVAL 1440 HOUR)),
(1, 5, 'qa_result', NULL, 'Pass', 'Run #1 (v1.0.0-rc1)', DATE_SUB(NOW(), INTERVAL 1392 HOUR)),
(1, 5, 'status_change', 'Ready for QA', 'Verified', 'QA Pass recorded.', DATE_SUB(NOW(), INTERVAL 1368 HOUR)),
(1, 2, 'status_change', 'Verified', 'Closed', NULL, DATE_SUB(NOW(), INTERVAL 1320 HOUR)),
(2, 7, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 1200 HOUR)),
(2, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 1176 HOUR)),
(2, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 1152 HOUR)),
(2, 2, 'assignment', NULL, 'Lina Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 1152 HOUR)),
(2, 4, 'status_change', 'Assigned', 'In Progress', NULL, DATE_SUB(NOW(), INTERVAL 1104 HOUR)),
(2, 4, 'status_change', 'In Progress', 'Ready for QA', NULL, DATE_SUB(NOW(), INTERVAL 1008 HOUR)),
(2, 5, 'status_change', 'Ready for QA', 'Verified', 'QA Pass recorded.', DATE_SUB(NOW(), INTERVAL 960 HOUR)),
(12, 7, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 960 HOUR)),
(2, 5, 'qa_result', NULL, 'Pass', 'Run #2 (v1.0.0-rc3)', DATE_SUB(NOW(), INTERVAL 960 HOUR)),
(12, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 936 HOUR)),
(2, 2, 'status_change', 'Verified', 'Closed', NULL, DATE_SUB(NOW(), INTERVAL 912 HOUR)),
(12, 2, 'status_change', 'Triaged', 'Won''t Fix', 'Cosmetic; email template is being replaced.', DATE_SUB(NOW(), INTERVAL 720 HOUR)),
(9, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 600 HOUR)),
(9, 2, 'escaped', NULL, 'Escaped to release PG 0.9.0', 'Found by customers after release', DATE_SUB(NOW(), INTERVAL 600 HOUR)),
(9, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 576 HOUR)),
(9, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 576 HOUR)),
(9, 2, 'assignment', NULL, 'Omar Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 576 HOUR)),
(9, 3, 'status_change', 'Assigned', 'In Progress', NULL, DATE_SUB(NOW(), INTERVAL 528 HOUR)),
(2, 2, 'status_change', 'Closed', 'Reopened', 'Rounding bug seen again on a new term''s export.', DATE_SUB(NOW(), INTERVAL 480 HOUR)),
(8, 7, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 480 HOUR)),
(8, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 456 HOUR)),
(8, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 456 HOUR)),
(8, 2, 'assignment', NULL, 'Lina Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 456 HOUR)),
(15, 7, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 432 HOUR)),
(8, 4, 'status_change', 'Assigned', 'In Progress', NULL, DATE_SUB(NOW(), INTERVAL 408 HOUR)),
(15, 2, 'status_change', 'New', 'Not Reproducible', 'Could not reproduce on 3 builds.', DATE_SUB(NOW(), INTERVAL 384 HOUR)),
(9, 3, 'status_change', 'In Progress', 'Ready for QA', NULL, DATE_SUB(NOW(), INTERVAL 336 HOUR)),
(13, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 336 HOUR)),
(13, 2, 'status_change', 'New', 'Duplicate', 'Already tracked in the UI polish backlog.', DATE_SUB(NOW(), INTERVAL 312 HOUR)),
(3, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 288 HOUR)),
(9, 5, 'status_change', 'Ready for QA', 'Verified', 'QA Pass recorded.', DATE_SUB(NOW(), INTERVAL 288 HOUR)),
(9, 5, 'qa_result', NULL, 'Pass', 'Run #5 (v0.9.0-rc1)', DATE_SUB(NOW(), INTERVAL 288 HOUR)),
(3, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 264 HOUR)),
(3, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 264 HOUR)),
(3, 2, 'assignment', NULL, 'Omar Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 264 HOUR)),
(3, 3, 'status_change', 'Assigned', 'In Progress', NULL, DATE_SUB(NOW(), INTERVAL 240 HOUR)),
(8, 4, 'status_change', 'In Progress', 'Ready for QA', NULL, DATE_SUB(NOW(), INTERVAL 240 HOUR)),
(9, 2, 'status_change', 'Verified', 'Closed', NULL, DATE_SUB(NOW(), INTERVAL 240 HOUR)),
(7, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 216 HOUR)),
(14, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 216 HOUR)),
(14, 2, 'escaped', NULL, 'Escaped to release PG 0.9.0', 'Found by customers after release', DATE_SUB(NOW(), INTERVAL 216 HOUR)),
(7, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(7, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(7, 2, 'assignment', NULL, 'Omar Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(8, 5, 'status_change', 'Ready for QA', 'Verified', 'QA Pass recorded.', DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(10, 7, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(14, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(16, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(8, 5, 'qa_result', NULL, 'Pass', 'Run #4 (v1.1.0-b3)', DATE_SUB(NOW(), INTERVAL 192 HOUR)),
(3, 3, 'status_change', 'In Progress', 'Ready for QA', NULL, DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(7, 3, 'status_change', 'Assigned', 'In Progress', NULL, DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(10, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(10, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(10, 2, 'assignment', NULL, 'Lina Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(14, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(14, 2, 'assignment', NULL, 'Lina Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(16, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(16, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(16, 2, 'assignment', NULL, 'Omar Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(3, 3, 'fix_submitted', NULL, 'v1.1.0-b2', 'Extend reset-token lifetime to 60 minutes', DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(5, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 144 HOUR)),
(16, 3, 'status_change', 'Assigned', 'In Progress', NULL, DATE_SUB(NOW(), INTERVAL 144 HOUR)),
(3, 5, 'status_change', 'Ready for QA', 'In Progress', 'QA run #3 failed: returned to development.', DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(5, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(6, 7, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(10, 4, 'status_change', 'Assigned', 'In Progress', NULL, DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(3, 5, 'qa_result', NULL, 'Fail', 'Run #3 (v1.1.0-b2): link expired after 2 minutes', DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(5, 2, 'priority_change', 'Medium', 'High', 'Large classes affected', DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(6, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 96 HOUR)),
(6, 2, 'status_change', 'Triaged', 'Assigned', NULL, DATE_SUB(NOW(), INTERVAL 96 HOUR)),
(6, 2, 'assignment', NULL, 'Lina Dev (DEMO)', 'Assigned during triage', DATE_SUB(NOW(), INTERVAL 96 HOUR)),
(17, 7, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 96 HOUR)),
(16, 3, 'status_change', 'In Progress', 'Ready for QA', NULL, DATE_SUB(NOW(), INTERVAL 72 HOUR)),
(17, 2, 'status_change', 'New', 'Triaged', NULL, DATE_SUB(NOW(), INTERVAL 72 HOUR)),
(16, 3, 'fix_submitted', NULL, 'v1.1.0-b4', 'Clamp tooltip position inside plot area', DATE_SUB(NOW(), INTERVAL 72 HOUR)),
(4, 7, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 48 HOUR)),
(7, 3, 'status_change', 'In Progress', 'Ready for QA', NULL, DATE_SUB(NOW(), INTERVAL 48 HOUR)),
(7, 3, 'fix_submitted', NULL, 'v1.1.0-b4', 'Destroy the server session on logout', DATE_SUB(NOW(), INTERVAL 48 HOUR)),
(11, 6, 'created', NULL, 'New', 'Defect reported', DATE_SUB(NOW(), INTERVAL 24 HOUR)),
(16, 5, 'qa_result', NULL, 'Blocked', 'Run #6 (v1.1.0-b4): staging chart service down', DATE_SUB(NOW(), INTERVAL 24 HOUR));

INSERT INTO comments (defect_id, author_id, body, created_at) VALUES
(3, 6, 'Happens on every attempt, even immediately after requesting the link.', DATE_SUB(NOW(), INTERVAL 288 HOUR)),
(3, 3, 'Token TTL was 0 on staging config; extended in b2.', DATE_SUB(NOW(), INTERVAL 168 HOUR)),
(3, 5, 'Still failing on b2, details in run #3.', DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(9, 2, 'Customers reported double charges after 0.9.0 went live.', DATE_SUB(NOW(), INTERVAL 576 HOUR)),
(2, 7, 'Seen again after the new term import.', DATE_SUB(NOW(), INTERVAL 480 HOUR));

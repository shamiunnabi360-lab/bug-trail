# Roles and workflow
Lifecycle: New > Triaged > Assigned > In Progress > Ready for QA > Verified > Closed.
- A Manager can also record Duplicate / Not Reproducible / Won't Fix (justification note required) from pre-verification states.
- Ready for QA is reached only by a developer submitting a fix attempt; Verified or back to In Progress only by a QA run (Pass / Fail).
- Closed > Reopened (Manager or QA, note required); reopen keeps all history and increments `reopen_count`.
- Every transition writes an immutable `defect_history` row (triggers reject UPDATE/DELETE).

| Role | Can do |
|---|---|
| Reporter | create defects, comment, follow status |
| Developer | see assigned defects, start work, submit fixes |
| QA Tester | manage test cases, record Pass/Fail/Blocked, reopen |
| Project Manager | triage, assign, releases, projects, reports, close |
| Administrator | users, audit history, demo reset |
All checks are enforced server-side in PHP.

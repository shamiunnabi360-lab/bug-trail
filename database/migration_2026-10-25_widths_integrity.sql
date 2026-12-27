-- ============================================================================
-- BugTrail | MIGRATION 2026-10-25: column widths + same-project integrity
-- Run this ONCE on an existing BugTrail database that was created with an
-- older schema. A fresh install does not need it: schema.sql already has
-- all of these changes.
--
-- What it does (non-destructive; no data is dropped or rewritten):
--   1. Widens columns so schema limits match application validation:
--        projects.project_key   VARCHAR(6)  -> VARCHAR(10)
--        defects.title          VARCHAR(150)-> VARCHAR(200)
--        defects.title_norm     VARCHAR(150)-> VARCHAR(200)
--        defects.environment    VARCHAR(150)-> VARCHAR(200)
--        test_cases.title       VARCHAR(150)-> VARCHAR(200)
--   2. Adds composite UNIQUE keys so parents can be referenced together
--      with their project id, then adds composite FOREIGN KEYs that enforce
--      "same project" relationships at the database level:
--        defects.component_id        must belong to the defect's project
--        defects.target_release_id   must belong to the defect's project
--        defects.discovered_release_id must belong to the defect's project
--        defects.reporter_id / assignee_id must be members of the project
--        test_cases.component_id     must belong to the test case's project
--        test_cases.created_by       must be a member of the project
--   3. Replaces two single-column indexes with composites
--      (idx_defects_component -> (component_id, project_id),
--       idx_defects_discovered -> (discovered_release_id, project_id))
--      and adds the FK child indexes.
--
-- Notes:
--   * Run as root (or an account with ALTER + REFERENCES privilege).
--   * If any FK creation fails with 1452, existing rows violate the rule;
--     fix those rows first (this is exactly what the migration protects you
--     from: cross-project references created before the constraint existed).
--   * Side effect (intended): an administrator can no longer remove a member
--     who is the reporter/assignee of a defect or the creator of a test case
--     in that project; MySQL rejects the DELETE until the record is unchanged.
--   * Re-running this script errors on the already-applied parts; that is
--     harmless — check which statements already applied.
-- ============================================================================

USE bugtrail;

-- ---------------------------------------------------------------- step 1
ALTER TABLE projects   MODIFY project_key VARCHAR(10)  NOT NULL;
ALTER TABLE defects    MODIFY title       VARCHAR(200) NOT NULL,
                       MODIFY title_norm  VARCHAR(200) NOT NULL,
                       MODIFY environment VARCHAR(200) NULL;
ALTER TABLE test_cases MODIFY title       VARCHAR(200) NOT NULL;

-- ---------------------------------------------------------------- step 2
ALTER TABLE components ADD UNIQUE KEY uq_components_id_project (component_id, project_id);
ALTER TABLE releases   ADD UNIQUE KEY uq_releases_id_project   (release_id, project_id);

-- ---------------------------------------------------------------- step 3
ALTER TABLE defects
  ADD KEY idx_defects_project_reporter   (project_id, reporter_id),
  ADD KEY idx_defects_project_assignee   (project_id, assignee_id);
ALTER TABLE test_cases
  ADD KEY idx_tc_component        (component_id, project_id),
  ADD KEY idx_tc_project_creator  (project_id, created_by);

ALTER TABLE defects
  DROP KEY idx_defects_component,
  ADD  KEY idx_defects_component (component_id, project_id),
  DROP KEY idx_defects_discovered,
  ADD  KEY idx_defects_discovered (discovered_release_id, project_id);

-- ---------------------------------------------------------------- step 4
-- Composite FKs: "child record belongs to the same project".
ALTER TABLE defects
  ADD CONSTRAINT fk_defects_component_project  FOREIGN KEY (component_id, project_id)
      REFERENCES components (component_id, project_id),
  ADD CONSTRAINT fk_defects_target_project     FOREIGN KEY (target_release_id, project_id)
      REFERENCES releases (release_id, project_id),
  ADD CONSTRAINT fk_defects_discovered_project FOREIGN KEY (discovered_release_id, project_id)
      REFERENCES releases (release_id, project_id),
  ADD CONSTRAINT fk_defects_project_reporter   FOREIGN KEY (project_id, reporter_id)
      REFERENCES project_members (project_id, user_id),
  ADD CONSTRAINT fk_defects_project_assignee   FOREIGN KEY (project_id, assignee_id)
      REFERENCES project_members (project_id, user_id);

ALTER TABLE test_cases
  ADD CONSTRAINT fk_tc_component_project  FOREIGN KEY (component_id, project_id)
      REFERENCES components (component_id, project_id),
  ADD CONSTRAINT fk_tc_project_creator    FOREIGN KEY (project_id, created_by)
      REFERENCES project_members (project_id, user_id);

-- ---------------------------------------------------------------- verify
-- Both rows below must be empty ("same project" relationships all valid):
SELECT 'defects with x-project component' AS problem, d.defect_id
FROM defects d LEFT JOIN components c
  ON c.component_id = d.component_id AND c.project_id = d.project_id
WHERE d.component_id IS NOT NULL AND c.component_id IS NULL
UNION ALL
SELECT 'defects with foreign reporter/assignee', d.defect_id
FROM defects d
WHERE NOT EXISTS (SELECT 1 FROM project_members m
                   WHERE m.project_id = d.project_id AND m.user_id = d.reporter_id)
   OR (d.assignee_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM project_members m
                   WHERE m.project_id = d.project_id AND m.user_id = d.assignee_id))
UNION ALL
SELECT 'defects targeting a foreign release', d.defect_id
FROM defects d LEFT JOIN releases r
  ON r.release_id = d.target_release_id AND r.project_id = d.project_id
WHERE d.target_release_id IS NOT NULL AND r.release_id IS NULL;

SHOW CREATE TABLE defects\G

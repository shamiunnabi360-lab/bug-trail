-- =====================================================================
-- BugTrail  |  AUTHORITATIVE SCHEMA  (the only schema file)
-- Target : XAMPP MariaDB 10.4+ / MySQL 8.0.16+ (CHECK constraints enforced)
-- Engine : InnoDB, utf8mb4
-- Import : phpMyAdmin > Import, or:  mysql -u root < database/schema.sql
-- WARNING: this script DROPS and recreates every BugTrail table.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS bugtrail
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bugtrail;

SET FOREIGN_KEY_CHECKS = 0;
DROP VIEW  IF EXISTS v_open_defects;
DROP VIEW  IF EXISTS v_defect_summary_by_project;
DROP VIEW  IF EXISTS v_release_readiness;
DROP VIEW  IF EXISTS v_qa_failure_summary;
DROP TABLE IF EXISTS attachments;
DROP TABLE IF EXISTS comments;
DROP TABLE IF EXISTS test_runs;
DROP TABLE IF EXISTS test_cases;
DROP TABLE IF EXISTS fix_attempts;
DROP TABLE IF EXISTS defect_history;
DROP TABLE IF EXISTS defects;
DROP TABLE IF EXISTS releases;
DROP TABLE IF EXISTS components;
DROP TABLE IF EXISTS project_members;
DROP TABLE IF EXISTS projects;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------- users
CREATE TABLE users (
  user_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  display_name  VARCHAR(80)  NOT NULL,
  email         VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('Reporter','Developer','QA Tester','Project Manager','Administrator') NOT NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email),
  CONSTRAINT chk_users_active CHECK (is_active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------- projects
CREATE TABLE projects (
  project_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_key  VARCHAR(10)  NOT NULL,
  name         VARCHAR(100) NOT NULL,
  description  TEXT NULL,
  created_by   INT UNSIGNED NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (project_id),
  UNIQUE KEY uq_projects_key (project_key),
  CONSTRAINT fk_projects_creator FOREIGN KEY (created_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE project_members (
  project_id   INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  project_role VARCHAR(30)  NOT NULL DEFAULT 'Member',
  PRIMARY KEY (project_id, user_id),
  CONSTRAINT fk_pm_project FOREIGN KEY (project_id) REFERENCES projects(project_id),
  CONSTRAINT fk_pm_user    FOREIGN KEY (user_id)    REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE components (
  component_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id   INT UNSIGNED NOT NULL,
  name         VARCHAR(80)  NOT NULL,
  PRIMARY KEY (component_id),
  UNIQUE KEY uq_components_project_name (project_id, name),
  UNIQUE KEY uq_components_id_project (component_id, project_id),
  CONSTRAINT fk_components_project FOREIGN KEY (project_id) REFERENCES projects(project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE releases (
  release_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id  INT UNSIGNED NOT NULL,
  version     VARCHAR(30)  NOT NULL,
  target_date DATE         NULL,
  released_at DATETIME     NULL,
  status      ENUM('Planned','In QA','Released','Cancelled') NOT NULL DEFAULT 'Planned',
  PRIMARY KEY (release_id),
  UNIQUE KEY uq_releases_project_version (project_id, version),
  UNIQUE KEY uq_releases_id_project (release_id, project_id),
  CONSTRAINT fk_releases_project FOREIGN KEY (project_id) REFERENCES projects(project_id),
  CONSTRAINT chk_release_released CHECK (
       (status = 'Released' AND released_at IS NOT NULL)
    OR (status <> 'Released' AND released_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------- defects
-- severity / priority / status are ENUMs so ORDER BY follows the logical
-- order (Low < Medium < High < Critical/Urgent; lifecycle order for status).
-- Same-project integrity: the composite foreign keys
-- (fk_defects_component_project, fk_defects_target_project,
--  fk_defects_discovered_project, fk_defects_project_reporter,
--  fk_defects_project_assignee, and the test_cases pair below) guarantee that
-- a defect's component / target / discovered release / reporter / assignee
-- belong to the SAME project as the defect, at the database level.
-- With MATCH SIMPLE semantics a NULL in any FK column satisfies the rule.
-- A defect is only counted for an EXPLAIN lesson by idx_defects_filter
-- (project_id, status, priority, created_at): see the SQL-library lesson.
CREATE TABLE defects (
  defect_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  defect_key           VARCHAR(12)  NOT NULL,
  project_id           INT UNSIGNED NOT NULL,
  component_id         INT UNSIGNED NULL,
  reporter_id          INT UNSIGNED NOT NULL,
  assignee_id          INT UNSIGNED NULL,
  title                VARCHAR(200) NOT NULL,
  title_norm           VARCHAR(200) NOT NULL,   -- normalised title for advisory duplicate detection
  description          TEXT         NOT NULL,
  reproduction_steps   TEXT NULL,
  expected_result      TEXT NULL,
  actual_result        TEXT NULL,
  environment          VARCHAR(200) NULL,
  severity             ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
  priority             ENUM('Low','Medium','High','Urgent')   NOT NULL DEFAULT 'Medium',
  status               ENUM('New','Triaged','Assigned','In Progress','Ready for QA',
                            'Verified','Closed','Reopened','Duplicate','Not Reproducible','Won''t Fix')
                       NOT NULL DEFAULT 'New',
  target_release_id    INT UNSIGNED NULL,
  is_escaped           TINYINT(1)   NOT NULL DEFAULT 0,
  discovered_release_id INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  closed_at            DATETIME NULL,
  reopen_count         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (defect_id),
  UNIQUE KEY uq_defects_key (defect_key),
  KEY idx_defects_filter   (project_id, status, priority, created_at),
  KEY idx_defects_assignee (assignee_id, status),
  KEY idx_defects_target   (target_release_id, severity, status),
  KEY idx_defects_discovered (discovered_release_id, project_id),
  KEY idx_defects_title_norm (project_id, title_norm),
  KEY idx_defects_component (component_id, project_id),
  KEY idx_defects_reporter (reporter_id),
  KEY idx_defects_project_reporter (project_id, reporter_id),
  KEY idx_defects_project_assignee (project_id, assignee_id),
  CONSTRAINT fk_defects_project   FOREIGN KEY (project_id)   REFERENCES projects(project_id),
  CONSTRAINT fk_defects_component FOREIGN KEY (component_id) REFERENCES components(component_id),
  CONSTRAINT fk_defects_component_project FOREIGN KEY (component_id, project_id) REFERENCES components(component_id, project_id),
  CONSTRAINT fk_defects_reporter  FOREIGN KEY (reporter_id)  REFERENCES users(user_id),
  CONSTRAINT fk_defects_project_reporter FOREIGN KEY (project_id, reporter_id) REFERENCES project_members(project_id, user_id),
  CONSTRAINT fk_defects_project_assignee FOREIGN KEY (project_id, assignee_id) REFERENCES project_members(project_id, user_id),
  CONSTRAINT fk_defects_assignee  FOREIGN KEY (assignee_id)  REFERENCES users(user_id),
  CONSTRAINT fk_defects_target    FOREIGN KEY (target_release_id)     REFERENCES releases(release_id),
  CONSTRAINT fk_defects_target_project  FOREIGN KEY (target_release_id, project_id)   REFERENCES releases(release_id, project_id),
  CONSTRAINT fk_defects_discovered FOREIGN KEY (discovered_release_id) REFERENCES releases(release_id),
  CONSTRAINT fk_defects_discovered_project FOREIGN KEY (discovered_release_id, project_id) REFERENCES releases(release_id, project_id),
  CONSTRAINT chk_defect_closed CHECK (
       (status IN ('Closed','Duplicate','Not Reproducible','Won''t Fix') AND closed_at IS NOT NULL)
    OR (status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix') AND closed_at IS NULL)),
  CONSTRAINT chk_defect_escaped CHECK (is_escaped IN (0,1) AND (is_escaped = 0 OR discovered_release_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------- defect_history
-- Immutable audit trail: triggers below reject UPDATE and DELETE.
CREATE TABLE defect_history (
  history_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  defect_id  INT UNSIGNED NOT NULL,
  actor_id   INT UNSIGNED NOT NULL,
  event_type VARCHAR(30)  NOT NULL,   -- created, status_change, assignment, priority, severity, fix_submitted, qa_result, escaped, note ...
  old_value  VARCHAR(255) NULL,
  new_value  VARCHAR(255) NULL,
  note       TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (history_id),
  KEY idx_history_defect (defect_id, created_at),
  KEY idx_history_type (event_type, created_at),
  CONSTRAINT fk_history_defect FOREIGN KEY (defect_id) REFERENCES defects(defect_id),
  CONSTRAINT fk_history_actor  FOREIGN KEY (actor_id)  REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER trg_history_no_update BEFORE UPDATE ON defect_history
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'defect_history is immutable: UPDATE rejected';

CREATE TRIGGER trg_history_no_delete BEFORE DELETE ON defect_history
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'defect_history is immutable: DELETE rejected';

-- --------------------------------------------------------- fix_attempts
CREATE TABLE fix_attempts (
  fix_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  defect_id         INT UNSIGNED NOT NULL,
  developer_id      INT UNSIGNED NOT NULL,
  summary           TEXT NOT NULL,
  version_reference VARCHAR(60) NOT NULL,
  submitted_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status            ENUM('Submitted','Passed','Failed') NOT NULL DEFAULT 'Submitted',
  PRIMARY KEY (fix_id),
  KEY idx_fix_defect (defect_id, submitted_at),
  CONSTRAINT fk_fix_defect FOREIGN KEY (defect_id)    REFERENCES defects(defect_id),
  CONSTRAINT fk_fix_dev    FOREIGN KEY (developer_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------- test_cases
CREATE TABLE test_cases (
  test_case_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id    INT UNSIGNED NOT NULL,
  component_id  INT UNSIGNED NULL,
  title         VARCHAR(200) NOT NULL,
  preconditions TEXT NULL,
  steps         TEXT NOT NULL,
  expected_result TEXT NOT NULL,
  reference_link VARCHAR(255) NULL,
  created_by    INT UNSIGNED NOT NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (test_case_id),
  KEY idx_tc_project (project_id, is_active),
  KEY idx_tc_component (component_id, project_id),
  KEY idx_tc_project_creator (project_id, created_by),
  CONSTRAINT fk_tc_project   FOREIGN KEY (project_id)   REFERENCES projects(project_id),
  CONSTRAINT fk_tc_component FOREIGN KEY (component_id) REFERENCES components(component_id),
  CONSTRAINT fk_tc_component_project FOREIGN KEY (component_id, project_id) REFERENCES components(component_id, project_id),
  CONSTRAINT fk_tc_project_creator FOREIGN KEY (project_id, created_by) REFERENCES project_members(project_id, user_id),
  CONSTRAINT fk_tc_creator   FOREIGN KEY (created_by)   REFERENCES users(user_id),
  CONSTRAINT chk_tc_active CHECK (is_active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------ test_runs
CREATE TABLE test_runs (
  test_run_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  test_case_id    INT UNSIGNED NOT NULL,
  defect_id       INT UNSIGNED NULL,
  fix_id          INT UNSIGNED NULL,
  tester_id       INT UNSIGNED NOT NULL,
  result          VARCHAR(10)  NOT NULL,
  actual_result   TEXT NOT NULL,
  build_reference VARCHAR(60)  NOT NULL,
  executed_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (test_run_id),
  KEY idx_runs_defect (defect_id, result),
  KEY idx_runs_case (test_case_id, executed_at),
  CONSTRAINT fk_runs_case   FOREIGN KEY (test_case_id) REFERENCES test_cases(test_case_id),
  CONSTRAINT fk_runs_defect FOREIGN KEY (defect_id)    REFERENCES defects(defect_id),
  CONSTRAINT fk_runs_fix    FOREIGN KEY (fix_id)       REFERENCES fix_attempts(fix_id),
  CONSTRAINT fk_runs_tester FOREIGN KEY (tester_id)    REFERENCES users(user_id),
  CONSTRAINT chk_runs_result CHECK (result IN ('Pass','Fail','Blocked'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------- comments, attachments
CREATE TABLE comments (
  comment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  defect_id  INT UNSIGNED NOT NULL,
  author_id  INT UNSIGNED NOT NULL,
  body       TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (comment_id),
  KEY idx_comments_defect (defect_id, created_at),
  CONSTRAINT fk_comments_defect FOREIGN KEY (defect_id) REFERENCES defects(defect_id),
  CONSTRAINT fk_comments_author FOREIGN KEY (author_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table exists per the PRD schema; the upload UI is deferred (PRD section 14).
CREATE TABLE attachments (
  attachment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  defect_id     INT UNSIGNED NOT NULL,
  uploaded_by   INT UNSIGNED NOT NULL,
  original_name VARCHAR(200) NOT NULL,
  stored_path   VARCHAR(255) NOT NULL,
  mime_type     VARCHAR(100) NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (attachment_id),
  CONSTRAINT fk_att_defect FOREIGN KEY (defect_id)   REFERENCES defects(defect_id),
  CONSTRAINT fk_att_user   FOREIGN KEY (uploaded_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- views
-- "Open" = not Closed / Duplicate / Not Reproducible / Won't Fix.
-- "Unresolved" (release gating) additionally excludes Verified.
CREATE VIEW v_open_defects AS
SELECT defect_id, defect_key, project_id, component_id, title, severity,
       priority, status, assignee_id, target_release_id, created_at
FROM defects
WHERE status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix');

CREATE VIEW v_defect_summary_by_project AS
SELECT p.project_id, p.project_key, p.name AS project_name,
       COUNT(d.defect_id) AS total_defects,
       COALESCE(SUM(d.status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')), 0) AS open_defects,
       COALESCE(SUM(d.status = 'Closed'), 0) AS closed_defects,
       COALESCE(SUM(d.severity = 'Critical' AND d.status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')), 0) AS critical_open,
       COALESCE(SUM(d.is_escaped), 0)       AS escaped_defects,
       COALESCE(SUM(d.reopen_count > 0), 0) AS reopened_defects
FROM projects p
LEFT JOIN defects d ON d.project_id = p.project_id
GROUP BY p.project_id, p.project_key, p.name;

CREATE VIEW v_release_readiness AS
SELECT r.release_id, r.project_id, p.project_key, r.version, r.status, r.target_date,
  (SELECT COUNT(*) FROM defects d
     WHERE d.target_release_id = r.release_id)                       AS targeted_defects,
  (SELECT COUNT(*) FROM defects d
     WHERE d.target_release_id = r.release_id
       AND d.severity IN ('High','Critical')
       AND d.status NOT IN ('Verified','Closed','Duplicate','Not Reproducible','Won''t Fix')) AS unresolved_high_critical,
  (SELECT COUNT(*) FROM test_runs tr JOIN defects d ON d.defect_id = tr.defect_id
     WHERE d.target_release_id = r.release_id AND tr.result = 'Fail'
       AND d.status NOT IN ('Verified','Closed','Duplicate','Not Reproducible','Won''t Fix')) AS failed_qa_runs,
  (SELECT COUNT(*) FROM defects d
     WHERE d.discovered_release_id = r.release_id AND d.is_escaped = 1) AS escaped_defects
FROM releases r
JOIN projects p ON p.project_id = r.project_id;

CREATE VIEW v_qa_failure_summary AS
SELECT d.defect_id, d.defect_key, d.title, d.project_id, d.status, d.reopen_count,
       COUNT(tr.test_run_id)    AS total_runs,
       SUM(tr.result = 'Fail')    AS failed_runs,
       SUM(tr.result = 'Blocked') AS blocked_runs,
       SUM(tr.result = 'Pass')    AS passed_runs,
       MAX(CASE WHEN tr.result = 'Fail' THEN tr.executed_at END) AS last_failure_at
FROM defects d
JOIN test_runs tr ON tr.defect_id = d.defect_id
GROUP BY d.defect_id, d.defect_key, d.title, d.project_id, d.status, d.reopen_count;

-- ============================================================================
-- BugTrail | MySQL GRANT / REVOKE demonstration  (run as root in phpMyAdmin > SQL)
-- This is the DATABASE privilege layer. It is separate from the application's
-- own roles (Reporter / Developer / QA Tester / Project Manager / Administrator),
-- which PHP enforces on every request.
-- Never put administrator credentials in config/config.php.
-- ============================================================================

-- 1) Least-privilege account the web app can use instead of root
CREATE USER IF NOT EXISTS 'bt_app'@'localhost' IDENTIFIED BY 'ChangeMe_App_1';
GRANT SELECT, INSERT, UPDATE, DELETE ON bugtrail.* TO 'bt_app'@'localhost';
-- Needed only for the admin "Reset demo data" button (TRUNCATE). Omit in a stricter setup:
GRANT DROP ON bugtrail.* TO 'bt_app'@'localhost';

-- 2) Read-only reporting account
CREATE USER IF NOT EXISTS 'bt_report'@'localhost' IDENTIFIED BY 'ChangeMe_Report_1';
GRANT SELECT ON bugtrail.* TO 'bt_report'@'localhost';

-- 3) Inspect
SHOW GRANTS FOR 'bt_app'@'localhost';
SHOW GRANTS FOR 'bt_report'@'localhost';

-- 4) Prove the difference (log in to phpMyAdmin as bt_report, then try):
--    SELECT COUNT(*) FROM bugtrail.defects;                      -- allowed
--    UPDATE bugtrail.defects SET priority='Low' WHERE defect_id=1; -- ERROR 1142: UPDATE command denied

-- 5) REVOKE
REVOKE DROP ON bugtrail.* FROM 'bt_app'@'localhost';
SHOW GRANTS FOR 'bt_app'@'localhost';

-- 6) Cleanup when finished
-- DROP USER 'bt_app'@'localhost';
-- DROP USER 'bt_report'@'localhost';

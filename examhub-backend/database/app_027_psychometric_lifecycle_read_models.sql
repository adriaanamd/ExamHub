-- Expose the reversible calibration pointer in owner-scoped construct read models.

USE examhub;

DROP PROCEDURE IF EXISTS sp_psychometric_construct_list_for_user;
DROP PROCEDURE IF EXISTS sp_psychometric_construct_get_for_user;
DELIMITER $$

CREATE PROCEDURE sp_psychometric_construct_list_for_user(IN p_role VARCHAR(32), IN p_user_id CHAR(36))
BEGIN
  SELECT c.id, c.owner_user_id AS ownerUserId, c.construct_key AS constructKey,
    c.display_name AS displayName, c.subject, c.description, c.status,
    c.active_calibration_run_id AS activeCalibrationRunId,
    c.previous_calibration_run_id AS previousCalibrationRunId,
    c.created_ts AS createdAt, c.updated_ts AS updatedAt
  FROM psychometric_constructs c
  WHERE p_role = 'admin' OR c.owner_user_id = p_user_id
  ORDER BY c.updated_ts DESC, c.id;
END$$

CREATE PROCEDURE sp_psychometric_construct_get_for_user(
  IN p_construct_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  SELECT id, owner_user_id AS ownerUserId, construct_key AS constructKey,
    display_name AS displayName, subject, description, status,
    active_calibration_run_id AS activeCalibrationRunId,
    previous_calibration_run_id AS previousCalibrationRunId,
    created_ts AS createdAt, updated_ts AS updatedAt
  FROM psychometric_constructs
  WHERE id = p_construct_id AND (p_role = 'admin' OR owner_user_id = p_user_id);
END$$

DELIMITER ;

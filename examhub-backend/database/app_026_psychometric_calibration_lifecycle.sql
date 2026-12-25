-- Add explicit item approval, calibration activation, and reversible active pointers.

USE examhub;

ALTER TABLE psychometric_constructs
  ADD COLUMN IF NOT EXISTS previous_calibration_run_id CHAR(36) NULL AFTER active_calibration_run_id;

SET @add_previous_calibration_fk := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM information_schema.table_constraints
      WHERE constraint_schema = DATABASE()
        AND table_name = 'psychometric_constructs'
        AND constraint_name = 'fk_psychometric_construct_previous_run'
    ),
    'DO 0',
    'ALTER TABLE psychometric_constructs ADD CONSTRAINT fk_psychometric_construct_previous_run FOREIGN KEY (previous_calibration_run_id) REFERENCES psychometric_calibration_runs(id) ON UPDATE CASCADE ON DELETE RESTRICT'
  )
);
PREPARE psychometric_stmt FROM @add_previous_calibration_fk;
EXECUTE psychometric_stmt;
DEALLOCATE PREPARE psychometric_stmt;

CREATE TABLE IF NOT EXISTS psychometric_item_review_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  calibration_run_id CHAR(36) NOT NULL,
  item_id VARCHAR(64) NOT NULL,
  item_revision_sha256 CHAR(64) NOT NULL,
  actor_user_id CHAR(36) NOT NULL,
  action ENUM('eligible', 'flagged', 'retired') NOT NULL,
  review_notes VARCHAR(1000) NULL,
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_psychometric_item_review_item (calibration_run_id, item_id, created_ts),
  CONSTRAINT fk_psychometric_item_review_calibration FOREIGN KEY (calibration_run_id, item_id, item_revision_sha256)
    REFERENCES psychometric_item_calibrations(calibration_run_id, item_id, item_revision_sha256)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS psychometric_calibration_lifecycle_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  construct_id CHAR(36) NOT NULL,
  actor_user_id CHAR(36) NOT NULL,
  action ENUM('activated', 'rolled_back') NOT NULL,
  from_calibration_run_id CHAR(36) NULL,
  to_calibration_run_id CHAR(36) NULL,
  review_notes VARCHAR(1000) NULL,
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_psychometric_lifecycle_construct (construct_id, created_ts),
  CONSTRAINT fk_psychometric_lifecycle_construct FOREIGN KEY (construct_id)
    REFERENCES psychometric_constructs(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_psychometric_lifecycle_from_run FOREIGN KEY (from_calibration_run_id)
    REFERENCES psychometric_calibration_runs(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_psychometric_lifecycle_to_run FOREIGN KEY (to_calibration_run_id)
    REFERENCES psychometric_calibration_runs(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS sp_psychometric_calibration_item_review_for_user;
DROP PROCEDURE IF EXISTS sp_psychometric_calibration_activate_for_user;
DROP PROCEDURE IF EXISTS sp_psychometric_calibration_rollback_for_user;
DELIMITER $$

CREATE PROCEDURE sp_psychometric_calibration_item_review_for_user(
  IN p_run_id CHAR(36), IN p_item_id VARCHAR(64), IN p_revision_sha256 CHAR(64),
  IN p_status VARCHAR(16), IN p_review_notes VARCHAR(1000),
  IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  DECLARE v_found TINYINT DEFAULT 1;
  DECLARE v_model VARCHAR(16) DEFAULT NULL;
  DECLARE v_run_status VARCHAR(16) DEFAULT NULL;
  DECLARE v_valid_response_count INT UNSIGNED DEFAULT 0;
  DECLARE v_difficulty DOUBLE DEFAULT NULL;
  DECLARE v_discrimination DOUBLE DEFAULT NULL;
  DECLARE v_guessing DOUBLE DEFAULT NULL;
  DECLARE v_difficulty_se DOUBLE DEFAULT NULL;
  DECLARE v_discrimination_se DOUBLE DEFAULT NULL;
  DECLARE v_guessing_se DOUBLE DEFAULT NULL;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_found = 0;

  IF p_status NOT IN ('eligible', 'flagged', 'retired')
    OR p_role NOT IN ('admin', 'teacher') OR p_user_id IS NULL OR TRIM(p_user_id) = ''
    OR CHAR_LENGTH(COALESCE(p_review_notes, '')) > 1000 THEN
    SELECT 'invalid_request' AS outcome;
  ELSE
    START TRANSACTION;
    SELECT r.model, r.status, i.valid_response_count, i.difficulty_b, i.discrimination_a, i.guessing_c,
      i.difficulty_se, i.discrimination_se, i.guessing_se
    INTO v_model, v_run_status, v_valid_response_count, v_difficulty, v_discrimination, v_guessing,
      v_difficulty_se, v_discrimination_se, v_guessing_se
    FROM psychometric_calibration_runs r
    JOIN psychometric_constructs c ON c.id = r.construct_id
    JOIN psychometric_item_calibrations i ON i.calibration_run_id = r.id
      AND i.item_id = p_item_id AND i.item_revision_sha256 = p_revision_sha256
    WHERE r.id = p_run_id AND (p_role = 'admin' OR c.owner_user_id = p_user_id)
    FOR UPDATE;

    IF v_found = 0 THEN
      ROLLBACK;
      SELECT 'not_found' AS outcome;
    ELSEIF v_run_status <> 'converged' THEN
      ROLLBACK;
      SELECT 'run_not_converged' AS outcome;
    ELSEIF p_status = 'eligible' AND (
      v_valid_response_count < CASE v_model WHEN '2pl' THEN 500 WHEN '3pl' THEN 1000 ELSE 200 END
      OR v_difficulty IS NULL OR v_difficulty_se IS NULL OR v_difficulty_se < 0
      OR v_difficulty < -4 OR v_difficulty > 4
      OR (v_model IN ('2pl', '3pl') AND (
        v_discrimination IS NULL OR v_discrimination_se IS NULL OR v_discrimination_se < 0
        OR v_discrimination < 0.2 OR v_discrimination > 4
      ))
      OR (v_model = '3pl' AND (
        v_guessing IS NULL OR v_guessing_se IS NULL OR v_guessing_se < 0
        OR v_guessing < 0 OR v_guessing > 0.35
      ))
    ) THEN
      ROLLBACK;
      SELECT 'item_not_eligible' AS outcome;
    ELSE
      UPDATE psychometric_item_calibrations
      SET eligibility = p_status
      WHERE calibration_run_id = p_run_id AND item_id = p_item_id AND item_revision_sha256 = p_revision_sha256;
      INSERT INTO psychometric_item_review_events (
        calibration_run_id, item_id, item_revision_sha256, actor_user_id, action, review_notes
      ) VALUES (p_run_id, p_item_id, p_revision_sha256, p_user_id, p_status, NULLIF(TRIM(p_review_notes), ''));
      COMMIT;
      SELECT 'reviewed' AS outcome, p_run_id AS calibrationRunId, p_item_id AS itemId,
        p_revision_sha256 AS revisionSha256, p_status AS eligibility;
    END IF;
  END IF;
END$$

CREATE PROCEDURE sp_psychometric_calibration_activate_for_user(
  IN p_run_id CHAR(36), IN p_review_notes VARCHAR(1000), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  DECLARE v_found TINYINT DEFAULT 1;
  DECLARE v_construct_id CHAR(36) DEFAULT NULL;
  DECLARE v_previous_run_id CHAR(36) DEFAULT NULL;
  DECLARE v_run_status VARCHAR(16) DEFAULT NULL;
  DECLARE v_eligible_count INT UNSIGNED DEFAULT 0;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_found = 0;

  IF p_role NOT IN ('admin', 'teacher') OR p_user_id IS NULL OR TRIM(p_user_id) = ''
    OR CHAR_LENGTH(COALESCE(p_review_notes, '')) > 1000 THEN
    SELECT 'invalid_request' AS outcome;
  ELSE
    START TRANSACTION;
    SELECT c.id, c.active_calibration_run_id, r.status
    INTO v_construct_id, v_previous_run_id, v_run_status
    FROM psychometric_calibration_runs r
    JOIN psychometric_constructs c ON c.id = r.construct_id
    WHERE r.id = p_run_id AND (p_role = 'admin' OR c.owner_user_id = p_user_id)
    FOR UPDATE;

    IF v_found = 0 THEN
      ROLLBACK;
      SELECT 'not_found' AS outcome;
    ELSEIF v_run_status <> 'converged' THEN
      ROLLBACK;
      SELECT 'run_not_converged' AS outcome;
    ELSEIF v_previous_run_id = p_run_id THEN
      COMMIT;
      SELECT 'already_active' AS outcome, v_construct_id AS constructId,
        v_previous_run_id AS activeCalibrationRunId;
    ELSE
      SELECT COUNT(*) INTO v_eligible_count
      FROM psychometric_item_calibrations i
      WHERE i.calibration_run_id = p_run_id AND i.eligibility = 'eligible';
      IF v_eligible_count = 0 THEN
        ROLLBACK;
        SELECT 'no_eligible_items' AS outcome;
      ELSE
        UPDATE psychometric_constructs
        SET previous_calibration_run_id = active_calibration_run_id,
          active_calibration_run_id = p_run_id, status = 'active'
        WHERE id = v_construct_id;
        INSERT INTO psychometric_calibration_lifecycle_events (
          construct_id, actor_user_id, action, from_calibration_run_id, to_calibration_run_id, review_notes
        ) VALUES (v_construct_id, p_user_id, 'activated', v_previous_run_id, p_run_id, NULLIF(TRIM(p_review_notes), ''));
        COMMIT;
        SELECT 'activated' AS outcome, v_construct_id AS constructId,
          p_run_id AS activeCalibrationRunId, v_previous_run_id AS previousCalibrationRunId;
      END IF;
    END IF;
  END IF;
END$$

CREATE PROCEDURE sp_psychometric_calibration_rollback_for_user(
  IN p_construct_id CHAR(36), IN p_review_notes VARCHAR(1000), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  DECLARE v_found TINYINT DEFAULT 1;
  DECLARE v_active_run_id CHAR(36) DEFAULT NULL;
  DECLARE v_previous_run_id CHAR(36) DEFAULT NULL;
  DECLARE v_eligible_count INT UNSIGNED DEFAULT 0;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_found = 0;

  IF p_role NOT IN ('admin', 'teacher') OR p_user_id IS NULL OR TRIM(p_user_id) = ''
    OR CHAR_LENGTH(COALESCE(p_review_notes, '')) > 1000 THEN
    SELECT 'invalid_request' AS outcome;
  ELSE
    START TRANSACTION;
    SELECT c.active_calibration_run_id, c.previous_calibration_run_id
    INTO v_active_run_id, v_previous_run_id
    FROM psychometric_constructs c
    WHERE c.id = p_construct_id AND (p_role = 'admin' OR c.owner_user_id = p_user_id)
    FOR UPDATE;

    IF v_found = 0 THEN
      ROLLBACK;
      SELECT 'not_found' AS outcome;
    ELSEIF v_previous_run_id IS NULL THEN
      ROLLBACK;
      SELECT 'no_previous_calibration' AS outcome;
    ELSE
      SELECT COUNT(*) INTO v_eligible_count
      FROM psychometric_calibration_runs r
      JOIN psychometric_item_calibrations i ON i.calibration_run_id = r.id AND i.eligibility = 'eligible'
      WHERE r.id = v_previous_run_id AND r.construct_id = p_construct_id AND r.status = 'converged';
      IF v_eligible_count = 0 THEN
        ROLLBACK;
        SELECT 'previous_calibration_unavailable' AS outcome;
      ELSE
        UPDATE psychometric_constructs
        SET active_calibration_run_id = v_previous_run_id,
          previous_calibration_run_id = NULL, status = 'active'
        WHERE id = p_construct_id;
        INSERT INTO psychometric_calibration_lifecycle_events (
          construct_id, actor_user_id, action, from_calibration_run_id, to_calibration_run_id, review_notes
        ) VALUES (p_construct_id, p_user_id, 'rolled_back', v_active_run_id, v_previous_run_id, NULLIF(TRIM(p_review_notes), ''));
        COMMIT;
        SELECT 'rolled_back' AS outcome, p_construct_id AS constructId,
          v_previous_run_id AS activeCalibrationRunId, v_active_run_id AS rolledBackCalibrationRunId;
      END IF;
    END IF;
  END IF;
END$$

DELIMITER ;

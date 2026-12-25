-- Keep a retired content revision out of future production calibrations.
USE examhub;

DROP PROCEDURE IF EXISTS sp_psychometric_calibration_item_review_for_user;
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
  DECLARE v_current_eligibility VARCHAR(16) DEFAULT NULL;
  DECLARE v_valid_response_count INT UNSIGNED DEFAULT 0;
  DECLARE v_difficulty DOUBLE DEFAULT NULL;
  DECLARE v_discrimination DOUBLE DEFAULT NULL;
  DECLARE v_guessing DOUBLE DEFAULT NULL;
  DECLARE v_difficulty_se DOUBLE DEFAULT NULL;
  DECLARE v_discrimination_se DOUBLE DEFAULT NULL;
  DECLARE v_guessing_se DOUBLE DEFAULT NULL;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_found = 0;

  IF p_status IS NULL OR p_role IS NULL
    OR p_status NOT IN ('eligible', 'flagged', 'retired')
    OR p_role NOT IN ('admin', 'teacher') OR p_user_id IS NULL OR TRIM(p_user_id) = ''
    OR CHAR_LENGTH(COALESCE(p_review_notes, '')) > 1000 THEN
    SELECT 'invalid_request' AS outcome;
  ELSE
    START TRANSACTION;
    SELECT r.model, r.status, i.eligibility, i.valid_response_count,
      i.difficulty_b, i.discrimination_a, i.guessing_c,
      i.difficulty_se, i.discrimination_se, i.guessing_se
    INTO v_model, v_run_status, v_current_eligibility, v_valid_response_count,
      v_difficulty, v_discrimination, v_guessing,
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
    ELSEIF v_current_eligibility = 'retired' AND p_status <> 'retired' THEN
      ROLLBACK;
      SELECT 'retired_item' AS outcome;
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

DELIMITER ;

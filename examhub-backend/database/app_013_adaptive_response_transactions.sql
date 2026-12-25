-- Migration: record adaptive answers, score state, and ability updates atomically.

USE examhub;

DROP PROCEDURE IF EXISTS sp_adaptive_session_get_for_student;
DROP PROCEDURE IF EXISTS sp_adaptive_response_find_by_idempotency;
DROP PROCEDURE IF EXISTS sp_adaptive_response_record;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_session_get_for_student(
  IN p_session_id CHAR(36),
  IN p_student_id CHAR(36)
)
BEGIN
  SELECT s.id, s.student_id, s.state, s.version, s.active_item_id, s.ability_estimator,
    s.current_ability, s.posterior_variance, s.configuration_json, e.questions_json
  FROM adaptive_exam_sessions s
  JOIN exams e ON e.id = s.exam_id
  WHERE s.id = p_session_id AND s.student_id = p_student_id;

  SELECT r.item_id, r.item_revision_sha256, r.response_value, r.scored_correct,
    r.ability_after, r.posterior_variance_after, r.created_ts
  FROM adaptive_session_responses r
  JOIN adaptive_exam_sessions s ON s.id = r.session_id
  WHERE r.session_id = p_session_id AND s.student_id = p_student_id
  ORDER BY r.id;

  SELECT c.item_id, c.item_revision_sha256, c.difficulty_b, c.discrimination_a, c.guessing_c,
    run.model
  FROM adaptive_exam_sessions s
  JOIN psychometric_calibration_runs run ON run.id = s.calibration_run_id
  JOIN psychometric_item_calibrations c ON c.calibration_run_id = s.calibration_run_id
  WHERE s.id = p_session_id AND s.student_id = p_student_id AND c.eligibility = 'eligible';
END$$

CREATE PROCEDURE sp_adaptive_response_find_by_idempotency(
  IN p_session_id CHAR(36),
  IN p_idempotency_key CHAR(64)
)
BEGIN
  SELECT item_id, scored_correct, ability_after, posterior_variance_after
  FROM adaptive_session_responses
  WHERE session_id = p_session_id AND idempotency_key = p_idempotency_key
  LIMIT 1;
END$$

CREATE PROCEDURE sp_adaptive_response_record(
  IN p_session_id CHAR(36),
  IN p_student_id CHAR(36),
  IN p_item_id VARCHAR(64),
  IN p_item_revision_sha256 CHAR(64),
  IN p_exposure_window VARCHAR(64),
  IN p_response_value JSON,
  IN p_scored_correct TINYINT,
  IN p_idempotency_key CHAR(64),
  IN p_ability_after DOUBLE,
  IN p_posterior_variance_after DOUBLE,
  IN p_expected_version INT UNSIGNED
)
BEGIN
  DECLARE v_state VARCHAR(16) DEFAULT NULL;
  DECLARE v_active_item_id VARCHAR(64) DEFAULT NULL;
  DECLARE v_version INT UNSIGNED DEFAULT NULL;
  DECLARE v_existing_item VARCHAR(64) DEFAULT NULL;
  DECLARE v_existing_correct TINYINT DEFAULT NULL;
  DECLARE v_existing_ability DOUBLE DEFAULT NULL;
  DECLARE v_existing_variance DOUBLE DEFAULT NULL;
  DECLARE v_status VARCHAR(16) DEFAULT 'conflict';
  DECLARE v_exposure_construct CHAR(36) DEFAULT NULL;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;
  SELECT state, active_item_id, version INTO v_state, v_active_item_id, v_version
  FROM adaptive_exam_sessions
  WHERE id = p_session_id AND student_id = p_student_id
  FOR UPDATE;

  SELECT item_id, scored_correct, ability_after, posterior_variance_after
  INTO v_existing_item, v_existing_correct, v_existing_ability, v_existing_variance
  FROM adaptive_session_responses
  WHERE session_id = p_session_id AND idempotency_key = p_idempotency_key
  LIMIT 1;

  IF v_existing_item IS NOT NULL THEN
    SET v_status = 'duplicate';
  ELSEIF v_state = 'active' AND v_active_item_id = p_item_id AND v_version = p_expected_version
    AND p_ability_after = p_ability_after AND p_posterior_variance_after = p_posterior_variance_after
    AND p_posterior_variance_after >= 0 THEN
    INSERT INTO adaptive_session_responses (
      session_id, item_id, item_revision_sha256, response_value, scored_correct,
      idempotency_key, ability_after, posterior_variance_after
    ) VALUES (
      p_session_id, p_item_id, p_item_revision_sha256, p_response_value, p_scored_correct,
      p_idempotency_key, p_ability_after, p_posterior_variance_after
    );

    UPDATE adaptive_exam_sessions
    SET current_ability = p_ability_after,
        posterior_variance = p_posterior_variance_after,
        administered_count = administered_count + 1,
        active_item_id = NULL,
        item_sequence_json = JSON_ARRAY_APPEND(item_sequence_json, '$', p_item_id),
        version = version + 1
    WHERE id = p_session_id AND version = p_expected_version;

    SELECT construct_id INTO v_exposure_construct
    FROM adaptive_item_exposure_reservations
    WHERE session_id = p_session_id AND item_id = p_item_id
      AND item_revision_sha256 = p_item_revision_sha256
      AND exposure_window = p_exposure_window AND state = 'reserved'
    FOR UPDATE;
    IF v_exposure_construct IS NOT NULL THEN
      UPDATE adaptive_item_exposure
      SET active_reservations = GREATEST(0, active_reservations - 1),
          administrations = administrations + 1
      WHERE construct_id = v_exposure_construct AND item_id = p_item_id
        AND item_revision_sha256 = p_item_revision_sha256 AND exposure_window = p_exposure_window;
      UPDATE adaptive_item_exposure_reservations
      SET state = 'committed', finalized_ts = CURRENT_TIMESTAMP
      WHERE session_id = p_session_id AND item_id = p_item_id
        AND item_revision_sha256 = p_item_revision_sha256 AND exposure_window = p_exposure_window;
    END IF;
    SET v_status = 'recorded';
  END IF;
  COMMIT;

  IF v_status = 'duplicate' THEN
    SELECT v_status AS status, v_existing_item AS item_id, v_existing_correct AS scored_correct,
      v_existing_ability AS ability_after, v_existing_variance AS posterior_variance_after;
  ELSEIF v_status = 'recorded' THEN
    SELECT v_status AS status, item_id, scored_correct, ability_after, posterior_variance_after
    FROM adaptive_session_responses
    WHERE session_id = p_session_id AND idempotency_key = p_idempotency_key;
  ELSE
    SELECT v_status AS status, NULL AS item_id, NULL AS scored_correct,
      NULL AS ability_after, NULL AS posterior_variance_after;
  END IF;
END$$

DELIMITER ;

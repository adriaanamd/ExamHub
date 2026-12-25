-- Migration: preserve adaptive final results without deriving an official grade.

USE examhub;

CREATE TABLE IF NOT EXISTS adaptive_exam_results (
  session_id CHAR(36) NOT NULL,
  student_id CHAR(36) NOT NULL,
  exam_id CHAR(36) NOT NULL,
  completion_status ENUM('completed', 'invalidated') NOT NULL,
  stopping_reason ENUM('precision', 'maximum_length', 'time_limit', 'item_bank_exhausted', 'classification', 'invalidated') NOT NULL,
  administered_count INT UNSIGNED NOT NULL,
  correct_count INT UNSIGNED NOT NULL,
  raw_percentage DOUBLE NULL,
  ability_estimate DOUBLE NOT NULL,
  posterior_variance DOUBLE NOT NULL,
  ability_standard_error DOUBLE NOT NULL,
  scale_slope DOUBLE NOT NULL,
  scale_intercept DOUBLE NOT NULL,
  scaled_score DOUBLE NOT NULL,
  scaled_standard_error DOUBLE NOT NULL,
  precision_met TINYINT(1) NOT NULL,
  finalized_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (session_id),
  KEY idx_adaptive_result_student (student_id, finalized_ts),
  KEY idx_adaptive_result_exam (exam_id, completion_status),
  CONSTRAINT fk_adaptive_result_session FOREIGN KEY (session_id) REFERENCES adaptive_exam_sessions(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adaptive_result_student FOREIGN KEY (student_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adaptive_result_exam FOREIGN KEY (exam_id) REFERENCES exams(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_adaptive_result_counts CHECK (correct_count <= administered_count),
  CONSTRAINT chk_adaptive_result_percentage CHECK (raw_percentage IS NULL OR (raw_percentage >= 0 AND raw_percentage <= 100)),
  CONSTRAINT chk_adaptive_result_variance CHECK (posterior_variance >= 0 AND ability_standard_error >= 0 AND scaled_standard_error >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS sp_adaptive_session_finalize;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_session_finalize(
  IN p_session_id CHAR(36),
  IN p_student_id CHAR(36),
  IN p_stopping_reason VARCHAR(32),
  IN p_is_valid TINYINT,
  IN p_administered_count INT UNSIGNED,
  IN p_correct_count INT UNSIGNED,
  IN p_raw_percentage DOUBLE,
  IN p_ability_estimate DOUBLE,
  IN p_posterior_variance DOUBLE,
  IN p_scale_slope DOUBLE,
  IN p_scale_intercept DOUBLE,
  IN p_scaled_score DOUBLE,
  IN p_scaled_standard_error DOUBLE,
  IN p_precision_met TINYINT
)
BEGIN
  DECLARE v_state VARCHAR(16) DEFAULT NULL;
  DECLARE v_exam_id CHAR(36) DEFAULT NULL;
  DECLARE v_active_item_id VARCHAR(64) DEFAULT NULL;
  DECLARE v_exposure_construct CHAR(36) DEFAULT NULL;
  DECLARE v_exposure_revision CHAR(64) DEFAULT NULL;
  DECLARE v_exposure_window VARCHAR(64) DEFAULT NULL;
  DECLARE v_status VARCHAR(16) DEFAULT 'conflict';

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;
  SELECT state, exam_id, active_item_id INTO v_state, v_exam_id, v_active_item_id
  FROM adaptive_exam_sessions
  WHERE id = p_session_id AND student_id = p_student_id
  FOR UPDATE;

  IF v_state IN ('completed', 'invalidated') THEN
    SET v_status = 'duplicate';
  ELSEIF v_state = 'active' AND p_stopping_reason IN ('precision', 'maximum_length', 'time_limit', 'item_bank_exhausted', 'classification', 'invalidated')
    AND p_posterior_variance >= 0 AND p_ability_estimate = p_ability_estimate
    AND p_scaled_score = p_scaled_score AND p_scaled_standard_error >= 0
    AND p_correct_count <= p_administered_count THEN
    IF v_active_item_id IS NOT NULL THEN
      SELECT construct_id, item_revision_sha256, exposure_window
      INTO v_exposure_construct, v_exposure_revision, v_exposure_window
      FROM adaptive_item_exposure_reservations
      WHERE session_id = p_session_id AND item_id = v_active_item_id AND state = 'reserved'
      ORDER BY created_ts DESC LIMIT 1 FOR UPDATE;
      IF v_exposure_construct IS NOT NULL THEN
        UPDATE adaptive_item_exposure
        SET active_reservations = GREATEST(0, active_reservations - 1)
        WHERE construct_id = v_exposure_construct AND item_id = v_active_item_id
          AND item_revision_sha256 = v_exposure_revision AND exposure_window = v_exposure_window;
        UPDATE adaptive_item_exposure_reservations
        SET state = 'released', finalized_ts = CURRENT_TIMESTAMP
        WHERE session_id = p_session_id AND item_id = v_active_item_id
          AND item_revision_sha256 = v_exposure_revision AND exposure_window = v_exposure_window AND state = 'reserved';
      END IF;
    END IF;

    INSERT INTO adaptive_exam_results (
      session_id, student_id, exam_id, completion_status, stopping_reason, administered_count,
      correct_count, raw_percentage, ability_estimate, posterior_variance, ability_standard_error,
      scale_slope, scale_intercept, scaled_score, scaled_standard_error, precision_met
    ) VALUES (
      p_session_id, p_student_id, v_exam_id, IF(p_is_valid = 1, 'completed', 'invalidated'), p_stopping_reason,
      p_administered_count, p_correct_count, p_raw_percentage, p_ability_estimate, p_posterior_variance,
      SQRT(p_posterior_variance), p_scale_slope, p_scale_intercept, p_scaled_score, p_scaled_standard_error, p_precision_met
    );
    UPDATE adaptive_exam_sessions
    SET state = IF(p_is_valid = 1, 'completed', 'invalidated'), stopping_reason = p_stopping_reason,
        active_item_id = NULL, completed_ts = CURRENT_TIMESTAMP, version = version + 1
    WHERE id = p_session_id AND state = 'active';
    SET v_status = 'finalized';
  END IF;
  COMMIT;

  SELECT v_status AS status, completion_status, stopping_reason, administered_count, correct_count,
    raw_percentage, ability_estimate, ability_standard_error, scaled_score, scaled_standard_error, precision_met
  FROM adaptive_exam_results WHERE session_id = p_session_id;
END$$

DELIMITER ;

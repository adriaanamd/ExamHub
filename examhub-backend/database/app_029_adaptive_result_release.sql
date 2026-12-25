-- Persist immediate and teacher-approved adaptive result release decisions.
USE examhub;

ALTER TABLE adaptive_exam_results
  ADD COLUMN IF NOT EXISTS result_released_ts DATETIME NULL AFTER finalized_ts,
  ADD COLUMN IF NOT EXISTS result_released_by CHAR(36) NULL AFTER result_released_ts;

SET @add_adaptive_result_release_fk := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM information_schema.table_constraints
      WHERE constraint_schema = DATABASE()
        AND table_name = 'adaptive_exam_results'
        AND constraint_name = 'fk_adaptive_result_released_by'
    ),
    'DO 0',
    'ALTER TABLE adaptive_exam_results ADD CONSTRAINT fk_adaptive_result_released_by FOREIGN KEY (result_released_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT'
  )
);
PREPARE adaptive_release_stmt FROM @add_adaptive_result_release_fk;
EXECUTE adaptive_release_stmt;
DEALLOCATE PREPARE adaptive_release_stmt;

DROP PROCEDURE IF EXISTS sp_adaptive_result_release_immediately_for_student;
DROP PROCEDURE IF EXISTS sp_adaptive_exam_results_release_for_teacher;
DROP PROCEDURE IF EXISTS sp_adaptive_result_get_for_student;
DELIMITER $$

CREATE PROCEDURE sp_adaptive_result_release_immediately_for_student(
  IN p_session_id CHAR(36), IN p_student_id CHAR(36)
)
BEGIN
  UPDATE adaptive_exam_results r
  JOIN adaptive_exam_sessions s ON s.id = r.session_id AND s.student_id = r.student_id
  SET r.result_released_ts = COALESCE(r.result_released_ts, CURRENT_TIMESTAMP)
  WHERE r.session_id = p_session_id AND r.student_id = p_student_id
    AND r.completion_status = 'completed'
    AND JSON_UNQUOTE(JSON_EXTRACT(s.configuration_json, '$.resultReleasePolicy')) = 'immediate';

  SELECT IF(result_released_ts IS NULL, 0, 1) AS resultReleased
  FROM adaptive_exam_results WHERE session_id = p_session_id AND student_id = p_student_id;
END$$

CREATE PROCEDURE sp_adaptive_exam_results_release_for_teacher(
  IN p_exam_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  DECLARE v_exam_id CHAR(36) DEFAULT NULL;
  DECLARE v_released_count INT UNSIGNED DEFAULT 0;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_exam_id = NULL;

  IF p_role IS NULL OR p_role NOT IN ('admin', 'teacher') OR p_user_id IS NULL OR TRIM(p_user_id) = '' THEN
    SELECT 'invalid_request' AS outcome, 0 AS releasedCount;
  ELSE
    SELECT e.id INTO v_exam_id
    FROM exams e
    WHERE e.id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id);
    IF v_exam_id IS NULL THEN
      SELECT 'not_found' AS outcome, 0 AS releasedCount;
    ELSE
      UPDATE adaptive_exam_results r
      SET r.result_released_ts = COALESCE(r.result_released_ts, CURRENT_TIMESTAMP),
          r.result_released_by = COALESCE(r.result_released_by, p_user_id)
      WHERE r.exam_id = p_exam_id AND r.completion_status = 'completed';
      SET v_released_count = ROW_COUNT();
      SELECT 'released' AS outcome, v_released_count AS releasedCount;
    END IF;
  END IF;
END$$

CREATE PROCEDURE sp_adaptive_result_get_for_student(
  IN p_session_id CHAR(36), IN p_student_id CHAR(36)
)
BEGIN
  SELECT completion_status AS completionStatus, stopping_reason AS stoppingReason,
    administered_count AS administeredCount, correct_count AS correctCount,
    raw_percentage AS rawPercentage, ability_estimate AS ability,
    posterior_variance AS posteriorVariance, ability_standard_error AS abilityStandardError,
    scaled_score AS scaledScore, scaled_standard_error AS scaledStandardError,
    precision_met AS precisionMet, (result_released_ts IS NOT NULL) AS resultReleased,
    finalized_ts AS finalizedAt
  FROM adaptive_exam_results
  WHERE session_id = p_session_id AND student_id = p_student_id;
END$$

DELIMITER ;

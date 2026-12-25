-- Migration: pin published adaptive item content for reproducible session recovery.

USE examhub;

SET @add_adaptive_config_snapshot := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE adaptive_exam_configurations ADD COLUMN item_bank_snapshot_json JSON NULL AFTER item_bank_revision_sha256',
    'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'adaptive_exam_configurations'
    AND column_name = 'item_bank_snapshot_json'
);
PREPARE adaptive_config_snapshot_stmt FROM @add_adaptive_config_snapshot;
EXECUTE adaptive_config_snapshot_stmt;
DEALLOCATE PREPARE adaptive_config_snapshot_stmt;

SET @add_adaptive_session_snapshot := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE adaptive_exam_sessions ADD COLUMN item_bank_snapshot_json JSON NULL AFTER item_bank_revision_sha256',
    'DO 0')
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'adaptive_exam_sessions'
    AND column_name = 'item_bank_snapshot_json'
);
PREPARE adaptive_session_snapshot_stmt FROM @add_adaptive_session_snapshot;
EXECUTE adaptive_session_snapshot_stmt;
DEALLOCATE PREPARE adaptive_session_snapshot_stmt;

-- Existing published configurations and sessions retain the content visible at migration time.
UPDATE adaptive_exam_configurations a
JOIN exams e ON e.id = a.exam_id
SET a.item_bank_snapshot_json = e.questions_json
WHERE a.status = 'published' AND a.item_bank_snapshot_json IS NULL;

UPDATE adaptive_exam_sessions s
JOIN exams e ON e.id = s.exam_id
SET s.item_bank_snapshot_json = e.questions_json
WHERE s.item_bank_snapshot_json IS NULL;

DROP PROCEDURE IF EXISTS sp_adaptive_exam_config_publish_for_teacher;
DROP PROCEDURE IF EXISTS sp_adaptive_session_start_for_student;
DROP PROCEDURE IF EXISTS sp_adaptive_session_get_for_student;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_exam_config_publish_for_teacher(
  IN p_exam_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36),
  IN p_item_bank_revision_sha256 CHAR(64), IN p_feasibility_report_json JSON
)
BEGIN
  UPDATE adaptive_exam_configurations a
  JOIN exams e ON e.id = a.exam_id
  JOIN psychometric_calibration_runs r ON r.id = a.calibration_run_id
  SET a.status = 'published',
      a.item_bank_revision_sha256 = p_item_bank_revision_sha256,
      a.item_bank_snapshot_json = e.questions_json,
      a.feasibility_report_json = p_feasibility_report_json,
      a.published_by = p_user_id,
      a.published_ts = CURRENT_TIMESTAMP
  WHERE a.exam_id = p_exam_id AND a.status = 'draft'
    AND (r.status = 'converged' OR JSON_EXTRACT(a.configuration_json, '$.pilotMode') = TRUE)
    AND (p_role = 'admin' OR e.teacher_id = p_user_id);

  SELECT exam_id AS examId, construct_id AS constructId, calibration_run_id AS calibrationRunId,
    status, configuration_json AS configuration, item_bank_revision_sha256 AS itemBankRevisionSha256,
    feasibility_report_json AS feasibilityReport, published_ts AS publishedAt
  FROM adaptive_exam_configurations WHERE exam_id = p_exam_id AND status = 'published'
    AND (p_role = 'admin' OR published_by = p_user_id OR EXISTS (
      SELECT 1 FROM exams e WHERE e.id = p_exam_id AND e.teacher_id = p_user_id
    ));
END$$

CREATE PROCEDURE sp_adaptive_session_start_for_student(
  IN p_session_id CHAR(36), IN p_exam_id CHAR(36), IN p_student_id CHAR(36)
)
BEGIN
  DECLARE v_start DATETIME DEFAULT NULL;
  DECLARE v_end DATETIME DEFAULT NULL;
  DECLARE v_duration INT UNSIGNED DEFAULT 0;
  DECLARE v_prior_mean DOUBLE DEFAULT 0;
  DECLARE v_prior_sd DOUBLE DEFAULT 1;
  DECLARE v_configuration JSON DEFAULT NULL;
  DECLARE v_item_bank_snapshot JSON DEFAULT NULL;
  DECLARE v_construct_id CHAR(36) DEFAULT NULL;
  DECLARE v_calibration_run_id CHAR(36) DEFAULT NULL;
  DECLARE v_item_bank_revision CHAR(64) DEFAULT NULL;

  START TRANSACTION;
  SELECT COALESCE(a.alternate_start_at, e.start_date), COALESCE(a.alternate_end_at, e.end_date),
    LEAST(CAST(JSON_UNQUOTE(JSON_EXTRACT(c.configuration_json, '$.durationSeconds')) AS UNSIGNED), e.duration_minutes * 60)
      + COALESCE(a.extra_time_minutes, 0) * 60,
    c.configuration_json, COALESCE(c.item_bank_snapshot_json, e.questions_json),
    c.construct_id, c.calibration_run_id, c.item_bank_revision_sha256
  INTO v_start, v_end, v_duration, v_configuration, v_item_bank_snapshot,
    v_construct_id, v_calibration_run_id, v_item_bank_revision
  FROM exams e
  JOIN class_students cs ON cs.class_id = e.class_id AND cs.student_id = p_student_id
  JOIN adaptive_exam_configurations c ON c.exam_id = e.id AND c.status = 'published'
  LEFT JOIN student_exam_accommodations a ON a.exam_id = e.id AND a.student_id = p_student_id
  WHERE e.id = p_exam_id AND e.status = 'published';

  IF v_start IS NOT NULL AND UTC_TIMESTAMP() BETWEEN v_start AND v_end THEN
    SET v_prior_mean = COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(v_configuration, '$.priorMean')) AS DOUBLE), 0);
    SET v_prior_sd = COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(v_configuration, '$.priorStandardDeviation')) AS DOUBLE), 1);
    INSERT IGNORE INTO adaptive_exam_sessions (
      id, exam_id, student_id, construct_id, calibration_run_id, item_bank_revision_sha256,
      item_bank_snapshot_json, configuration_json, state, ability_estimator, current_ability, posterior_variance,
      administered_count, active_item_id, item_sequence_json, content_state_json,
      exposure_decisions_json, deadline_ts
    )
    VALUES (
      p_session_id, p_exam_id, p_student_id, v_construct_id, v_calibration_run_id, v_item_bank_revision,
      v_item_bank_snapshot,
      JSON_MERGE_PATCH(v_configuration, JSON_OBJECT('constructId', v_construct_id, 'calibrationRunId', v_calibration_run_id)),
      'active', JSON_UNQUOTE(JSON_EXTRACT(v_configuration, '$.abilityEstimator')),
      v_prior_mean, v_prior_sd * v_prior_sd, 0, NULL, JSON_ARRAY(), JSON_OBJECT(), JSON_ARRAY(),
      LEAST(DATE_ADD(UTC_TIMESTAMP(), INTERVAL v_duration SECOND), v_end)
    );
  END IF;

  SELECT id AS sessionId, exam_id AS examId, student_id AS studentId, construct_id AS constructId,
    calibration_run_id AS calibrationRunId, item_bank_revision_sha256 AS itemBankRevisionSha256,
    state, ability_estimator AS abilityEstimator, current_ability AS currentAbility,
    posterior_variance AS posteriorVariance, administered_count AS administeredCount,
    active_item_id AS activeItemId, version, started_ts AS startedAt, deadline_ts AS deadlineAt
  FROM adaptive_exam_sessions WHERE exam_id = p_exam_id AND student_id = p_student_id;
  COMMIT;
END$$

CREATE PROCEDURE sp_adaptive_session_get_for_student(
  IN p_session_id CHAR(36),
  IN p_student_id CHAR(36)
)
BEGIN
  SELECT s.id, s.student_id, s.state, s.version, s.active_item_id, s.ability_estimator,
    s.current_ability, s.posterior_variance, s.configuration_json,
    COALESCE(s.item_bank_snapshot_json, e.questions_json) AS item_bank_snapshot_json, s.deadline_ts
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
    c.eligibility, run.model
  FROM adaptive_exam_sessions s
  JOIN psychometric_calibration_runs run ON run.id = s.calibration_run_id
  JOIN psychometric_item_calibrations c ON c.calibration_run_id = s.calibration_run_id
  WHERE s.id = p_session_id AND s.student_id = p_student_id
    AND (c.eligibility = 'eligible' OR (
      c.eligibility = 'provisional'
      AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.configuration_json, '$.pilotMode')), 'false') = 'true'
    ));
END$$

DELIMITER ;

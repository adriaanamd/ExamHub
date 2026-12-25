-- Migration: persist teacher-owned adaptive exam configurations and student session starts.

USE examhub;

CREATE TABLE IF NOT EXISTS adaptive_exam_configurations (
  exam_id CHAR(36) NOT NULL,
  construct_id CHAR(36) NOT NULL,
  calibration_run_id CHAR(36) NOT NULL,
  status ENUM('draft', 'published', 'paused', 'retired') NOT NULL DEFAULT 'draft',
  configuration_json JSON NOT NULL,
  item_bank_revision_sha256 CHAR(64) NULL,
  feasibility_report_json JSON NULL,
  published_by CHAR(36) NULL,
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  published_ts DATETIME NULL,
  PRIMARY KEY (exam_id),
  KEY idx_adaptive_config_construct (construct_id, status),
  KEY idx_adaptive_config_calibration (calibration_run_id),
  CONSTRAINT fk_adaptive_config_exam FOREIGN KEY (exam_id) REFERENCES exams(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adaptive_config_construct FOREIGN KEY (construct_id) REFERENCES psychometric_constructs(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adaptive_config_calibration FOREIGN KEY (calibration_run_id) REFERENCES psychometric_calibration_runs(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adaptive_config_publisher FOREIGN KEY (published_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @add_adaptive_exam_student_unique := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE adaptive_exam_sessions ADD UNIQUE KEY uq_adaptive_session_exam_student (exam_id, student_id)',
    'SELECT 1')
  FROM information_schema.statistics
  WHERE table_schema = DATABASE() AND table_name = 'adaptive_exam_sessions'
    AND index_name = 'uq_adaptive_session_exam_student'
);
PREPARE adaptive_session_stmt FROM @add_adaptive_exam_student_unique;
EXECUTE adaptive_session_stmt;
DEALLOCATE PREPARE adaptive_session_stmt;

DROP PROCEDURE IF EXISTS sp_adaptive_exam_config_save_for_teacher;
DROP PROCEDURE IF EXISTS sp_adaptive_exam_config_get_for_user;
DROP PROCEDURE IF EXISTS sp_adaptive_exam_config_items_get_for_user;
DROP PROCEDURE IF EXISTS sp_adaptive_exam_config_publish_for_teacher;
DROP PROCEDURE IF EXISTS sp_adaptive_session_start_for_student;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_exam_config_save_for_teacher(
  IN p_exam_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36),
  IN p_construct_id CHAR(36), IN p_calibration_run_id CHAR(36), IN p_configuration_json JSON
)
BEGIN
  INSERT INTO adaptive_exam_configurations (exam_id, construct_id, calibration_run_id, status, configuration_json)
  SELECT e.id, c.id, r.id, 'draft', p_configuration_json
  FROM exams e
  JOIN psychometric_constructs c ON c.id = p_construct_id
  JOIN psychometric_calibration_runs r ON r.id = p_calibration_run_id AND r.construct_id = c.id
  WHERE e.id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id)
    AND (p_role = 'admin' OR c.owner_user_id = p_user_id)
  ON DUPLICATE KEY UPDATE construct_id = VALUES(construct_id), calibration_run_id = VALUES(calibration_run_id),
    status = 'draft', configuration_json = VALUES(configuration_json), item_bank_revision_sha256 = NULL,
    feasibility_report_json = NULL, published_by = NULL, published_ts = NULL;

  SELECT exam_id AS examId, construct_id AS constructId, calibration_run_id AS calibrationRunId,
    status, configuration_json AS configuration, item_bank_revision_sha256 AS itemBankRevisionSha256,
    feasibility_report_json AS feasibilityReport, created_ts AS createdAt, updated_ts AS updatedAt
  FROM adaptive_exam_configurations WHERE exam_id = p_exam_id
    AND EXISTS (SELECT 1 FROM exams e WHERE e.id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id));
END$$

CREATE PROCEDURE sp_adaptive_exam_config_get_for_user(
  IN p_exam_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  SELECT a.exam_id AS examId, a.construct_id AS constructId, a.calibration_run_id AS calibrationRunId,
    a.status, a.configuration_json AS configuration, a.item_bank_revision_sha256 AS itemBankRevisionSha256,
    a.feasibility_report_json AS feasibilityReport, a.created_ts AS createdAt, a.updated_ts AS updatedAt,
    a.published_ts AS publishedAt
  FROM adaptive_exam_configurations a
  JOIN exams e ON e.id = a.exam_id
  WHERE a.exam_id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id OR EXISTS (
    SELECT 1 FROM class_students cs WHERE cs.class_id = e.class_id AND cs.student_id = p_user_id AND p_role = 'student'
  ));
END$$

CREATE PROCEDURE sp_adaptive_exam_config_items_get_for_user(
  IN p_exam_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  SELECT i.item_id AS itemId, i.item_revision_sha256 AS revisionSha256,
    i.difficulty_b AS difficulty, i.discrimination_a AS discrimination, i.guessing_c AS guessing,
    i.difficulty_se AS difficultyStandardError, i.discrimination_se AS discriminationStandardError,
    i.guessing_se AS guessingStandardError, i.valid_response_count AS validResponseCount,
    i.fit_statistics_json AS fitStatistics, i.eligibility, r.model, r.sample_size AS sampleSize
  FROM adaptive_exam_configurations a
  JOIN exams e ON e.id = a.exam_id
  JOIN psychometric_calibration_runs r ON r.id = a.calibration_run_id
  JOIN psychometric_item_calibrations i ON i.calibration_run_id = r.id
  WHERE a.exam_id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id)
  ORDER BY i.item_id;
END$$

CREATE PROCEDURE sp_adaptive_exam_config_publish_for_teacher(
  IN p_exam_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36),
  IN p_item_bank_revision_sha256 CHAR(64), IN p_feasibility_report_json JSON
)
BEGIN
  UPDATE adaptive_exam_configurations a
  JOIN exams e ON e.id = a.exam_id
  JOIN psychometric_calibration_runs r ON r.id = a.calibration_run_id
  SET a.status = 'published', a.item_bank_revision_sha256 = p_item_bank_revision_sha256,
      a.feasibility_report_json = p_feasibility_report_json, a.published_by = p_user_id,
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
  DECLARE v_construct_id CHAR(36) DEFAULT NULL;
  DECLARE v_calibration_run_id CHAR(36) DEFAULT NULL;
  DECLARE v_item_bank_revision CHAR(64) DEFAULT NULL;
  DECLARE v_session_id CHAR(36) DEFAULT NULL;

  START TRANSACTION;
  SELECT COALESCE(a.alternate_start_at, e.start_date), COALESCE(a.alternate_end_at, e.end_date),
    LEAST(CAST(JSON_UNQUOTE(JSON_EXTRACT(c.configuration_json, '$.durationSeconds')) AS UNSIGNED), e.duration_minutes * 60)
      + COALESCE(a.extra_time_minutes, 0) * 60, c.configuration_json,
    c.construct_id, c.calibration_run_id, c.item_bank_revision_sha256
  INTO v_start, v_end, v_duration, v_configuration, v_construct_id, v_calibration_run_id, v_item_bank_revision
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
      configuration_json, state, ability_estimator, current_ability, posterior_variance,
      administered_count, active_item_id, item_sequence_json, content_state_json,
      exposure_decisions_json, deadline_ts
    )
    VALUES (
      p_session_id, p_exam_id, p_student_id, v_construct_id, v_calibration_run_id, v_item_bank_revision,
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

DELIMITER ;

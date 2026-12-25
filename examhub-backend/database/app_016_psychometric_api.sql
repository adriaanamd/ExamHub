-- Migration: expose owner-scoped psychometric constructs, historical data, and calibration jobs.

USE examhub;

DROP PROCEDURE IF EXISTS sp_psychometric_construct_list_for_user;
DROP PROCEDURE IF EXISTS sp_psychometric_construct_create;
DROP PROCEDURE IF EXISTS sp_psychometric_construct_get_for_user;
DROP PROCEDURE IF EXISTS sp_psychometric_exam_history_for_user;
DROP PROCEDURE IF EXISTS sp_psychometric_calibration_enqueue;
DROP PROCEDURE IF EXISTS sp_psychometric_calibration_get_for_user;
DROP PROCEDURE IF EXISTS sp_psychometric_items_for_construct_user;

DELIMITER $$

CREATE PROCEDURE sp_psychometric_construct_list_for_user(IN p_role VARCHAR(32), IN p_user_id CHAR(36))
BEGIN
  SELECT c.id, c.owner_user_id AS ownerUserId, c.construct_key AS constructKey,
    c.display_name AS displayName, c.subject, c.description, c.status,
    c.active_calibration_run_id AS activeCalibrationRunId, c.created_ts AS createdAt, c.updated_ts AS updatedAt
  FROM psychometric_constructs c
  WHERE p_role = 'admin' OR c.owner_user_id = p_user_id
  ORDER BY c.updated_ts DESC, c.id;
END$$

CREATE PROCEDURE sp_psychometric_construct_create(
  IN p_id CHAR(36), IN p_owner_user_id CHAR(36), IN p_construct_key VARCHAR(96),
  IN p_display_name VARCHAR(191), IN p_subject VARCHAR(191), IN p_description TEXT
)
BEGIN
  INSERT INTO psychometric_constructs (id, owner_user_id, construct_key, display_name, subject, description, status)
  VALUES (p_id, p_owner_user_id, p_construct_key, p_display_name, p_subject, NULLIF(TRIM(COALESCE(p_description, '')), ''), 'draft');
  SELECT id, owner_user_id AS ownerUserId, construct_key AS constructKey, display_name AS displayName,
    subject, description, status, active_calibration_run_id AS activeCalibrationRunId, created_ts AS createdAt
  FROM psychometric_constructs WHERE id = p_id;
END$$

CREATE PROCEDURE sp_psychometric_construct_get_for_user(
  IN p_construct_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  SELECT id, owner_user_id AS ownerUserId, construct_key AS constructKey, display_name AS displayName,
    subject, description, status, active_calibration_run_id AS activeCalibrationRunId, created_ts AS createdAt,
    updated_ts AS updatedAt
  FROM psychometric_constructs
  WHERE id = p_construct_id AND (p_role = 'admin' OR owner_user_id = p_user_id);
END$$

CREATE PROCEDURE sp_psychometric_exam_history_for_user(
  IN p_exam_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  SELECT e.id, e.teacher_id AS teacherId, c.subject, e.questions_json AS questions
  FROM exams e
  JOIN classes c ON c.id = e.class_id
  WHERE e.id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id);

  SELECT s.id, s.exam_id AS examId, s.status, s.answers_json AS answers
  FROM submissions s
  JOIN exams e ON e.id = s.exam_id
  WHERE e.id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id)
    AND s.status IN ('submitted', 'graded')
  ORDER BY s.submitted_at, s.id;
END$$

CREATE PROCEDURE sp_psychometric_calibration_enqueue(
  IN p_id CHAR(36), IN p_construct_id CHAR(36), IN p_requested_by CHAR(36), IN p_role VARCHAR(32),
  IN p_model VARCHAR(16), IN p_dataset_sha256 CHAR(64), IN p_configuration_json JSON, IN p_sample_size INT UNSIGNED
)
BEGIN
  INSERT INTO psychometric_calibration_runs (
    id, construct_id, requested_by, model, status, dataset_sha256, configuration_json, sample_size
  )
  SELECT p_id, c.id, p_requested_by, p_model, 'queued', p_dataset_sha256, p_configuration_json, p_sample_size
  FROM psychometric_constructs c
  WHERE c.id = p_construct_id AND (p_role = 'admin' OR c.owner_user_id = p_requested_by);

  SELECT id, construct_id AS constructId, requested_by AS requestedBy, model, status,
    dataset_sha256 AS datasetSha256, configuration_json AS configuration, sample_size AS sampleSize,
    created_ts AS createdAt
  FROM psychometric_calibration_runs WHERE id = p_id;
END$$

CREATE PROCEDURE sp_psychometric_calibration_get_for_user(
  IN p_run_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  SELECT r.id, r.construct_id AS constructId, r.requested_by AS requestedBy, r.model, r.status,
    r.dataset_sha256 AS datasetSha256, r.configuration_json AS configuration, r.diagnostics_json AS diagnostics,
    r.sample_size AS sampleSize, r.iteration_count AS iterationCount, r.log_likelihood AS logLikelihood,
    r.convergence_delta AS convergenceDelta, r.failure_code AS failureCode, r.created_ts AS createdAt,
    r.completed_ts AS completedAt
  FROM psychometric_calibration_runs r
  JOIN psychometric_constructs c ON c.id = r.construct_id
  WHERE r.id = p_run_id AND (p_role = 'admin' OR c.owner_user_id = p_user_id);

  SELECT i.item_id AS itemId, i.item_revision_sha256 AS revisionSha256,
    r.model, r.sample_size AS sampleSize, i.difficulty_b AS difficulty,
    i.discrimination_a AS discrimination, i.guessing_c AS guessing,
    i.difficulty_se AS difficultyStandardError, i.discrimination_se AS discriminationStandardError,
    i.guessing_se AS guessingStandardError, i.valid_response_count AS validResponseCount,
    i.standard_error_json AS parameterUncertainty, i.fit_statistics_json AS fitStatistics, i.eligibility
  FROM psychometric_item_calibrations i
  JOIN psychometric_calibration_runs r ON r.id = i.calibration_run_id
  JOIN psychometric_constructs c ON c.id = r.construct_id
  WHERE r.id = p_run_id AND (p_role = 'admin' OR c.owner_user_id = p_user_id)
  ORDER BY i.item_id;
END$$

CREATE PROCEDURE sp_psychometric_items_for_construct_user(
  IN p_construct_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  SELECT i.item_id AS itemId, i.item_revision_sha256 AS revisionSha256, r.id AS calibrationRunId,
    r.model, r.sample_size AS sampleSize, i.difficulty_b AS difficulty,
    i.discrimination_a AS discrimination, i.guessing_c AS guessing,
    i.difficulty_se AS difficultyStandardError, i.discrimination_se AS discriminationStandardError,
    i.guessing_se AS guessingStandardError, i.valid_response_count AS validResponseCount,
    i.fit_statistics_json AS fitStatistics, i.eligibility,
    CASE i.eligibility WHEN 'eligible' THEN 'calibrated' WHEN 'retired' THEN 'retired'
      WHEN 'flagged' THEN 'flagged' ELSE 'provisional' END AS lifecycleStatus
  FROM psychometric_constructs c
  JOIN psychometric_calibration_runs r ON r.id = c.active_calibration_run_id
  JOIN psychometric_item_calibrations i ON i.calibration_run_id = r.id
  WHERE c.id = p_construct_id AND (p_role = 'admin' OR c.owner_user_id = p_user_id)
  ORDER BY i.item_id;
END$$

DELIMITER ;

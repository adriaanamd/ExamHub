-- Durable, leased calibration claims keep the numerical worker private to jobs.

USE examhub;

CREATE TABLE IF NOT EXISTS psychometric_calibration_worker_attempts (
  calibration_run_id CHAR(36) NOT NULL,
  attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  lease_started_ts DATETIME NULL,
  updated_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (calibration_run_id),
  CONSTRAINT fk_psychometric_worker_attempt_run FOREIGN KEY (calibration_run_id)
    REFERENCES psychometric_calibration_runs(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS sp_psychometric_calibration_claim;
DROP PROCEDURE IF EXISTS sp_psychometric_calibration_renew_lease;
DROP PROCEDURE IF EXISTS sp_psychometric_calibration_item_upsert;
DROP PROCEDURE IF EXISTS sp_psychometric_calibration_complete;
DROP PROCEDURE IF EXISTS sp_psychometric_calibration_fail;
DELIMITER $$
CREATE PROCEDURE sp_psychometric_calibration_claim()
BEGIN
  DECLARE v_id CHAR(36) DEFAULT NULL;
  DECLARE v_lock INT DEFAULT 0;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_id = NULL;

  SELECT GET_LOCK('examhub_psychometric_calibration_worker', 0) INTO v_lock;
  IF v_lock = 1 THEN
    START TRANSACTION;
    UPDATE psychometric_calibration_runs r
    JOIN psychometric_calibration_worker_attempts a ON a.calibration_run_id = r.id
    SET r.status = 'failed', r.failure_code = 'worker_attempts_exhausted',
        r.completed_ts = UTC_TIMESTAMP()
    WHERE a.attempt_count >= 3 AND (
      r.status = 'queued' OR (r.status = 'running'
        AND a.lease_started_ts < UTC_TIMESTAMP() - INTERVAL 60 MINUTE)
    );
    DELETE p FROM psychometric_calibration_payloads p
    JOIN psychometric_calibration_runs r ON r.id = p.calibration_run_id
    WHERE r.status = 'failed' AND r.failure_code = 'worker_attempts_exhausted';

    SELECT r.id INTO v_id
    FROM psychometric_calibration_runs r
    LEFT JOIN psychometric_calibration_worker_attempts a ON a.calibration_run_id = r.id
    WHERE (r.status = 'queued' OR (
        r.status = 'running' AND a.lease_started_ts < UTC_TIMESTAMP() - INTERVAL 60 MINUTE
      )) AND COALESCE(a.attempt_count, 0) < 3
    ORDER BY r.created_ts, r.id
    LIMIT 1
    FOR UPDATE SKIP LOCKED;

    IF v_id IS NOT NULL THEN
      INSERT INTO psychometric_calibration_worker_attempts (
        calibration_run_id, attempt_count, lease_started_ts
      ) VALUES (v_id, 1, UTC_TIMESTAMP())
      ON DUPLICATE KEY UPDATE attempt_count = attempt_count + 1,
        lease_started_ts = UTC_TIMESTAMP();
      UPDATE psychometric_calibration_runs
      SET status = 'running', started_ts = UTC_TIMESTAMP(), failure_code = NULL, failure_detail = NULL
      WHERE id = v_id;
    END IF;
    COMMIT;

    IF v_id IS NOT NULL THEN
      SELECT r.id, r.model, r.dataset_sha256 AS datasetSha256,
        r.configuration_json AS configuration, r.sample_size AS sampleSize,
        p.payload_ciphertext AS payloadCiphertext, p.payload_iv AS payloadIv, p.payload_tag AS payloadTag
      FROM psychometric_calibration_runs r
      LEFT JOIN psychometric_calibration_payloads p ON p.calibration_run_id = r.id
      WHERE r.id = v_id;
    ELSE
      DO RELEASE_LOCK('examhub_psychometric_calibration_worker');
    END IF;
  END IF;
END$$

CREATE PROCEDURE sp_psychometric_calibration_renew_lease(IN p_run_id CHAR(36))
BEGIN
  UPDATE psychometric_calibration_worker_attempts a
  JOIN psychometric_calibration_runs r ON r.id = a.calibration_run_id
  SET a.lease_started_ts = UTC_TIMESTAMP(), r.started_ts = UTC_TIMESTAMP()
  WHERE a.calibration_run_id = p_run_id AND r.status = 'running';
  SELECT EXISTS (
    SELECT 1 FROM psychometric_calibration_worker_attempts a
    JOIN psychometric_calibration_runs r ON r.id = a.calibration_run_id
    WHERE a.calibration_run_id = p_run_id AND r.status = 'running'
  ) AS renewed;
END$$

CREATE PROCEDURE sp_psychometric_calibration_item_upsert(
  IN p_run_id CHAR(36), IN p_item_id VARCHAR(64), IN p_revision_sha256 CHAR(64),
  IN p_difficulty DOUBLE, IN p_discrimination DOUBLE, IN p_guessing DOUBLE,
  IN p_difficulty_se DOUBLE, IN p_discrimination_se DOUBLE, IN p_guessing_se DOUBLE,
  IN p_valid_response_count INT UNSIGNED, IN p_standard_error_json JSON,
  IN p_fit_statistics_json JSON, IN p_eligibility VARCHAR(16)
)
BEGIN
  IF p_eligibility NOT IN ('provisional', 'eligible', 'flagged', 'retired')
    OR NOT EXISTS (SELECT 1 FROM psychometric_calibration_runs WHERE id = p_run_id AND status = 'running') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'invalid_psychometric_calibration_item';
  END IF;
  INSERT INTO psychometric_item_calibrations (
    calibration_run_id, item_id, item_revision_sha256, difficulty_b, discrimination_a, guessing_c,
    difficulty_se, discrimination_se, guessing_se, valid_response_count,
    standard_error_json, fit_statistics_json, eligibility
  ) VALUES (
    p_run_id, p_item_id, p_revision_sha256, p_difficulty, p_discrimination, p_guessing,
    p_difficulty_se, p_discrimination_se, p_guessing_se, p_valid_response_count,
    p_standard_error_json, p_fit_statistics_json, p_eligibility
  )
  ON DUPLICATE KEY UPDATE difficulty_b = VALUES(difficulty_b),
    discrimination_a = VALUES(discrimination_a), guessing_c = VALUES(guessing_c),
    difficulty_se = VALUES(difficulty_se), discrimination_se = VALUES(discrimination_se),
    guessing_se = VALUES(guessing_se), valid_response_count = VALUES(valid_response_count),
    standard_error_json = VALUES(standard_error_json), fit_statistics_json = VALUES(fit_statistics_json),
    eligibility = VALUES(eligibility);
END$$

CREATE PROCEDURE sp_psychometric_calibration_complete(
  IN p_run_id CHAR(36), IN p_status VARCHAR(16), IN p_diagnostics_json JSON,
  IN p_iteration_count INT UNSIGNED, IN p_log_likelihood DOUBLE, IN p_convergence_delta DOUBLE,
  IN p_solver_version VARCHAR(96), IN p_failure_code VARCHAR(64)
)
BEGIN
  IF p_status NOT IN ('converged', 'failed') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'invalid_psychometric_calibration_terminal_status';
  END IF;
  UPDATE psychometric_calibration_runs
  SET status = p_status, diagnostics_json = p_diagnostics_json,
      iteration_count = p_iteration_count, log_likelihood = p_log_likelihood,
      convergence_delta = p_convergence_delta, solver_version = p_solver_version,
      failure_code = p_failure_code, failure_detail = NULL, completed_ts = UTC_TIMESTAMP()
  WHERE id = p_run_id AND status = 'running';
  IF ROW_COUNT() = 1 THEN
    DELETE FROM psychometric_calibration_payloads WHERE calibration_run_id = p_run_id;
  END IF;
  DO RELEASE_LOCK('examhub_psychometric_calibration_worker');
END$$

CREATE PROCEDURE sp_psychometric_calibration_fail(
  IN p_run_id CHAR(36), IN p_failure_code VARCHAR(64)
)
BEGIN
  UPDATE psychometric_calibration_runs
  SET status = 'failed', failure_code = p_failure_code,
      failure_detail = NULL, completed_ts = UTC_TIMESTAMP()
  WHERE id = p_run_id AND status = 'running';
  IF ROW_COUNT() = 1 THEN
    DELETE FROM psychometric_calibration_payloads WHERE calibration_run_id = p_run_id;
  END IF;
  DO RELEASE_LOCK('examhub_psychometric_calibration_worker');
END$$
DELIMITER ;

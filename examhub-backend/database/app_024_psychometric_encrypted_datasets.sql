-- Store minimized historical response matrices only as authenticated ciphertext.
-- Existing calibration runs and historical submissions are not modified.

USE examhub;

CREATE TABLE IF NOT EXISTS psychometric_calibration_payloads (
  calibration_run_id CHAR(36) NOT NULL,
  payload_ciphertext MEDIUMTEXT NOT NULL,
  payload_iv VARCHAR(32) NOT NULL,
  payload_tag VARCHAR(32) NOT NULL,
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (calibration_run_id),
  CONSTRAINT fk_psychometric_payload_run FOREIGN KEY (calibration_run_id)
    REFERENCES psychometric_calibration_runs(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS sp_psychometric_calibration_enqueue_with_payload;
DELIMITER $$
CREATE PROCEDURE sp_psychometric_calibration_enqueue_with_payload(
  IN p_id CHAR(36), IN p_construct_id CHAR(36), IN p_requested_by CHAR(36), IN p_role VARCHAR(32),
  IN p_model VARCHAR(16), IN p_dataset_sha256 CHAR(64), IN p_configuration_json JSON,
  IN p_sample_size INT UNSIGNED, IN p_payload_ciphertext MEDIUMTEXT,
  IN p_payload_iv VARCHAR(32), IN p_payload_tag VARCHAR(32)
)
BEGIN
  DECLARE v_inserted INT DEFAULT 0;
  IF p_model NOT IN ('rasch', '2pl', '3pl') OR p_payload_ciphertext IS NULL
    OR p_payload_ciphertext = '' OR p_payload_iv IS NULL OR p_payload_tag IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'invalid_psychometric_calibration_payload';
  END IF;

  START TRANSACTION;
  INSERT INTO psychometric_calibration_runs (
    id, construct_id, requested_by, model, status, dataset_sha256, configuration_json, sample_size
  )
  SELECT p_id, c.id, p_requested_by, p_model, 'queued', p_dataset_sha256, p_configuration_json, p_sample_size
  FROM psychometric_constructs c
  WHERE c.id = p_construct_id AND (p_role = 'admin' OR c.owner_user_id = p_requested_by);
  SET v_inserted = ROW_COUNT();

  IF v_inserted = 1 THEN
    INSERT INTO psychometric_calibration_payloads (
      calibration_run_id, payload_ciphertext, payload_iv, payload_tag
    ) VALUES (p_id, p_payload_ciphertext, p_payload_iv, p_payload_tag);
  END IF;
  COMMIT;

  SELECT id, construct_id AS constructId, requested_by AS requestedBy, model, status,
    dataset_sha256 AS datasetSha256, configuration_json AS configuration, sample_size AS sampleSize,
    created_ts AS createdAt
  FROM psychometric_calibration_runs WHERE id = p_id;
END$$
DELIMITER ;

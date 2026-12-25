-- Migration: persist adaptive exam sessions, responses and item exposure reservations.
-- Session writes and exposure reservations are owned by Assessment.

USE examhub;

CREATE TABLE IF NOT EXISTS adaptive_exam_sessions (
  id CHAR(36) NOT NULL,
  exam_id CHAR(36) NOT NULL,
  student_id CHAR(36) NOT NULL,
  construct_id CHAR(36) NOT NULL,
  calibration_run_id CHAR(36) NOT NULL,
  item_bank_revision_sha256 CHAR(64) NOT NULL,
  configuration_json JSON NOT NULL,
  state ENUM('active', 'completed', 'invalidated', 'expired') NOT NULL DEFAULT 'active',
  ability_estimator ENUM('mle', 'map', 'eap') NOT NULL DEFAULT 'eap',
  current_ability DOUBLE NOT NULL DEFAULT 0,
  posterior_variance DOUBLE NOT NULL DEFAULT 1,
  administered_count INT UNSIGNED NOT NULL DEFAULT 0,
  active_item_id VARCHAR(64) NULL,
  item_sequence_json JSON NOT NULL,
  content_state_json JSON NOT NULL,
  exposure_decisions_json JSON NOT NULL,
  started_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deadline_ts DATETIME NOT NULL,
  completed_ts DATETIME NULL,
  stopping_reason ENUM('precision', 'maximum_length', 'time_limit', 'item_bank_exhausted', 'classification', 'invalidated', 'none') NOT NULL DEFAULT 'none',
  version INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_adaptive_session_student_state (student_id, state, deadline_ts),
  KEY idx_adaptive_session_exam_state (exam_id, state),
  CONSTRAINT fk_adaptive_session_exam FOREIGN KEY (exam_id) REFERENCES exams(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adaptive_session_student FOREIGN KEY (student_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adaptive_session_construct FOREIGN KEY (construct_id) REFERENCES psychometric_constructs(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adaptive_session_calibration FOREIGN KEY (calibration_run_id) REFERENCES psychometric_calibration_runs(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS adaptive_session_responses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_id CHAR(36) NOT NULL,
  item_id VARCHAR(64) NOT NULL,
  item_revision_sha256 CHAR(64) NOT NULL,
  response_value JSON NOT NULL,
  scored_correct TINYINT(1) NOT NULL,
  idempotency_key CHAR(64) NOT NULL,
  ability_after DOUBLE NOT NULL,
  posterior_variance_after DOUBLE NOT NULL,
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_adaptive_response_session_item (session_id, item_id),
  UNIQUE KEY uq_adaptive_response_idempotency (session_id, idempotency_key),
  CONSTRAINT fk_adaptive_response_session FOREIGN KEY (session_id) REFERENCES adaptive_exam_sessions(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS adaptive_item_exposure (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  construct_id CHAR(36) NOT NULL,
  item_id VARCHAR(64) NOT NULL,
  item_revision_sha256 CHAR(64) NOT NULL,
  exposure_window VARCHAR(64) NOT NULL,
  eligible_sessions INT UNSIGNED NOT NULL DEFAULT 0,
  administrations INT UNSIGNED NOT NULL DEFAULT 0,
  active_reservations INT UNSIGNED NOT NULL DEFAULT 0,
  maximum_exposure INT UNSIGNED NOT NULL,
  updated_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_adaptive_exposure_item_window (construct_id, item_id, item_revision_sha256, exposure_window),
  KEY idx_adaptive_exposure_window (construct_id, exposure_window),
  CONSTRAINT fk_adaptive_exposure_construct FOREIGN KEY (construct_id) REFERENCES psychometric_constructs(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

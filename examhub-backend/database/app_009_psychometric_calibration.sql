-- Migration: introduce construct-scoped psychometric calibration records.
-- This migration is additive and keeps all existing exams and submissions intact.

USE examhub;

CREATE TABLE IF NOT EXISTS psychometric_constructs (
  id CHAR(36) NOT NULL,
  owner_user_id CHAR(36) NOT NULL,
  construct_key VARCHAR(96) NOT NULL,
  display_name VARCHAR(191) NOT NULL,
  subject VARCHAR(191) NOT NULL,
  description TEXT NULL,
  status ENUM('draft', 'active', 'retired') NOT NULL DEFAULT 'draft',
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_psychometric_construct_owner_key (owner_user_id, construct_key),
  KEY idx_psychometric_construct_status (status, updated_ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS psychometric_calibration_runs (
  id CHAR(36) NOT NULL,
  construct_id CHAR(36) NOT NULL,
  requested_by CHAR(36) NOT NULL,
  model ENUM('rasch', '2pl', '3pl') NOT NULL DEFAULT 'rasch',
  status ENUM('queued', 'running', 'converged', 'failed', 'cancelled', 'rolled_back') NOT NULL DEFAULT 'queued',
  dataset_sha256 CHAR(64) NOT NULL,
  configuration_json JSON NOT NULL,
  diagnostics_json JSON NULL,
  solver_version VARCHAR(96) NULL,
  sample_size INT UNSIGNED NOT NULL DEFAULT 0,
  iteration_count INT UNSIGNED NOT NULL DEFAULT 0,
  log_likelihood DOUBLE NULL,
  convergence_delta DOUBLE NULL,
  failure_code VARCHAR(64) NULL,
  failure_detail VARCHAR(512) NULL,
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_ts DATETIME NULL,
  completed_ts DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_psychometric_runs_construct_status (construct_id, status, created_ts),
  KEY idx_psychometric_runs_dataset (dataset_sha256),
  CONSTRAINT fk_psychometric_run_construct FOREIGN KEY (construct_id)
    REFERENCES psychometric_constructs(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS psychometric_item_calibrations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  calibration_run_id CHAR(36) NOT NULL,
  item_id VARCHAR(64) NOT NULL,
  item_revision_sha256 CHAR(64) NOT NULL,
  difficulty_b DOUBLE NULL,
  discrimination_a DOUBLE NULL,
  guessing_c DOUBLE NULL,
  difficulty_se DOUBLE NULL,
  discrimination_se DOUBLE NULL,
  guessing_se DOUBLE NULL,
  valid_response_count INT UNSIGNED NOT NULL DEFAULT 0,
  standard_error_json JSON NULL,
  fit_statistics_json JSON NULL,
  eligibility ENUM('provisional', 'eligible', 'flagged', 'retired') NOT NULL DEFAULT 'provisional',
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_psychometric_item_run_revision (calibration_run_id, item_id, item_revision_sha256),
  KEY idx_psychometric_item_lookup (item_id, item_revision_sha256, eligibility),
  CONSTRAINT fk_psychometric_item_run FOREIGN KEY (calibration_run_id)
    REFERENCES psychometric_calibration_runs(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

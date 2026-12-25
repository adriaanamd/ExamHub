-- Migration: add the Analytics-owned active calibration pointer.
-- Existing calibration rows remain immutable and continue to be referenced by sessions.

USE examhub;

ALTER TABLE psychometric_constructs
  ADD COLUMN IF NOT EXISTS active_calibration_run_id CHAR(36) NULL AFTER status;

SET @add_active_calibration_fk := (
  SELECT IF(
    EXISTS (
      SELECT 1 FROM information_schema.table_constraints
      WHERE constraint_schema = DATABASE()
        AND table_name = 'psychometric_constructs'
        AND constraint_name = 'fk_psychometric_construct_active_run'
    ),
    'DO 0',
    'ALTER TABLE psychometric_constructs ADD CONSTRAINT fk_psychometric_construct_active_run FOREIGN KEY (active_calibration_run_id) REFERENCES psychometric_calibration_runs(id) ON UPDATE CASCADE ON DELETE RESTRICT'
  )
);
PREPARE psychometric_stmt FROM @add_active_calibration_fk;
EXECUTE psychometric_stmt;
DEALLOCATE PREPARE psychometric_stmt;

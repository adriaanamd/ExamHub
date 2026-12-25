-- Migration: persist adaptive examination selection and integrity audit events.

USE examhub_logs;

CREATE TABLE IF NOT EXISTS adaptive_exam_audit_events (
  event_id CHAR(36) NOT NULL,
  session_id CHAR(36) NOT NULL,
  exam_id CHAR(36) NOT NULL,
  student_id CHAR(36) NOT NULL,
  event_type ENUM(
    'session_started', 'item_selected', 'response_scored', 'ability_updated',
    'stopping_decision', 'session_completed', 'session_invalidated', 'integrity_flag',
    'item_reservation_rejected'
  ) NOT NULL,
  item_id VARCHAR(64) NULL,
  item_revision_sha256 CHAR(64) NULL,
  details_json JSON NOT NULL,
  occurred_at DATETIME NOT NULL DEFAULT UTC_TIMESTAMP(),
  PRIMARY KEY (event_id),
  KEY idx_adaptive_audit_session_time (session_id, occurred_at),
  KEY idx_adaptive_audit_exam_student (exam_id, student_id, occurred_at),
  KEY idx_adaptive_audit_item (item_id, occurred_at),
  KEY idx_adaptive_audit_type_time (event_type, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS sp_integrity_adaptive_event_record;
DROP PROCEDURE IF EXISTS sp_integrity_adaptive_events_by_session;

DELIMITER $$

CREATE PROCEDURE sp_integrity_adaptive_event_record(
  IN p_event_id CHAR(36),
  IN p_session_id CHAR(36),
  IN p_exam_id CHAR(36),
  IN p_student_id CHAR(36),
  IN p_event_type VARCHAR(32),
  IN p_item_id VARCHAR(64),
  IN p_item_revision_sha256 CHAR(64),
  IN p_details_json JSON
)
BEGIN
  INSERT IGNORE INTO adaptive_exam_audit_events (
    event_id, session_id, exam_id, student_id, event_type, item_id, item_revision_sha256, details_json
  ) VALUES (
    p_event_id, p_session_id, p_exam_id, p_student_id, p_event_type,
    NULLIF(TRIM(COALESCE(p_item_id, '')), ''),
    NULLIF(TRIM(COALESCE(p_item_revision_sha256, '')), ''),
    COALESCE(p_details_json, JSON_OBJECT())
  );
  SELECT IF(ROW_COUNT() = 1, 'recorded', 'duplicate') AS status;
END$$

CREATE PROCEDURE sp_integrity_adaptive_events_by_session(IN p_session_id CHAR(36))
BEGIN
  SELECT event_id, session_id, exam_id, student_id, event_type, item_id,
    item_revision_sha256, details_json, occurred_at
  FROM adaptive_exam_audit_events
  WHERE session_id = p_session_id
  ORDER BY occurred_at, event_id;
END$$

DELIMITER ;

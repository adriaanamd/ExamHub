-- Migration: atomically claim one active item and its exposure reservation per session.

USE examhub;

DROP PROCEDURE IF EXISTS sp_adaptive_session_claim_item;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_session_claim_item(
  IN p_session_id CHAR(36),
  IN p_student_id CHAR(36),
  IN p_expected_version INT UNSIGNED,
  IN p_item_id VARCHAR(64),
  IN p_item_revision_sha256 CHAR(64),
  IN p_exposure_window VARCHAR(64),
  IN p_maximum_exposure INT UNSIGNED
)
BEGIN
  DECLARE v_state VARCHAR(16) DEFAULT NULL;
  DECLARE v_active_item_id VARCHAR(64) DEFAULT NULL;
  DECLARE v_construct_id CHAR(36) DEFAULT NULL;
  DECLARE v_version INT UNSIGNED DEFAULT NULL;
  DECLARE v_item_sequence LONGTEXT DEFAULT '[]';
  DECLARE v_status VARCHAR(16) DEFAULT 'conflict';

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;
  SELECT state, active_item_id, construct_id, version, item_sequence_json
  INTO v_state, v_active_item_id, v_construct_id, v_version, v_item_sequence
  FROM adaptive_exam_sessions
  WHERE id = p_session_id AND student_id = p_student_id
  FOR UPDATE;

  IF v_state = 'active' AND v_active_item_id IS NOT NULL THEN
    SET v_status = 'resumed';
  ELSEIF v_state = 'active' AND v_active_item_id IS NULL AND v_version = p_expected_version
    AND p_maximum_exposure > 0 AND NOT JSON_CONTAINS(v_item_sequence, JSON_QUOTE(p_item_id), '$') THEN
    INSERT INTO adaptive_item_exposure (
      construct_id, item_id, item_revision_sha256, exposure_window,
      eligible_sessions, administrations, active_reservations, maximum_exposure
    ) VALUES (v_construct_id, p_item_id, p_item_revision_sha256, p_exposure_window, 0, 0, 0, p_maximum_exposure)
    ON DUPLICATE KEY UPDATE maximum_exposure = LEAST(maximum_exposure, p_maximum_exposure);

    INSERT IGNORE INTO adaptive_session_eligible_items (
      session_id, construct_id, item_id, item_revision_sha256, exposure_window
    ) VALUES (p_session_id, v_construct_id, p_item_id, p_item_revision_sha256, p_exposure_window);
    IF ROW_COUNT() = 1 THEN
      UPDATE adaptive_item_exposure
      SET eligible_sessions = eligible_sessions + 1
      WHERE construct_id = v_construct_id AND item_id = p_item_id
        AND item_revision_sha256 = p_item_revision_sha256 AND exposure_window = p_exposure_window;
    END IF;

    UPDATE adaptive_item_exposure
    SET active_reservations = active_reservations + 1
    WHERE construct_id = v_construct_id AND item_id = p_item_id
      AND item_revision_sha256 = p_item_revision_sha256 AND exposure_window = p_exposure_window
      AND administrations + active_reservations < maximum_exposure;
    IF ROW_COUNT() = 1 THEN
      INSERT INTO adaptive_item_exposure_reservations (
        session_id, construct_id, item_id, item_revision_sha256, exposure_window, state
      ) VALUES (p_session_id, v_construct_id, p_item_id, p_item_revision_sha256, p_exposure_window, 'reserved')
      ON DUPLICATE KEY UPDATE state = 'reserved', finalized_ts = NULL;
      UPDATE adaptive_exam_sessions
      SET active_item_id = p_item_id,
          exposure_decisions_json = JSON_ARRAY_APPEND(
            exposure_decisions_json, '$', JSON_OBJECT('itemId', p_item_id, 'window', p_exposure_window, 'decision', 'reserved')
          ),
          version = version + 1
      WHERE id = p_session_id AND state = 'active' AND active_item_id IS NULL AND version = p_expected_version;
      SET v_status = 'claimed';
      SET v_active_item_id = p_item_id;
      SET v_version = v_version + 1;
    ELSE
      SET v_status = 'exposure_limited';
    END IF;
  END IF;
  COMMIT;

  SELECT v_status AS status, v_active_item_id AS active_item_id, v_version AS version;
END$$

DELIMITER ;

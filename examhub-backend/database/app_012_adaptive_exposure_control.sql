-- Migration: make exposure accounting idempotent and reservation limits atomic.
-- Assessment owns this state; reservation procedures serialize updates per item/window.

USE examhub;

CREATE TABLE IF NOT EXISTS adaptive_session_eligible_items (
  session_id CHAR(36) NOT NULL,
  construct_id CHAR(36) NOT NULL,
  item_id VARCHAR(64) NOT NULL,
  item_revision_sha256 CHAR(64) NOT NULL,
  exposure_window VARCHAR(64) NOT NULL,
  PRIMARY KEY (session_id, item_id, item_revision_sha256, exposure_window),
  KEY idx_adaptive_eligibility_item (construct_id, item_id, item_revision_sha256, exposure_window),
  CONSTRAINT fk_adaptive_eligibility_session FOREIGN KEY (session_id) REFERENCES adaptive_exam_sessions(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS adaptive_item_exposure_reservations (
  session_id CHAR(36) NOT NULL,
  construct_id CHAR(36) NOT NULL,
  item_id VARCHAR(64) NOT NULL,
  item_revision_sha256 CHAR(64) NOT NULL,
  exposure_window VARCHAR(64) NOT NULL,
  state ENUM('reserved', 'committed', 'released') NOT NULL DEFAULT 'reserved',
  created_ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finalized_ts DATETIME NULL,
  PRIMARY KEY (session_id, item_id, item_revision_sha256, exposure_window),
  KEY idx_adaptive_reservation_item (construct_id, item_id, item_revision_sha256, exposure_window, state),
  CONSTRAINT fk_adaptive_reservation_session FOREIGN KEY (session_id) REFERENCES adaptive_exam_sessions(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS sp_adaptive_item_exposure_register_eligible;
DROP PROCEDURE IF EXISTS sp_adaptive_item_exposure_reserve;
DROP PROCEDURE IF EXISTS sp_adaptive_item_exposure_finalize;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_item_exposure_register_eligible(
  IN p_session_id CHAR(36),
  IN p_construct_id CHAR(36),
  IN p_item_id VARCHAR(64),
  IN p_revision_sha256 CHAR(64),
  IN p_exposure_window VARCHAR(64),
  IN p_maximum_exposure INT UNSIGNED
)
BEGIN
  INSERT INTO adaptive_item_exposure (
    construct_id, item_id, item_revision_sha256, exposure_window,
    eligible_sessions, administrations, active_reservations, maximum_exposure
  ) VALUES (p_construct_id, p_item_id, p_revision_sha256, p_exposure_window, 0, 0, 0, p_maximum_exposure)
  ON DUPLICATE KEY UPDATE maximum_exposure = LEAST(maximum_exposure, p_maximum_exposure);

  INSERT IGNORE INTO adaptive_session_eligible_items (
    session_id, construct_id, item_id, item_revision_sha256, exposure_window
  ) VALUES (p_session_id, p_construct_id, p_item_id, p_revision_sha256, p_exposure_window);

  IF ROW_COUNT() = 1 THEN
    UPDATE adaptive_item_exposure
    SET eligible_sessions = eligible_sessions + 1
    WHERE construct_id = p_construct_id AND item_id = p_item_id
      AND item_revision_sha256 = p_revision_sha256 AND exposure_window = p_exposure_window;
  END IF;
END$$

CREATE PROCEDURE sp_adaptive_item_exposure_reserve(
  IN p_session_id CHAR(36),
  IN p_construct_id CHAR(36),
  IN p_item_id VARCHAR(64),
  IN p_revision_sha256 CHAR(64),
  IN p_exposure_window VARCHAR(64),
  IN p_maximum_exposure INT UNSIGNED
)
BEGIN
  DECLARE v_reserved TINYINT DEFAULT 0;
  DECLARE v_state VARCHAR(16) DEFAULT NULL;

  START TRANSACTION;
  INSERT INTO adaptive_item_exposure (
    construct_id, item_id, item_revision_sha256, exposure_window,
    eligible_sessions, administrations, active_reservations, maximum_exposure
  ) VALUES (p_construct_id, p_item_id, p_revision_sha256, p_exposure_window, 0, 0, 0, p_maximum_exposure)
  ON DUPLICATE KEY UPDATE maximum_exposure = LEAST(maximum_exposure, p_maximum_exposure);

  SELECT state INTO v_state
  FROM adaptive_item_exposure_reservations
  WHERE session_id = p_session_id AND item_id = p_item_id
    AND item_revision_sha256 = p_revision_sha256 AND exposure_window = p_exposure_window
  FOR UPDATE;

  IF v_state = 'reserved' THEN
    SET v_reserved = 1;
  ELSEIF v_state = 'committed' THEN
    SET v_reserved = 0;
  ELSE
    UPDATE adaptive_item_exposure
    SET active_reservations = active_reservations + 1
    WHERE construct_id = p_construct_id AND item_id = p_item_id
      AND item_revision_sha256 = p_revision_sha256 AND exposure_window = p_exposure_window
      AND administrations + active_reservations < maximum_exposure;
    IF ROW_COUNT() = 1 THEN
      INSERT INTO adaptive_item_exposure_reservations (
        session_id, construct_id, item_id, item_revision_sha256, exposure_window, state
      ) VALUES (p_session_id, p_construct_id, p_item_id, p_revision_sha256, p_exposure_window, 'reserved')
      ON DUPLICATE KEY UPDATE state = 'reserved', finalized_ts = NULL;
      SET v_reserved = 1;
    END IF;
  END IF;
  COMMIT;

  SELECT v_reserved AS reserved, administrations, active_reservations, maximum_exposure
  FROM adaptive_item_exposure
  WHERE construct_id = p_construct_id AND item_id = p_item_id
    AND item_revision_sha256 = p_revision_sha256 AND exposure_window = p_exposure_window;
END$$

CREATE PROCEDURE sp_adaptive_item_exposure_finalize(
  IN p_session_id CHAR(36),
  IN p_item_id VARCHAR(64),
  IN p_revision_sha256 CHAR(64),
  IN p_exposure_window VARCHAR(64),
  IN p_administered TINYINT
)
BEGIN
  DECLARE v_state VARCHAR(16) DEFAULT NULL;
  DECLARE v_construct_id CHAR(36) DEFAULT NULL;
  START TRANSACTION;
  SELECT construct_id, state INTO v_construct_id, v_state
  FROM adaptive_item_exposure_reservations
  WHERE session_id = p_session_id AND item_id = p_item_id
    AND item_revision_sha256 = p_revision_sha256 AND exposure_window = p_exposure_window
  FOR UPDATE;

  IF v_state = 'reserved' THEN
    UPDATE adaptive_item_exposure
    SET active_reservations = GREATEST(0, active_reservations - 1),
        administrations = administrations + IF(p_administered = 1, 1, 0)
    WHERE construct_id = v_construct_id AND item_id = p_item_id
      AND item_revision_sha256 = p_revision_sha256 AND exposure_window = p_exposure_window;
    UPDATE adaptive_item_exposure_reservations
    SET state = IF(p_administered = 1, 'committed', 'released'), finalized_ts = CURRENT_TIMESTAMP
    WHERE session_id = p_session_id AND item_id = p_item_id
      AND item_revision_sha256 = p_revision_sha256 AND exposure_window = p_exposure_window;
  END IF;
  COMMIT;
END$$

DELIMITER ;

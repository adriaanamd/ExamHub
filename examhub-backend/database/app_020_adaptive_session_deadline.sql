-- Migration: persist the authoritative UTC deadline in the adaptive session read model.

USE examhub;

DROP PROCEDURE IF EXISTS sp_adaptive_session_get_for_student;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_session_get_for_student(
  IN p_session_id CHAR(36),
  IN p_student_id CHAR(36)
)
BEGIN
  SELECT s.id, s.student_id, s.state, s.version, s.active_item_id, s.ability_estimator,
    s.current_ability, s.posterior_variance, s.configuration_json, s.deadline_ts, e.questions_json
  FROM adaptive_exam_sessions s
  JOIN exams e ON e.id = s.exam_id
  WHERE s.id = p_session_id AND s.student_id = p_student_id;

  SELECT r.item_id, r.item_revision_sha256, r.response_value, r.scored_correct,
    r.ability_after, r.posterior_variance_after, r.created_ts
  FROM adaptive_session_responses r
  JOIN adaptive_exam_sessions s ON s.id = r.session_id
  WHERE r.session_id = p_session_id AND s.student_id = p_student_id
  ORDER BY r.id;

  SELECT c.item_id, c.item_revision_sha256, c.difficulty_b, c.discrimination_a, c.guessing_c,
    c.eligibility, run.model
  FROM adaptive_exam_sessions s
  JOIN psychometric_calibration_runs run ON run.id = s.calibration_run_id
  JOIN psychometric_item_calibrations c ON c.calibration_run_id = s.calibration_run_id
  WHERE s.id = p_session_id AND s.student_id = p_student_id
    AND (c.eligibility = 'eligible' OR (
      c.eligibility = 'provisional'
      AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.configuration_json, '$.pilotMode')), 'false') = 'true'
    ));
END$$

DELIMITER ;

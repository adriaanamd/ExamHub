-- Owner-scoped, de-identified result snapshot for the Analytics Service.

USE examhub;

DROP PROCEDURE IF EXISTS sp_adaptive_exam_results_snapshot_for_owner;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_exam_results_snapshot_for_owner(
  IN p_exam_id CHAR(36), IN p_user_id CHAR(36), IN p_role VARCHAR(32)
)
BEGIN
  SELECT e.id AS examId, e.title, c.name AS className, c.subject,
    s.state AS sessionState, s.stopping_reason AS sessionStoppingReason,
    s.administered_count AS currentAdministeredCount,
    r.completion_status AS completionStatus, r.stopping_reason AS stoppingReason,
    r.administered_count AS administeredCount, r.correct_count AS correctCount,
    r.raw_percentage AS rawPercentage, r.ability_estimate AS abilityEstimate,
    r.posterior_variance AS posteriorVariance, r.ability_standard_error AS abilityStandardError,
    r.scaled_score AS scaledScore, r.scaled_standard_error AS scaledStandardError,
    r.precision_met AS precisionMet
  FROM exams e
  JOIN classes c ON c.id = e.class_id
  LEFT JOIN adaptive_exam_sessions s ON s.exam_id = e.id
  LEFT JOIN adaptive_exam_results r ON r.session_id = s.id
  WHERE e.id = p_exam_id AND (p_role = 'admin' OR (p_role = 'teacher' AND e.teacher_id = p_user_id))
  ORDER BY s.started_ts, s.id;
END$$

DELIMITER ;

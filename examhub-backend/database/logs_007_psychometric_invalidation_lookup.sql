-- Provide owner-scoped, minimal invalidation data to Analytics through an internal route.

USE examhub_logs;

DROP PROCEDURE IF EXISTS sp_violation_case_invalidated_students_for_owner;

DELIMITER $$

CREATE PROCEDURE sp_violation_case_invalidated_students_for_owner(
  IN p_exam_id CHAR(36), IN p_user_id CHAR(36), IN p_role VARCHAR(32)
)
BEGIN
  SELECT vc.student_id AS studentId
  FROM violation_cases vc
  JOIN examhub.exams e ON e.id = vc.exam_id
  WHERE vc.exam_id = p_exam_id AND vc.outcome = 'invalidated'
    AND (p_role = 'admin' OR (p_role = 'teacher' AND e.teacher_id = p_user_id))
  ORDER BY vc.student_id;
END$$

DELIMITER ;

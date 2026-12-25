-- Include stable student ids in owner-scoped historical extraction so Analytics can
-- query Integrity for reviewed invalidations without coupling directly to its schema.

USE examhub;

DROP PROCEDURE IF EXISTS sp_psychometric_exam_history_for_user;

DELIMITER $$

CREATE PROCEDURE sp_psychometric_exam_history_for_user(
  IN p_exam_id CHAR(36), IN p_role VARCHAR(32), IN p_user_id CHAR(36)
)
BEGIN
  SELECT e.id, e.title, e.teacher_id AS teacherId, c.subject, e.questions_json AS questions
  FROM exams e
  JOIN classes c ON c.id = e.class_id
  WHERE e.id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id);

  SELECT s.id, s.exam_id AS examId, s.student_id AS studentId, s.status, s.answers_json AS answers
  FROM submissions s
  JOIN exams e ON e.id = s.exam_id
  WHERE e.id = p_exam_id AND (p_role = 'admin' OR e.teacher_id = p_user_id)
    AND s.status IN ('submitted', 'graded')
  ORDER BY s.submitted_at, s.id;
END$$

DELIMITER ;

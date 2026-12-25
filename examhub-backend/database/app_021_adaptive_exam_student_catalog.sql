-- Student-scoped adaptive exam discovery returns metadata only; questions remain session-authoritative.

USE examhub;

DROP PROCEDURE IF EXISTS sp_adaptive_exams_get_for_student;

DELIMITER $$

CREATE PROCEDURE sp_adaptive_exams_get_for_student(IN p_student_id CHAR(36))
BEGIN
  SELECT e.id, e.title, e.description, e.class_id AS classId,
    c.name AS className, c.subject,
    e.duration_minutes AS durationMinutes, e.total_marks AS totalMarks,
    e.passing_marks AS passingMarks,
    DATE_FORMAT(e.start_date, '%Y-%m-%dT%H:%i:%s') AS startDate,
    DATE_FORMAT(e.end_date, '%Y-%m-%dT%H:%i:%s') AS endDate,
    DATE_FORMAT(COALESCE(a.alternate_start_at, e.start_date), '%Y-%m-%dT%H:%i:%s') AS effectiveStartDate,
    DATE_FORMAT(COALESCE(a.alternate_end_at, e.end_date), '%Y-%m-%dT%H:%i:%s') AS effectiveEndDate,
    COALESCE(a.extra_time_minutes, 0) AS extraTimeMinutes,
    s.id AS sessionId, s.state AS sessionState
  FROM exams e
  JOIN classes c ON c.id = e.class_id
  JOIN class_students cs ON cs.class_id = e.class_id AND cs.student_id = p_student_id
  JOIN adaptive_exam_configurations cfg ON cfg.exam_id = e.id AND cfg.status = 'published'
  LEFT JOIN student_exam_accommodations a ON a.exam_id = e.id AND a.student_id = p_student_id
  LEFT JOIN adaptive_exam_sessions s ON s.exam_id = e.id AND s.student_id = p_student_id
  WHERE e.status = 'published'
  ORDER BY e.start_date, e.id;
END$$

DELIMITER ;

# Logical Database Ownership Matrix

> **Intentional Trade-Off:** ExamHub retains the shared MySQL/MariaDB physical databases (`examhub` and `examhub_logs`, or single-database hosted mode) and existing stored routines. Physical schema splitting is intentionally out of scope for this refactor (see ADR-002).

## Table Ownership

| Table | Schema | Logical Owner | Read Access By Other Services | Write Access Rule |
| --- | --- | --- | --- | --- |
| `users` | `examhub` | **Identity & Access** | Analytics (via `sp_data_for_user`, `sp_data_summary_for_user`), Integrity (via `sp_admin_violation_dashboard`) | Identity only |
| `sessions` | `examhub` | **Identity & Access** | None (other services call `/internal/auth/introspect` or read-only fallback) | Identity only |
| `classes` | `examhub` | **Assessment Management** | Analytics (via `sp_data_for_user`, `sp_reports_*`), Integrity (via `sp_admin_violation_dashboard`) | Assessment only |
| `class_students` | `examhub` | **Assessment Management** | Analytics (via `sp_data_for_user`) | Assessment only |
| `exams` | `examhub` | **Assessment Management** | Analytics (via `sp_admin_get_exams_overview`, `sp_reports_*`, `sp_data_*`), Integrity (via `sp_admin_violation_dashboard`) | Assessment only |
| `student_exam_accommodations` | `examhub` | **Assessment Management** | None | Assessment only |
| `submissions` | `examhub` | **Assessment Management** | Analytics (via `sp_admin_get_results_overview`, `sp_reports_*`, `sp_data_*`) | Assessment only |
| `submission_question_metrics` | `examhub` | **Assessment Management** | Analytics (via `sp_submission_question_metrics_get_for_user`) | Assessment only |
| `psychometric_constructs`, `psychometric_calibration_runs`, `psychometric_item_calibrations` | `examhub` | **Analytics & Reporting** | Assessment (approved calibration data for CAT sessions) | Analytics only |
| `psychometric_item_review_events`, `psychometric_calibration_lifecycle_events` | `examhub` | **Analytics & Reporting** | None | Analytics only; append-only teacher/admin review and activation history |
| `adaptive_exam_configurations` | `examhub` | **Assessment Management** | Analytics (owner-scoped result reporting) | Assessment only; publication pins question content |
| `adaptive_exam_sessions`, `adaptive_session_responses` | `examhub` | **Assessment Management** | Analytics (de-identified result projection) | Assessment only; each session retains its published question snapshot |
| `adaptive_exam_results` | `examhub` | **Assessment Management** | Analytics (owner-scoped de-identified reporting) | Assessment only; result release timestamps and teacher approval actor are persisted with the final result |
| `adaptive_item_exposure`, `adaptive_item_exposure_reservations`, `adaptive_session_eligible_items` | `examhub` | **Assessment Management** | None | Assessment only; transactional reservations enforce exposure limits |
| `request_logs` | `examhub_logs` | **Integrity & Audit** | None | Integrity only |
| `audit_logs` | `examhub_logs` | **Integrity & Audit** | None | Integrity only |
| `exam_violations` | `examhub_logs` | **Integrity & Audit** | None | Integrity only |
| `violation_cases` | `examhub_logs` | **Integrity & Audit** | None | Integrity only |

## Stored Procedure Ownership

| Service | Owned Stored Routines | Legacy Cross-Domain Dependencies |
| --- | --- | --- |
| **Identity & Access** | `sp_auth_register`, `sp_auth_get_user_by_email`, `sp_auth_get_user_by_id`, `sp_auth_get_user_by_session`, `sp_session_create`, `sp_session_revoke`, `sp_users_get_all`, `sp_users_create`, `sp_users_update_admin`, `sp_users_update_profile`, `sp_users_delete`, `sp_seed_core_accounts`, `sp_encryption_get_legacy_users`, `sp_encryption_repair_user` | `sp_data_reset` (admin reseed clears demo/assessment tables via legacy routine) |
| **Assessment Management** | `sp_classes_get_all`, `sp_classes_get_by_id`, `sp_classes_get_by_code`, `sp_classes_create`, `sp_classes_update`, `sp_classes_delete`, `sp_classes_enroll_student`, `sp_classes_remove_student`, `sp_exams_get_for_user`, `sp_exams_get_by_id_for_user`, `sp_exams_get_by_id`, `sp_exams_create`, `sp_exams_update`, `sp_exams_delete`, `sp_student_exam_accommodations_*` (5 routines), `sp_results_start_attempt`, `sp_results_submit`, `sp_results_submit_started_attempt`, `sp_results_update_status`, `sp_results_get_by_student_for_user`, `sp_results_get_by_id_for_user`, `sp_results_get_by_exam_and_student`, `sp_results_get_attempt_counts_for_student`, `sp_results_grade_update`, `sp_submission_question_metrics_delete_by_submission`, `sp_submission_question_metrics_upsert`, `sp_adaptive_*`, `sp_encryption_get_legacy_submissions`, `sp_encryption_repair_submission` | None (student check uses Identity `/internal/users/{id}` with routine fallback) |
| **Analytics & Reporting** | `sp_admin_get_exams_overview`, `sp_admin_get_results_overview`, `sp_reports_exam_performance`, `sp_reports_pass_fail`, `sp_data_for_user`, `sp_data_summary_for_user`, `sp_submission_question_metrics_get_for_user`, `sp_psychometric_*` (owner-scoped construct, CTT, adaptive-result, calibration, item-review, activation, and rollback routines) | Read-only SQL joins inside existing stored procedures across `users`, `classes`, `exams`, `submissions`; assessment consumes only the active eligible calibration snapshot |
| **Integrity & Audit** | `sp_log_request_create`, `sp_log_audit_create`, `sp_log_retention_purge`, `sp_violation_create`, `sp_violation_list_by_exam`, `sp_violation_case_upsert`, `sp_violation_case_get_by_exam`, `sp_violation_case_get_by_exam_student`, `sp_admin_log_activity_read`, `sp_admin_violation_dashboard` | `sp_admin_violation_dashboard` joins `examhub_logs` with `examhub.users`, `examhub.exams`, `examhub.classes` |

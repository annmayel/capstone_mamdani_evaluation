# E4 schema contract inventory (source review; not verified against a database)

This inventory records repository definitions, not the schema of any running database. `A` means Chairperson authoring, preview and release; `S` means student result; `P` means student PDF. The E4 field definitions below are from `sql/migrations/026_e4_consolidated_verdict.sql`, with 027 and 028 called out separately. Columns sharing a row have identical definition and workflow use unless noted. `—` in the default column means the DDL has no explicit default; nullable columns without an explicit default have an effective NULL default, but metadata representation varies by server. This document does not authorize migrations.

| Table | Column(s) | SQL type | Null | Default | Workflow / source |
|---|---|---|---|---|---|
| e4_consolidated_verdicts | id | INT UNSIGNED AUTO_INCREMENT | no | — | A,S,P; 026 and `dean/e4_verdict.php`, `students/e4_result.php`, `students/download_e4_record.php` |
| e4_consolidated_verdicts | project_id, final_submission_id | INT | no | — | A,S,P; 026; editor and student joins |
| e4_consolidated_verdicts | chairperson_id | INT | no | — | A; 026; editor write |
| e4_consolidated_verdicts | calculated_score, final_score | DECIMAL(6,2) | no | — | A,S,P; 026; editor, preview and student projections |
| e4_consolidated_verdicts | verdict_label | VARCHAR(100) | no | — | A,S,P; 026; editor and student projections |
| e4_consolidated_verdicts | venue | VARCHAR(255) | yes | — | A,P; 026; editor and download |
| e4_consolidated_verdicts | actual_start_at, actual_end_at | DATETIME | yes | — | A,P; 026; editor and download |
| e4_consolidated_verdicts | hearing_record, private_deliberation_record | TEXT | yes | — | A only; 026; editor and preview; private |
| e4_consolidated_verdicts | student_hearing_record | TEXT | yes | — | A,S,P; 026; explicit student summary |
| e4_consolidated_verdicts | signature_name, signature_title | VARCHAR(200) | yes | — | A only; 026; typed identification, not signature verification; excluded from student result and PDF projection |
| e4_consolidated_verdicts | status | ENUM('draft','released') | no | 'draft' | A,S,P; 026; state and ownership filters |
| e4_consolidated_verdicts | released_at | DATETIME | yes | — | A,S,P; 026; release and student views |
| e4_consolidated_verdicts | has_departure | TINYINT(1) | no | 0 | A insert omits column; 026 |
| e4_consolidated_verdicts | created_at | DATETIME | no | CURRENT_TIMESTAMP | A insert omits column; 026 |
| e4_consolidated_verdicts | updated_at | DATETIME | no | CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP | A insert/update omit column; 026 |
| e4_consolidated_verdicts | individual_examination_record, examination_questions, evidence_references, revision_routing_record, acknowledgement_record | TEXT | yes | — | A only; 028; editor and preview; private |
| e4_gate_checks | id, e4_verdict_id | INT UNSIGNED | no | — | A,S,P; 026; id auto-increments; selects and student ordering |
| e4_gate_checks | item_key | VARCHAR(32) | no | — | A,S,P; 026; gate identity |
| e4_gate_checks | is_confirmed | TINYINT(1) | no | 0 | A,S,P; 026; gate confirmation |
| e4_gate_checks | evidence | TEXT | yes | — | A only; 026; private evidence |
| e4_gate_checks | student_evidence | TEXT | yes | — | A,S,P; 026; explicitly shared evidence |
| e4_gate_checks | student_visible | TINYINT(1) | no | 0 | A,S,P; 026; sharing filter |
| e4_gate_checks | created_at | DATETIME | no | CURRENT_TIMESTAMP | A upsert omits column; 026 |
| e4_gate_checks | updated_at | DATETIME | no | CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP | A upsert omits column; 026 |
| e4_panel_score_snapshots | id, e4_verdict_id, e3_evaluation_id | INT UNSIGNED | no | — | A; 026; id auto-increments; release snapshot |
| e4_panel_score_snapshots | evaluator_id | INT | no | — | A; 026; snapshot identity |
| e4_panel_score_snapshots | evaluator_name | VARCHAR(200) | no | — | A; 026; snapshot display |
| e4_panel_score_snapshots | panel_role | VARCHAR(64) | no | — | A; 026; snapshot display |
| e4_panel_score_snapshots | score | DECIMAL(6,2) | no | — | A; 026; snapshot average validation |
| e4_panel_score_snapshots | verdict_label | VARCHAR(100) | no | — | A; 026; snapshot display |
| e4_panel_score_snapshots | submitted_at | DATETIME | yes | — | A; 026; snapshot |
| e4_panel_score_snapshots | created_at | DATETIME | no | CURRENT_TIMESTAMP | A insert omits column; 026 |
| e4_revisions | id, e4_verdict_id | INT UNSIGNED | no | — | A,S,P; 026; id auto-increments; row ownership and ordering |
| e4_revisions | item_code | VARCHAR(32) | no | — | A,S,P; 026; revision reference |
| e4_revisions | description | TEXT | no | — | A,S,P; 026; revision content |
| e4_revisions | due_date | DATE | yes | — | A,S,P; 026; revision deadline |
| e4_revisions | student_visible | TINYINT(1) | no | 1 | A,S,P; 026; sharing filter |
| e4_revisions | revision_type | ENUM('required','optional') | no | 'required' | A required; P optional detection; 027 |
| e4_revisions | created_at | DATETIME | no | CURRENT_TIMESTAMP | A insert omits column; 026 |
| e4_audit_log | id | BIGINT UNSIGNED AUTO_INCREMENT | no | — | A insert omits column; 026 |
| e4_audit_log | e4_verdict_id | INT UNSIGNED | no | — | A; 026; release/draft audit insert |
| e4_audit_log | actor_id | INT | no | — | A; 026; audit insert |
| e4_audit_log | action | VARCHAR(64) | no | — | A; 026; audit insert |
| e4_audit_log | details | TEXT | yes | — | A; 026; audit insert |
| e4_audit_log | created_at | DATETIME | no | CURRENT_TIMESTAMP | A insert omits column; 026 |

## Supporting query fields

The following are needed by the route and helper queries; definitions below are from `sql/capstone_fuzzy_eval_railway_schema.sql` unless a migration is named. That file is a repository schema definition, not evidence about a live server.

| Table | Column(s) | SQL type | Null | Default | Workflow / source |
|---|---|---|---|---|---|
| users | id | INT | no | — | A,S,P; editor joins, `php/student_auth.php` |
| users | full_name | VARCHAR(200) | no | — | A; E3 panel and project lookup |
| users | role | ENUM('dean','evaluator','student','adviser') | no | — | A,S,P; panel and student auth |
| users | student_approved_at | DATETIME | yes | NULL | S,P; migration 016 and student auth |
| projects | id | INT | no | — | A,S,P; project lookup |
| projects | title | VARCHAR(255) | no | — | A,S,P; project display |
| projects | student_id | INT | yes | NULL | A,S,P; notification and student ownership |
| student_submissions | id | INT | no | — | A,S,P; submission association |
| student_submissions | project_id | INT | yes | NULL | A,S,P; submission association |
| student_submissions | original_filename | VARCHAR(255) | no | — | A,P; preview and PDF |
| student_submissions | stage | ENUM('proposal','final') | no | 'proposal' | A; 019; latest final submission |
| final_defense_evaluator_assignments | id | INT UNSIGNED AUTO_INCREMENT | no | — | A; 024; assignment identity |
| final_defense_evaluator_assignments | project_id, final_submission_id, evaluator_id | INT | no | — | A; 024; readiness join |
| e3_evaluations | id | INT UNSIGNED AUTO_INCREMENT | no | — | A; 017; snapshot reference |
| e3_evaluations | project_id, evaluator_id | INT | no | — | A; 017; readiness join |
| e3_evaluations | final_submission_id | INT | yes | NULL | A; 019; readiness join |
| e3_evaluations | status | ENUM('draft','submitted') | no | 'submitted' | A; 017; submitted filter |
| e3_evaluations | total_score | DECIMAL(6,2) | no | — | A; 017; panel average |
| e3_evaluations | submitted_at | DATETIME | yes | — | A; 017; snapshot |

## Keys and constraints

Migration 026 defines primary keys on `id` for all five E4 tables, plus unique keys on verdict `(project_id, final_submission_id)`, gate `(e4_verdict_id, item_key)`, revision `(e4_verdict_id, item_code)`, and snapshot `(e4_verdict_id, evaluator_id)`. The gate key is required for the editor's `ON DUPLICATE KEY UPDATE`; the remaining unique keys support the intended identity and snapshot integrity. The migrations also define ordinary lookup indexes; they are performance indexes, not uniqueness constraints. Migration 024 defines unique final assignment `(final_submission_id, evaluator_id)`; migration 019 defines unique E3 `(project_id, evaluator_id, final_submission_id)`. No foreign key is declared by migrations 026–028. Do not infer one.

The release notification helper also attempts `notifications` insertion and catches its own PDO failure. Its schema is defined by migrations 004 and 012; notification success is not currently a transactional release prerequisite. Defaults and automatic timestamp columns not selected by the route can still affect inserts and must be accounted for in a complete compatibility validator. Data types, defaults, key constraints, storage engine/transaction semantics, metadata visibility, and version-specific metadata formatting remain unverified against an actual server.

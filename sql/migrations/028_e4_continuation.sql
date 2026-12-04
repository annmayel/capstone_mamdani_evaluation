-- Apply after 026 and 027 in an explicitly verified test environment.
-- These are private Chairperson notes, not student-visible fields.
ALTER TABLE `e4_consolidated_verdicts`
 ADD COLUMN `individual_examination_record` TEXT NULL,
 ADD COLUMN `examination_questions` TEXT NULL,
 ADD COLUMN `evidence_references` TEXT NULL,
 ADD COLUMN `revision_routing_record` TEXT NULL,
 ADD COLUMN `acknowledgement_record` TEXT NULL;

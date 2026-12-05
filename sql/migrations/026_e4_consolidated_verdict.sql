-- CEIT-UR-E4 panel consolidated verdict. Additive and safe to apply once on an
-- isolated, verified capstone_fuzzy_eval database after migrations 019 and 024.
CREATE TABLE IF NOT EXISTS `e4_consolidated_verdicts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT NOT NULL,
  `final_submission_id` INT NOT NULL,
  `chairperson_id` INT NOT NULL,
  `calculated_score` DECIMAL(6,2) NOT NULL,
  `final_score` DECIMAL(6,2) NOT NULL,
  `verdict_label` VARCHAR(100) NOT NULL,
  `has_departure` TINYINT(1) NOT NULL DEFAULT 0,
  `departure_reason` TEXT NULL,
  `departure_authority` TEXT NULL,
  `venue` VARCHAR(255) NULL,
  `actual_start_at` DATETIME NULL,
  `actual_end_at` DATETIME NULL,
  `hearing_record` TEXT NULL,
  `student_hearing_record` TEXT NULL,
  `private_deliberation_record` TEXT NULL,
  `signature_name` VARCHAR(200) NULL,
  `signature_title` VARCHAR(200) NULL,
  `status` ENUM('draft','released') NOT NULL DEFAULT 'draft',
  `released_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_e4_project_submission` (`project_id`,`final_submission_id`),
  KEY `idx_e4_student_release` (`project_id`,`status`,`released_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `e4_gate_checks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `e4_verdict_id` INT UNSIGNED NOT NULL,
  `item_key` VARCHAR(32) NOT NULL,
  `is_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
  `evidence` TEXT NULL,
  `student_evidence` TEXT NULL,
  `student_visible` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_e4_gate_item` (`e4_verdict_id`,`item_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `e4_panel_score_snapshots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `e4_verdict_id` INT UNSIGNED NOT NULL,
  `e3_evaluation_id` INT UNSIGNED NOT NULL,
  `evaluator_id` INT NOT NULL,
  `evaluator_name` VARCHAR(200) NOT NULL,
  `panel_role` VARCHAR(64) NOT NULL,
  `score` DECIMAL(6,2) NOT NULL,
  `verdict_label` VARCHAR(100) NOT NULL,
  `submitted_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), UNIQUE KEY `uniq_e4_snapshot_evaluator` (`e4_verdict_id`,`evaluator_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `e4_revisions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `e4_verdict_id` INT UNSIGNED NOT NULL,
  `item_code` VARCHAR(32) NOT NULL,
  `description` TEXT NOT NULL,
  `due_date` DATE NULL,
  `student_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_e4_revision_code` (`e4_verdict_id`,`item_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `e4_audit_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `e4_verdict_id` INT UNSIGNED NOT NULL,
  `actor_id` INT NOT NULL,
  `action` VARCHAR(64) NOT NULL,
  `details` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), KEY `idx_e4_audit` (`e4_verdict_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

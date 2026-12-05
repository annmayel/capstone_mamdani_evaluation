CREATE TABLE IF NOT EXISTS `final_hearing_chairperson_appointments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT NOT NULL,
  `final_submission_id` INT NOT NULL,
  `chairperson_id` INT NOT NULL,
  `appointed_by` INT NOT NULL,
  `status` ENUM('active','revoked') NOT NULL DEFAULT 'active',
  `appointed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_chairperson_submission` (`project_id`,`final_submission_id`,`chairperson_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chairperson_evaluations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT NOT NULL,
  `final_submission_id` INT NOT NULL,
  `chairperson_id` INT NOT NULL,
  `appointment_id` INT UNSIGNED NOT NULL,
  `fr1_1` DECIMAL(5,2) NULL,
  `fr1_2` DECIMAL(5,2) NULL,
  `fr1_3` DECIMAL(5,2) NULL,
  `fr1_4` DECIMAL(5,2) NULL,
  `arc2_1` DECIMAL(5,2) NULL,
  `arc2_2` DECIMAL(5,2) NULL,
  `arc2_3` DECIMAL(5,2) NULL,
  `dp3_1` DECIMAL(5,2) NULL,
  `dp3_2` DECIMAL(5,2) NULL,
  `pmd4_1` DECIMAL(5,2) NULL,
  `pmd4_2` DECIMAL(5,2) NULL,
  `pmd4_3` DECIMAL(5,2) NULL,
  `total_score` DECIMAL(6,2) NOT NULL,
  `remarks` TEXT NULL,
  `revisions` TEXT NULL,
  `suggestions` TEXT NULL,
  `recommendations` TEXT NULL,
  `status` ENUM('draft','submitted') NOT NULL DEFAULT 'draft',
  `submitted_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id'),
  UNIQUE KEY `uniq_chairperson_evaluation_submission` (`project_id`,`final_submission_id`,`chairperson_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chairperson_evaluation_comments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `evaluation_id` INT UNSIGNED NOT NULL,
  `chairperson_id` INT NOT NULL,
  `item_code` VARCHAR(16) NOT NULL,
  `comment` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_chairperson_evaluation_comment` (`evaluation_id`,`chairperson_id`,`item_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chairperson_assignment_audit` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT NOT NULL,
  `final_submission_id` INT NOT NULL,
  `chairperson_id` INT NOT NULL,
  `actor_id` INT NOT NULL,
  `action` ENUM('appointed','reassigned','revoked') NOT NULL,
  `details` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE `e3_evaluations`
SET `total_score` = 0.00
WHERE `total_score` IS NULL;

ALTER TABLE `e3_evaluations`
MODIFY COLUMN `total_score` DECIMAL(6,2) NOT NULL DEFAULT 0.00;

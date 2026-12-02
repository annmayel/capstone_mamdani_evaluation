-- Separate future criterion feedback from historical free-text revisions.
-- Apply only after the E3 evaluation and final-submission assignment migrations.
CREATE TABLE IF NOT EXISTS `e3_criterion_comments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `evaluation_id` INT UNSIGNED NOT NULL,
  `evaluator_id` INT NOT NULL,
  `item_code` VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `comment` LONGTEXT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_e3_comment_evaluation_code` (`evaluation_id`, `item_code`),
  KEY `idx_e3_comment_evaluator` (`evaluator_id`, `evaluation_id`),
  CONSTRAINT `fk_e3_comment_evaluation` FOREIGN KEY (`evaluation_id`) REFERENCES `e3_evaluations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

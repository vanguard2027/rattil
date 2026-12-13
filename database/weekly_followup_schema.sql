-- Weekly follow-up & evaluation schema for Rattil (InfinityFree / MariaDB).
-- Equivalent to Laravel migration 2026_12_11_000001_create_weekly_followup_tables.
-- Import this file ONCE via phpMyAdmin > Import (run it only once:
-- the ALTER statements assume the columns do not exist yet).

SET NAMES utf8mb4;

ALTER TABLE `students`
  ADD COLUMN `weekly_minimum_pages` SMALLINT UNSIGNED NULL
  COMMENT 'Teacher-set minimum new pages per week; null = not configured yet';

ALTER TABLE `memorization_records`
  ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'approved'
  COMMENT 'approved = counts toward weekly progress; existing rows take the default';

CREATE INDEX `memorization_records_status_index` ON `memorization_records` (`status`);

CREATE TABLE IF NOT EXISTS `quran_pages` (
  `page_number` SMALLINT UNSIGNED NOT NULL,
  `juz_number` TINYINT UNSIGNED NULL,
  `start_surah_number` SMALLINT UNSIGNED NOT NULL,
  `start_surah` VARCHAR(100) NOT NULL,
  `start_ayah` SMALLINT UNSIGNED NOT NULL,
  `end_surah_number` SMALLINT UNSIGNED NOT NULL,
  `end_surah` VARCHAR(100) NOT NULL,
  `end_ayah` SMALLINT UNSIGNED NOT NULL,
  `path_order` INT UNSIGNED NULL COMMENT 'First path index (0-based, An-Nas:1 = 0) reached by this page in the reverse memorization path.',
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`page_number`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_weekly_reports` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` BIGINT UNSIGNED NOT NULL,
  `teacher_id` BIGINT UNSIGNED NULL,
  `circle_id` BIGINT UNSIGNED NULL,
  `week_start` DATE NOT NULL,
  `week_end` DATE NOT NULL,
  `minimum_pages` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `start_surah_number` SMALLINT UNSIGNED NULL,
  `start_surah` VARCHAR(100) NULL,
  `start_ayah` SMALLINT UNSIGNED NULL,
  `start_page` SMALLINT UNSIGNED NULL,
  `start_juz` TINYINT UNSIGNED NULL,
  `target_surah_number` SMALLINT UNSIGNED NULL,
  `target_surah` VARCHAR(100) NULL,
  `target_ayah` SMALLINT UNSIGNED NULL,
  `target_page` SMALLINT UNSIGNED NULL,
  `target_juz` TINYINT UNSIGNED NULL,
  `target_page_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `completed_pages` JSON NULL,
  `completed_page_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `new_ayahs_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `progress_percent` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `remaining_pages` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `week_result` VARCHAR(30) NOT NULL DEFAULT 'below_minimum',
  `attendance_present_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `attendance_absent_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `commitment_evaluation` VARCHAR(30) NOT NULL DEFAULT 'no_sessions',
  `teacher_notes` TEXT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'in_progress',
  `approved_by` BIGINT UNSIGNED NULL,
  `approved_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_weekly_reports_student_id_week_start_unique` (`student_id`, `week_start`),
  KEY `student_weekly_reports_week_start_status_index` (`week_start`, `status`),
  KEY `student_weekly_reports_week_result_index` (`week_result`),
  KEY `student_weekly_reports_status_index` (`status`),
  CONSTRAINT `student_weekly_reports_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `student_weekly_reports_teacher_id_foreign` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `student_weekly_reports_circle_id_foreign` FOREIGN KEY (`circle_id`) REFERENCES `circles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `student_weekly_reports_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

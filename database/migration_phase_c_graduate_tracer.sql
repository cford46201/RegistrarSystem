-- Phase C: Graduate Tracer table
-- Preserves existing users table; adds a dedicated tracer table with FK to users.
USE `ctu_registrar_system`;

CREATE TABLE IF NOT EXISTS `graduate_tracer` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `graduation_year` int(4) DEFAULT NULL,
  `employment_status` enum('Employed','Self-employed','Unemployed','Further Studies','Not Currently Seeking Employment','Unknown') NOT NULL DEFAULT 'Unknown',
  `employer_name` varchar(150) DEFAULT NULL,
  `job_position` varchar(100) DEFAULT NULL,
  `employment_sector` varchar(100) DEFAULT NULL,
  `date_employed` date DEFAULT NULL,
  `further_studies_status` varchar(100) DEFAULT NULL,
  `further_studies_institution` varchar(150) DEFAULT NULL,
  `contact_info` varchar(100) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user` (`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `graduate_tracer_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
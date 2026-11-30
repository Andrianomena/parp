-- Adminer 5.4.1 MySQL 8.4.7 dump

SET NAMES utf8;
SET time_zone = '+00:00';
SET foreign_key_checks = 0;

SET NAMES utf8mb4;


DROP TABLE IF EXISTS `department`;
CREATE TABLE `department` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `abbreviation` varchar(20) NOT NULL,
  `strategic` tinyint NOT NULL DEFAULT '0',
  `active` tinyint NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  `manager_id` int DEFAULT NULL,
  `secretary_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_CD1DE18A5E237E06` (`name`),
  UNIQUE KEY `UNIQ_CD1DE18ABCF3411D` (`abbreviation`),
  UNIQUE KEY `UNIQ_CD1DE18AA2A63DB2` (`secretary_id`),
  KEY `IDX_CD1DE18A783E3463` (`manager_id`),
  CONSTRAINT `FK_CD1DE18A783E3463` FOREIGN KEY (`manager_id`) REFERENCES `employee` (`id`),
  CONSTRAINT `FK_CD1DE18AA2A63DB2` FOREIGN KEY (`secretary_id`) REFERENCES `employee` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


DROP TABLE IF EXISTS `doctrine_migration_versions`;
CREATE TABLE `doctrine_migration_versions` (
  `version` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `executed_at` datetime DEFAULT NULL,
  `execution_time` int DEFAULT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;




DROP TABLE IF EXISTS `employee`;
CREATE TABLE `employee` (
  `code` varchar(40) NOT NULL,
  `qr` longblob,
  `serial_number` varchar(20) DEFAULT NULL,
  `badge_color` varchar(255) NOT NULL,
  `badge_status` varchar(255) NOT NULL,
  `position` varchar(100) DEFAULT NULL,
  `administration_entry_date` date DEFAULT NULL,
  `prm_entry_date` date DEFAULT NULL,
  `education_level` varchar(255) DEFAULT NULL,
  `marital_status` varchar(255) DEFAULT NULL,
  `emergency_contact` varchar(100) DEFAULT NULL,
  `spouse_employee` tinyint NOT NULL DEFAULT '0',
  `notes` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  `person_id` int NOT NULL,
  `department_id` int DEFAULT NULL,
  `supervisor_id` int DEFAULT NULL,
  `spouse_id` int DEFAULT NULL,
  `id` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_5D9F75A177153098` (`code`),
  UNIQUE KEY `UNIQ_5D9F75A1217BBB47` (`person_id`),
  UNIQUE KEY `UNIQ_5D9F75A1D948EE2` (`serial_number`),
  UNIQUE KEY `UNIQ_5D9F75A18EEC5B5C` (`spouse_id`),
  KEY `IDX_5D9F75A1AE80F5DF` (`department_id`),
  KEY `IDX_5D9F75A119E9AC5F` (`supervisor_id`),
  CONSTRAINT `FK_5D9F75A119E9AC5F` FOREIGN KEY (`supervisor_id`) REFERENCES `employee` (`id`),
  CONSTRAINT `FK_5D9F75A1217BBB47` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`),
  CONSTRAINT `FK_5D9F75A18EEC5B5C` FOREIGN KEY (`spouse_id`) REFERENCES `person` (`id`),
  CONSTRAINT `FK_5D9F75A1AE80F5DF` FOREIGN KEY (`department_id`) REFERENCES `department` (`id`),
  CONSTRAINT `FK_5D9F75A1BF396750` FOREIGN KEY (`id`) REFERENCES `user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


DROP TABLE IF EXISTS `employee_person`;
CREATE TABLE `employee_person` (
  `employee_id` int NOT NULL,
  `person_id` int NOT NULL,
  PRIMARY KEY (`employee_id`,`person_id`),
  KEY `IDX_1DED15E38C03F15C` (`employee_id`),
  KEY `IDX_1DED15E3217BBB47` (`person_id`),
  CONSTRAINT `FK_1DED15E3217BBB47` FOREIGN KEY (`person_id`) REFERENCES `person` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_1DED15E38C03F15C` FOREIGN KEY (`employee_id`) REFERENCES `employee` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;





DROP TABLE IF EXISTS `person`;
CREATE TABLE `person` (
  `id` int NOT NULL AUTO_INCREMENT,
  `last_name` varchar(60) NOT NULL,
  `first_name` varchar(60) DEFAULT NULL,
  `gender` varchar(255) DEFAULT NULL,
  `birth_date` date DEFAULT NULL,
  `birth_place` varchar(60) DEFAULT NULL,
  `identity_document_type` varchar(50) DEFAULT NULL,
  `identity_document_number` varchar(100) DEFAULT NULL,
  `identity_document_date` date DEFAULT NULL,
  `identity_document_place` varchar(100) DEFAULT NULL,
  `duplicate_identity_document_date` date DEFAULT NULL,
  `duplicate_identity_document_place` varchar(100) DEFAULT NULL,
  `identity_document_expiry_date` date DEFAULT NULL,
  `identity_document_issuing_authority` varchar(150) DEFAULT NULL,
  `email` varchar(140) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `address` varchar(200) DEFAULT NULL,
  `photo` longblob,
  `photo_type` varchar(20) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_34DCD176DC9EBDFB` (`identity_document_number`),
  UNIQUE KEY `UNIQ_34DCD176E7927C74` (`email`),
  UNIQUE KEY `UNIQ_34DCD176444F97DD` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;




DROP TABLE IF EXISTS `role`;
CREATE TABLE `role` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(60) NOT NULL,
  `name` varchar(60) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;





DROP TABLE IF EXISTS `user`;
CREATE TABLE `user` (
  `id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(180) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `status` varchar(255) NOT NULL,
  `discriminator` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_IDENTIFIER_EMAIL` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


DROP TABLE IF EXISTS `user_role`;
CREATE TABLE `user_role` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `role_id` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_2DE8C6A3A76ED395` (`user_id`),
  KEY `IDX_2DE8C6A3D60322AC` (`role_id`),
  CONSTRAINT `FK_2DE8C6A3A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`),
  CONSTRAINT `FK_2DE8C6A3D60322AC` FOREIGN KEY (`role_id`) REFERENCES `role` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- 2026-11-24 11:32:39 UTC

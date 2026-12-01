-- Migration: Phase A - Student Information & Academic Profiles
-- Purpose: Add non-breaking profile and academic columns to the users table
-- Preserves existing user accounts, passwords, full_name compatibility, and foreign keys.

USE `ctu_registrar_system`;

-- Add profile personal and academic columns if they do not already exist
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `first_name` VARCHAR(50) NULL AFTER `student_id`,
  ADD COLUMN IF NOT EXISTS `middle_name` VARCHAR(50) NULL AFTER `first_name`,
  ADD COLUMN IF NOT EXISTS `last_name` VARCHAR(50) NULL AFTER `middle_name`,
  ADD COLUMN IF NOT EXISTS `contact_number` VARCHAR(25) NULL AFTER `personal_gmail`,
  ADD COLUMN IF NOT EXISTS `department` VARCHAR(120) NULL AFTER `contact_number`,
  ADD COLUMN IF NOT EXISTS `program` VARCHAR(150) NULL AFTER `department`,
  ADD COLUMN IF NOT EXISTS `degree_level` ENUM('Undergraduate', 'Graduate') NULL DEFAULT 'Undergraduate' AFTER `program`,
  ADD COLUMN IF NOT EXISTS `year_level` VARCHAR(50) NULL AFTER `degree_level`,
  ADD COLUMN IF NOT EXISTS `avatar` VARCHAR(255) NULL AFTER `year_level`;

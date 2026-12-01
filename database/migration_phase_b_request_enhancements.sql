-- Migration: Phase B - Document Request Enhancements (Student Request Cancellation)
-- Purpose: Adds cancellation tracking columns to document_requests while strictly
--          preserving the existing 6-value status ENUM and all historical records.

USE `ctu_registrar_system`;

ALTER TABLE `document_requests`
  ADD COLUMN IF NOT EXISTS `is_cancelled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN IF NOT EXISTS `cancelled_at` DATETIME NULL AFTER `is_cancelled`,
  ADD COLUMN IF NOT EXISTS `cancel_reason` VARCHAR(255) NULL AFTER `cancelled_at`;

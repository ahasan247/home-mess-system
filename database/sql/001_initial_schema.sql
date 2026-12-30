-- Home Mess System / initial database schema v1.0
-- For a NEW EMPTY MySQL 8+/compatible MariaDB database only.
-- Select the target database before importing. No destructive statements.
-- No user accounts, password hashes or financial transactions are included.
-- Laravel 13, DB facade, no migrations.
SET NAMES utf8mb4;

-- account_ledger_entries
CREATE TABLE IF NOT EXISTS `account_ledger_entries` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `entry_date` date NOT NULL,
  `account_type` enum('meal','house','bazar_fund','development_fund') COLLATE utf8mb4_unicode_ci NOT NULL,
  `member_id` bigint UNSIGNED DEFAULT NULL,
  `entry_kind` enum('opening','bazar_credit','deposit_credit','meal_cost','house_charge','house_payment','fund_spend','fund_deposit','development_fee_collection','development_fund_expense','settlement_offset','settlement_cash','adjustment','reversal') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(16,2) NOT NULL COMMENT 'Signed amount; see sign rules above',
  `source_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_id` bigint UNSIGNED NOT NULL,
  `posting_key` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reversal_of_id` bigint UNSIGNED DEFAULT NULL,
  `remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ledger_posting_key` (`posting_key`),
  UNIQUE KEY `uq_ledger_reversal_once` (`reversal_of_id`),
  KEY `idx_ledger_member_account_date` (`member_id`,`account_type`,`entry_date`),
  KEY `idx_ledger_account_period` (`account_type`,`period_id`,`member_id`),
  KEY `idx_ledger_source` (`source_type`,`source_id`),
  KEY `fk_ledger_period` (`period_id`),
  KEY `fk_ledger_actor` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- audit_logs
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id` bigint UNSIGNED DEFAULT NULL,
  `action` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_type` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` bigint UNSIGNED DEFAULT NULL,
  `period_id` bigint UNSIGNED DEFAULT NULL,
  `old_data` json DEFAULT NULL,
  `new_data` json DEFAULT NULL,
  `reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`,`created_at`),
  KEY `idx_audit_actor` (`actor_id`,`created_at`),
  KEY `idx_audit_period` (`period_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- bazar_entries
CREATE TABLE IF NOT EXISTS `bazar_entries` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `bazar_date` date NOT NULL,
  `shopper_id` bigint UNSIGNED NOT NULL,
  `funding_source` enum('member','fund') COLLATE utf8mb4_unicode_ci NOT NULL,
  `payer_member_id` bigint UNSIGNED DEFAULT NULL,
  `amount` decimal(16,2) NOT NULL,
  `remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `revision` int UNSIGNED NOT NULL DEFAULT '1',
  `request_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Client-generated idempotency token',
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancel_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bazar_request` (`request_key`),
  KEY `idx_bazar_period_date_status` (`period_id`,`bazar_date`,`status`),
  KEY `idx_bazar_shopper_date` (`shopper_id`,`bazar_date`),
  KEY `idx_bazar_payer` (`payer_member_id`),
  KEY `fk_bazar_updated` (`updated_by`),
  KEY `fk_bazar_cancelled` (`cancelled_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- development_expenses
CREATE TABLE IF NOT EXISTS `development_expenses` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `expense_date` date NOT NULL,
  `amount` decimal(16,2) NOT NULL,
  `purpose` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('active','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `request_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancel_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dev_expense_request` (`request_key`),
  KEY `idx_dev_expense_period_date` (`period_id`,`expense_date`,`status`),
  KEY `fk_dev_expense_created` (`created_by`),
  KEY `fk_dev_expense_updated` (`updated_by`),
  KEY `fk_dev_expense_cancelled` (`cancelled_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- house_bills
CREATE TABLE IF NOT EXISTS `house_bills` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `status` enum('draft','posted') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `generated_by` bigint UNSIGNED NOT NULL,
  `posted_by` bigint UNSIGNED DEFAULT NULL,
  `posted_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_house_bill_period_member` (`period_id`,`member_id`),
  KEY `idx_house_bill_member` (`member_id`,`period_id`),
  KEY `fk_bill_generated` (`generated_by`),
  KEY `fk_bill_posted` (`posted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- house_bill_items
CREATE TABLE IF NOT EXISTS `house_bill_items` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `house_bill_id` bigint UNSIGNED DEFAULT NULL,
  `period_id` bigint UNSIGNED NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `charge_month` date NOT NULL COMMENT 'Original month for oldest-first allocation',
  `charge_type` enum('rent','gas','internet','electricity','bua','development_fee','other','opening_other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(16,2) NOT NULL,
  `is_opening_component` tinyint(1) NOT NULL DEFAULT '0',
  `remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_house_item_member_period_type` (`member_id`,`charge_month`,`charge_type`,`is_opening_component`),
  KEY `idx_house_item_fifo` (`member_id`,`charge_type`,`charge_month`),
  KEY `idx_house_item_bill` (`house_bill_id`),
  KEY `fk_house_item_period` (`period_id`),
  KEY `fk_house_item_actor` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- house_charge_defaults
CREATE TABLE IF NOT EXISTS `house_charge_defaults` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` bigint UNSIGNED NOT NULL,
  `charge_type` enum('rent','gas','internet','electricity','bua','development_fee','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `default_amount` decimal(16,2) NOT NULL DEFAULT '0.00',
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_house_default_member_type` (`member_id`,`charge_type`),
  KEY `fk_house_default_updated` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- house_payments
CREATE TABLE IF NOT EXISTS `house_payments` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(16,2) NOT NULL,
  `payment_method` enum('cash','bank','mobile_banking','other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'cash',
  `receipt_number` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `request_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('posted','voided') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'posted',
  `received_by` bigint UNSIGNED NOT NULL,
  `voided_by` bigint UNSIGNED DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  `void_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_house_payment_receipt` (`receipt_number`),
  UNIQUE KEY `uq_house_payment_request` (`request_key`),
  KEY `idx_house_payment_member_date` (`member_id`,`payment_date`),
  KEY `idx_house_payment_period` (`period_id`,`status`),
  KEY `fk_house_payment_received` (`received_by`),
  KEY `fk_house_payment_voided` (`voided_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- house_payment_allocations
CREATE TABLE IF NOT EXISTS `house_payment_allocations` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `house_payment_id` bigint UNSIGNED NOT NULL,
  `house_bill_item_id` bigint UNSIGNED NOT NULL,
  `amount` decimal(16,2) NOT NULL,
  `allocation_key` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `allocated_by` bigint UNSIGNED NOT NULL,
  `allocated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reversed_by` bigint UNSIGNED DEFAULT NULL,
  `reversed_at` datetime DEFAULT NULL,
  `reversal_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_house_allocation_key` (`allocation_key`),
  KEY `idx_house_allocation_payment` (`house_payment_id`,`reversed_at`),
  KEY `idx_house_allocation_item` (`house_bill_item_id`,`reversed_at`),
  KEY `fk_allocation_actor` (`allocated_by`),
  KEY `fk_allocation_reverser` (`reversed_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- manual_deposits
CREATE TABLE IF NOT EXISTS `manual_deposits` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `deposit_date` date NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `deposit_type` enum('member_advance','common_fund') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(16,2) NOT NULL,
  `remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `revision` int UNSIGNED NOT NULL DEFAULT '1',
  `request_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancel_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_manual_deposit_request` (`request_key`),
  KEY `idx_deposit_member_date` (`member_id`,`deposit_date`),
  KEY `idx_deposit_period_date` (`period_id`,`deposit_date`,`status`),
  KEY `fk_deposit_created` (`created_by`),
  KEY `fk_deposit_updated` (`updated_by`),
  KEY `fk_deposit_cancelled` (`cancelled_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- meal_attendance
CREATE TABLE IF NOT EXISTS `meal_attendance` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `meal_session_id` bigint UNSIGNED NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `own_meal` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `guest_count` smallint UNSIGNED NOT NULL DEFAULT '0',
  `weighted_units` decimal(18,6) NOT NULL DEFAULT '0.000000',
  `entered_by` bigint UNSIGNED NOT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_session_member` (`meal_session_id`,`member_id`),
  KEY `idx_attendance_member_session` (`member_id`,`meal_session_id`),
  KEY `fk_attendance_entered` (`entered_by`),
  KEY `fk_attendance_updated` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- meal_sessions
CREATE TABLE IF NOT EXISTS `meal_sessions` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `meal_date` date NOT NULL,
  `meal_type` enum('lunch','dinner') COLLATE utf8mb4_unicode_ci NOT NULL,
  `menu_item_id` bigint UNSIGNED NOT NULL,
  `applied_weight` decimal(10,4) NOT NULL,
  `set_by` bigint UNSIGNED NOT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_meal_date_type` (`meal_date`,`meal_type`),
  KEY `idx_meal_session_period` (`period_id`,`meal_date`),
  KEY `fk_meal_session_menu` (`menu_item_id`),
  KEY `fk_meal_session_set_by` (`set_by`),
  KEY `fk_meal_session_updated_by` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- member_exit_settlements
CREATE TABLE IF NOT EXISTS `member_exit_settlements` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` bigint UNSIGNED NOT NULL,
  `settlement_date` date NOT NULL,
  `meal_balance_before` decimal(16,2) NOT NULL,
  `house_due_before` decimal(16,2) NOT NULL,
  `offset_signed` decimal(16,2) NOT NULL DEFAULT '0.00',
  `cash_direction` enum('refund_to_member','received_from_member','none') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'none',
  `cash_amount` decimal(16,2) NOT NULL DEFAULT '0.00',
  `status` enum('pending','confirmed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `receipt_number` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `confirmed_by` bigint UNSIGNED DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exit_receipt` (`receipt_number`),
  KEY `idx_exit_member_date` (`member_id`,`settlement_date`),
  KEY `fk_exit_created` (`created_by`),
  KEY `fk_exit_confirmed` (`confirmed_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- menu_items
CREATE TABLE IF NOT EXISTS `menu_items` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `weight` decimal(10,4) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_menu_code` (`code`),
  UNIQUE KEY `uq_menu_name` (`name`),
  KEY `fk_menu_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- monthly_meal_summaries
CREATE TABLE IF NOT EXISTS `monthly_meal_summaries` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `bazar_expense` decimal(16,2) NOT NULL DEFAULT '0.00',
  `total_weighted_units` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `precise_meal_rate` decimal(28,12) DEFAULT NULL,
  `allocated_total_cost` decimal(16,2) NOT NULL DEFAULT '0.00',
  `rounding_difference` decimal(16,2) NOT NULL DEFAULT '0.00',
  `calculated_at` datetime DEFAULT NULL,
  `calculated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_monthly_meal_summary` (`period_id`),
  KEY `fk_month_meal_actor` (`calculated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- monthly_member_summaries
CREATE TABLE IF NOT EXISTS `monthly_member_summaries` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `meal_units` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `meal_opening` decimal(16,2) NOT NULL DEFAULT '0.00',
  `meal_credits` decimal(16,2) NOT NULL DEFAULT '0.00',
  `meal_cost` decimal(16,2) NOT NULL DEFAULT '0.00',
  `meal_closing` decimal(16,2) NOT NULL DEFAULT '0.00',
  `house_opening_due` decimal(16,2) NOT NULL DEFAULT '0.00',
  `house_charges` decimal(16,2) NOT NULL DEFAULT '0.00',
  `house_payments` decimal(16,2) NOT NULL DEFAULT '0.00',
  `house_closing_due` decimal(16,2) NOT NULL DEFAULT '0.00',
  `calculated_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_month_member_summary` (`period_id`,`member_id`),
  KEY `idx_month_member_lookup` (`member_id`,`period_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- monthly_periods
CREATE TABLE IF NOT EXISTS `monthly_periods` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_month` date NOT NULL COMMENT 'Always YYYY-MM-01',
  `status` enum('open','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `opening_approved_by` bigint UNSIGNED DEFAULT NULL,
  `opening_approved_at` datetime DEFAULT NULL,
  `closed_by` bigint UNSIGNED DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `reopened_by` bigint UNSIGNED DEFAULT NULL,
  `reopened_at` datetime DEFAULT NULL,
  `reopen_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reopen_count` int UNSIGNED NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_period_month` (`period_month`),
  KEY `fk_period_opening_admin` (`opening_approved_by`),
  KEY `fk_period_closed_by` (`closed_by`),
  KEY `fk_period_reopened_by` (`reopened_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- opening_fund_balances
CREATE TABLE IF NOT EXISTS `opening_fund_balances` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `fund_type` enum('bazar_fund','development_fund') COLLATE utf8mb4_unicode_ci NOT NULL,
  `opening_amount` decimal(16,2) NOT NULL DEFAULT '0.00',
  `evidence_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entered_by` bigint UNSIGNED NOT NULL,
  `verified_by` bigint UNSIGNED DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fund_opening` (`period_id`,`fund_type`),
  KEY `fk_open_fund_entered` (`entered_by`),
  KEY `fk_open_fund_verified` (`verified_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- opening_member_balances
CREATE TABLE IF NOT EXISTS `opening_member_balances` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_id` bigint UNSIGNED NOT NULL,
  `member_id` bigint UNSIGNED NOT NULL,
  `meal_balance` decimal(16,2) NOT NULL DEFAULT '0.00',
  `house_due` decimal(16,2) NOT NULL DEFAULT '0.00',
  `evidence_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entered_by` bigint UNSIGNED NOT NULL,
  `verified_by` bigint UNSIGNED DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_member_opening` (`period_id`,`member_id`),
  KEY `fk_open_member_member` (`member_id`),
  KEY `fk_open_member_entered` (`entered_by`),
  KEY `fk_open_member_verified` (`verified_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- users
CREATE TABLE IF NOT EXISTS `users` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('admin','member') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'member',
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `settlement_status` enum('not_required','pending','settled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'not_required',
  `joined_on` date DEFAULT NULL,
  `left_on` date DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `idx_users_role_status` (`role`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Foreign keys after all 20 base tables exist.
ALTER TABLE `account_ledger_entries`
  ADD CONSTRAINT `fk_ledger_actor` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_ledger_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_ledger_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_ledger_reversal` FOREIGN KEY (`reversal_of_id`) REFERENCES `account_ledger_entries` (`id`) ON DELETE RESTRICT;

ALTER TABLE `audit_logs`
  ADD CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_audit_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT;

ALTER TABLE `bazar_entries`
  ADD CONSTRAINT `fk_bazar_cancelled` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bazar_payer` FOREIGN KEY (`payer_member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bazar_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bazar_shopper` FOREIGN KEY (`shopper_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bazar_updated` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `development_expenses`
  ADD CONSTRAINT `fk_dev_expense_cancelled` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_dev_expense_created` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_dev_expense_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_dev_expense_updated` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `house_bills`
  ADD CONSTRAINT `fk_bill_generated` FOREIGN KEY (`generated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bill_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bill_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bill_posted` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `house_bill_items`
  ADD CONSTRAINT `fk_house_item_actor` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_house_item_bill` FOREIGN KEY (`house_bill_id`) REFERENCES `house_bills` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_house_item_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_house_item_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT;

ALTER TABLE `house_charge_defaults`
  ADD CONSTRAINT `fk_house_default_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_house_default_updated` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `house_payments`
  ADD CONSTRAINT `fk_house_payment_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_house_payment_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_house_payment_received` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_house_payment_voided` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `house_payment_allocations`
  ADD CONSTRAINT `fk_allocation_actor` FOREIGN KEY (`allocated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_allocation_item` FOREIGN KEY (`house_bill_item_id`) REFERENCES `house_bill_items` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_allocation_payment` FOREIGN KEY (`house_payment_id`) REFERENCES `house_payments` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_allocation_reverser` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `manual_deposits`
  ADD CONSTRAINT `fk_deposit_cancelled` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_deposit_created` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_deposit_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_deposit_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_deposit_updated` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `meal_attendance`
  ADD CONSTRAINT `fk_attendance_entered` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_attendance_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_attendance_session` FOREIGN KEY (`meal_session_id`) REFERENCES `meal_sessions` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_attendance_updated` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `meal_sessions`
  ADD CONSTRAINT `fk_meal_session_menu` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_meal_session_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_meal_session_set_by` FOREIGN KEY (`set_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_meal_session_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `member_exit_settlements`
  ADD CONSTRAINT `fk_exit_confirmed` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_exit_created` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_exit_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `menu_items`
  ADD CONSTRAINT `fk_menu_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `monthly_meal_summaries`
  ADD CONSTRAINT `fk_month_meal_actor` FOREIGN KEY (`calculated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_month_meal_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT;

ALTER TABLE `monthly_member_summaries`
  ADD CONSTRAINT `fk_month_member_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_month_member_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT;

ALTER TABLE `monthly_periods`
  ADD CONSTRAINT `fk_period_closed_by` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_period_opening_admin` FOREIGN KEY (`opening_approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_period_reopened_by` FOREIGN KEY (`reopened_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `opening_fund_balances`
  ADD CONSTRAINT `fk_open_fund_entered` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_open_fund_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_open_fund_verified` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `opening_member_balances`
  ADD CONSTRAINT `fk_open_member_entered` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_open_member_member` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_open_member_period` FOREIGN KEY (`period_id`) REFERENCES `monthly_periods` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_open_member_verified` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

-- Public lookup values, never real account information.
INSERT INTO menu_items (code,name,weight,is_active) VALUES
('beef','Beef',3.0000,1),('chicken','Chicken',2.0000,1),
('fish','Fish',2.0000,1),('egg_normal','Egg / Normal',1.0000,1)
ON DUPLICATE KEY UPDATE code=code;

INSERT INTO monthly_periods (period_month,status) VALUES ('2027-01-01','open')
ON DUPLICATE KEY UPDATE period_month=period_month;


-- Independent manager assignment. Never use users.role for rotating responsibility.
CREATE TABLE IF NOT EXISTS mess_manager (
    id TINYINT UNSIGNED NOT NULL,
    manager_user_id BIGINT UNSIGNED DEFAULT NULL,
    assigned_by BIGINT UNSIGNED DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_mess_manager_singleton CHECK (id = 1),
    CONSTRAINT fk_mess_manager_user FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_mess_manager_actor FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO mess_manager (id, manager_user_id, assigned_by) VALUES (1, NULL, NULL)
ON DUPLICATE KEY UPDATE id=id;

-- phpMyAdmin SQL Dump
-- version 5.2.3-1.el9
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Dec 10, 2026 at 10:29 AM
-- Server version: 9.7.2
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
--

-- --------------------------------------------------------

--
-- Table structure for table `approval_delegations`
--

CREATE TABLE `approval_delegations` (
  `id` bigint UNSIGNED NOT NULL,
  `original_approver_id` bigint UNSIGNED NOT NULL,
  `delegate_id` bigint UNSIGNED NOT NULL,
  `delegation_type` enum('timesheet','leave','both') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'both',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `delegation_modules` json DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `activated_at` timestamp NULL DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revoked_by` bigint UNSIGNED DEFAULT NULL,
  `revoke_reason` text COLLATE utf8mb4_unicode_ci,
  `auto_activate` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assets`
--

CREATE TABLE `assets` (
  `id` bigint UNSIGNED NOT NULL,
  `asset_tag` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `serial_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `manufacturer` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `purchase_price` decimal(12,2) DEFAULT NULL,
  `warranty_expiry` date DEFAULT NULL,
  `condition` enum('new','good','fair','poor','damaged','obsolete','refurbished','for_repair') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'good',
  `status` enum('available','loaned','maintenance','retired','lost','damaged','pending_return','repair_requested') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `current_assignee_id` bigint UNSIGNED DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `overdue_notification_level` tinyint NOT NULL DEFAULT '0',
  `last_overdue_notified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `assets`
--


-- --------------------------------------------------------

--
-- Table structure for table `asset_custody_history`
--

CREATE TABLE `asset_custody_history` (
  `id` bigint UNSIGNED NOT NULL,
  `asset_id` bigint UNSIGNED NOT NULL,
  `assigned_to_id` bigint UNSIGNED NOT NULL,
  `checkout_date` date NOT NULL,
  `expected_return_date` date DEFAULT NULL,
  `actual_return_date` date DEFAULT NULL,
  `checkout_condition` text COLLATE utf8mb4_unicode_ci,
  `return_condition` text COLLATE utf8mb4_unicode_ci,
  `damage_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `damage_photo_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `repair_priority` enum('low','medium','high','critical') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `returned_to_location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `asset_custody_history`
--


-- --------------------------------------------------------

--
-- Table structure for table `audit_chain_locks`
--

CREATE TABLE `audit_chain_locks` (
  `id` tinyint UNSIGNED NOT NULL,
  `locked_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `audit_chain_locks`
--


-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` bigint UNSIGNED NOT NULL,
  `previous_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `chain_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `timestamp` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `user_id` bigint UNSIGNED DEFAULT NULL,
  `impersonated_by_user_id` bigint UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `log_type` enum('success','error','warning','info') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `severity` enum('info','success','warning','error','critical') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `environment` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `http_status` int UNSIGNED DEFAULT NULL,
  `response_status` int DEFAULT NULL,
  `response_size` int DEFAULT NULL,
  `memory_peak_kb` int DEFAULT NULL,
  `request_method` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `request_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `request_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `session_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duration_ms` int UNSIGNED DEFAULT NULL,
  `is_slow` tinyint(1) NOT NULL DEFAULT '0',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `error_trace` text COLLATE utf8mb4_unicode_ci,
  `table_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `record_id` bigint UNSIGNED NOT NULL,
  `old_values` json DEFAULT NULL,
  `new_values` json DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `audit_logs`
--


-- --------------------------------------------------------

--
-- Table structure for table `cache`
--

CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cache_locks`
--

CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `calendar_connections`
--

CREATE TABLE `calendar_connections` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `provider` enum('google','outlook','ical') COLLATE utf8mb4_unicode_ci NOT NULL,
  `access_token` text COLLATE utf8mb4_unicode_ci,
  `refresh_token` text COLLATE utf8mb4_unicode_ci,
  `expires_at` timestamp NULL DEFAULT NULL,
  `calendar_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_synced_at` timestamp NULL DEFAULT NULL,
  `sync_direction` enum('push','pull','both') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'both',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `candidates`
--

CREATE TABLE `candidates` (
  `id` bigint UNSIGNED NOT NULL,
  `requisition_id` bigint UNSIGNED NOT NULL,
  `first_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `years_experience` int NOT NULL DEFAULT '0',
  `expected_salary` decimal(12,2) DEFAULT NULL,
  `skills` json DEFAULT NULL,
  `resume_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `resume_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `linkedin_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tags` json DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `rejected_by` bigint UNSIGNED DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `current_stage` enum('applied','screening','interview','offer','hired','rejected','offer_declined','withdrawn','on_hold') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'applied',
  `applied_date` date NOT NULL,
  `hired_employee_id` bigint UNSIGNED DEFAULT NULL,
  `converted_from_offer_id` bigint UNSIGNED DEFAULT NULL,
  `conversion_notes` text COLLATE utf8mb4_unicode_ci,
  `hire_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clients`
--

CREATE TABLE `clients` (
  `id` bigint UNSIGNED NOT NULL,
  `company_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `registration_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `vat_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `billing_address` text COLLATE utf8mb4_unicode_ci,
  `primary_contact_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `primary_contact_email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `primary_contact_phone` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contract_value` decimal(15,2) DEFAULT NULL,
  `payment_terms` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','inactive','suspended') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `template_id` bigint UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `clients`
--


-- --------------------------------------------------------

--
-- Table structure for table `client_managers`
--

CREATE TABLE `client_managers` (
  `id` bigint UNSIGNED NOT NULL,
  `client_id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `client_managers`
--


-- --------------------------------------------------------

--
-- Table structure for table `client_templates`
--

CREATE TABLE `client_templates` (
  `id` bigint UNSIGNED NOT NULL,
  `client_id` bigint UNSIGNED NOT NULL,
  `template_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `template_content` text COLLATE utf8mb4_unicode_ci,
  `branding_settings` json DEFAULT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `contracts`
--

CREATE TABLE `contracts` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `parent_contract_id` bigint UNSIGNED DEFAULT NULL,
  `version` int NOT NULL DEFAULT '1',
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `effective_date` date NOT NULL,
  `probation_end_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `salary_annual` decimal(15,2) DEFAULT NULL,
  `notice_period_days` int DEFAULT NULL,
  `position` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contract_type` enum('permanent','fixed_term','consulting','internship') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','expired','terminated','renewed','draft','pending_signature','superseded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `termination_reason` text COLLATE utf8mb4_unicode_ci,
  `signed_by_employee` tinyint(1) NOT NULL DEFAULT '0',
  `renewed_at` timestamp NULL DEFAULT NULL,
  `terminated_at` timestamp NULL DEFAULT NULL,
  `signed_file_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expiry_alerts_sent` json DEFAULT NULL,
  `uploaded_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `dashboard_cache`
--

CREATE TABLE `dashboard_cache` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `widget_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` json NOT NULL,
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `dashboard_cache`
--


-- --------------------------------------------------------

--
-- Table structure for table `documents`
--

CREATE TABLE `documents` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED DEFAULT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` enum('HR','Compliance','Policy','Finance','Personal') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'HR',
  `description` text COLLATE utf8mb4_unicode_ci,
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_size` bigint UNSIGNED DEFAULT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_shared` tinyint(1) NOT NULL DEFAULT '0',
  `expires_at` date DEFAULT NULL,
  `uploaded_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `employee_onboarding_items`
--

CREATE TABLE `employee_onboarding_items` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `item_key` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','in_progress','completed','not_applicable') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `completed_by` bigint UNSIGNED DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `employee_types`
--

CREATE TABLE `employee_types` (
  `id` bigint UNSIGNED NOT NULL,
  `type_code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `workflow_type` enum('PS_EXTERNAL','PR_INTERNAL') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PR_INTERNAL',
  `has_external_approval` tinyint(1) NOT NULL DEFAULT '0',
  `has_internal_approval` tinyint(1) NOT NULL DEFAULT '1',
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `employee_types`
--


-- --------------------------------------------------------

--
-- Table structure for table `failed_jobs`
--

CREATE TABLE `failed_jobs` (
  `id` bigint UNSIGNED NOT NULL,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `half_day_notices`
--

CREATE TABLE `half_day_notices` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `notice_date` date NOT NULL,
  `leave_time` time NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','acknowledged','declined','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `manager_id` bigint UNSIGNED DEFAULT NULL,
  `manager_response` text COLLATE utf8mb4_unicode_ci,
  `responded_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `half_day_notices`
--


-- --------------------------------------------------------

--
-- Table structure for table `interviews`
--

CREATE TABLE `interviews` (
  `id` bigint UNSIGNED NOT NULL,
  `candidate_id` bigint UNSIGNED NOT NULL,
  `interviewer_id` bigint UNSIGNED NOT NULL,
  `scheduled_at` datetime NOT NULL,
  `duration_minutes` int NOT NULL DEFAULT '60',
  `interview_type` enum('phone','video','in_person') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'video',
  `round` tinyint NOT NULL DEFAULT '1',
  `location_or_link` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meeting_link` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('scheduled','completed','cancelled','no_show','rescheduled','feedback_pending') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `feedback_rating` int DEFAULT NULL,
  `feedback_notes` text COLLATE utf8mb4_unicode_ci,
  `recommendation` enum('strong_yes','yes','no','strong_no','undecided') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `cancel_reason` text COLLATE utf8mb4_unicode_ci,
  `cancelled_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `reschedule_count` tinyint NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `jobs`
--

CREATE TABLE `jobs` (
  `id` bigint UNSIGNED NOT NULL,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint UNSIGNED NOT NULL,
  `reserved_at` int UNSIGNED DEFAULT NULL,
  `available_at` int UNSIGNED NOT NULL,
  `created_at` int UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `job_batches`
--

CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `leave_balances`
--

CREATE TABLE `leave_balances` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `leave_type` enum('annual','sick','family','unpaid','study','maternity','paternity') COLLATE utf8mb4_unicode_ci NOT NULL,
  `balance_before` decimal(8,2) NOT NULL,
  `balance_after` decimal(8,2) NOT NULL,
  `adjustment_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_id` bigint UNSIGNED DEFAULT NULL,
  `reference_type` enum('leave_request','leave_cancellation','manual_adjustment','proof_upload','unpaid_conversion','annual_fallback','config_reset','accrual','year_end_forfeit') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_fallback` tinyint(1) NOT NULL DEFAULT '0',
  `accrual_period` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `related_leave_request_id` bigint UNSIGNED DEFAULT NULL,
  `adjusted_by` bigint UNSIGNED DEFAULT NULL,
  `adjusted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `leave_balances`
--


-- --------------------------------------------------------

--
-- Table structure for table `leave_calendar`
--

CREATE TABLE `leave_calendar` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `leave_date` date NOT NULL,
  `leave_type` enum('annual','sick','family','unpaid','study','maternity','paternity') COLLATE utf8mb4_unicode_ci NOT NULL,
  `leave_request_id` bigint UNSIGNED NOT NULL,
  `is_approved` tinyint(1) NOT NULL DEFAULT '0',
  `is_pending_proof` tinyint(1) NOT NULL DEFAULT '0',
  `is_unpaid_conversion` tinyint(1) NOT NULL DEFAULT '0',
  `is_half_day` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `leave_calendar`
--


-- --------------------------------------------------------

--
-- Table structure for table `leave_configs`
--

CREATE TABLE `leave_configs` (
  `id` bigint UNSIGNED NOT NULL,
  `leave_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `approval_type` enum('auto','manual','hybrid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `auto_approve_max_days` int UNSIGNED NOT NULL DEFAULT '0',
  `partial_approve_threshold` int UNSIGNED NOT NULL DEFAULT '0',
  `requires_proof_after` int UNSIGNED NOT NULL DEFAULT '0',
  `proof_upload_deadline_days` int UNSIGNED NOT NULL DEFAULT '3',
  `notification_frequency_hours` int UNSIGNED NOT NULL DEFAULT '3',
  `notification_start_hour` int UNSIGNED NOT NULL DEFAULT '8',
  `notification_end_hour` int UNSIGNED NOT NULL DEFAULT '17',
  `convert_to_unpaid_after_deadline` tinyint(1) NOT NULL DEFAULT '1',
  `fallback_leave_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unpaid',
  `is_accruable` tinyint(1) NOT NULL DEFAULT '1',
  `is_carryover_allowed` tinyint(1) NOT NULL DEFAULT '1',
  `is_infinite_balance` tinyint(1) NOT NULL DEFAULT '0',
  `default_entitlement` decimal(8,2) NOT NULL DEFAULT '0.00',
  `accrual_rate` decimal(8,4) NOT NULL DEFAULT '0.0000',
  `accrual_frequency` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'monthly',
  `max_carryover` decimal(8,2) NOT NULL DEFAULT '0.00',
  `requires_attachment` tinyint(1) NOT NULL DEFAULT '0',
  `min_days_attachment` int UNSIGNED NOT NULL DEFAULT '0',
  `auto_approve` tinyint(1) NOT NULL DEFAULT '0',
  `min_service_months` decimal(4,1) NOT NULL DEFAULT '0.0',
  `description` text COLLATE utf8mb4_unicode_ci,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `leave_configs`
--


-- --------------------------------------------------------

--
-- Table structure for table `leave_reasons`
--

CREATE TABLE `leave_reasons` (
  `id` bigint UNSIGNED NOT NULL,
  `leave_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_other` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `leave_reasons`
--


-- --------------------------------------------------------

--
-- Table structure for table `leave_requests`
--

CREATE TABLE `leave_requests` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `leave_type` enum('annual','sick','family','unpaid','study','maternity','paternity') COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `days_taken` decimal(8,2) NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `attachment_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `attachment_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `acknowledgement_due_at` datetime DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `acknowledged_by` bigint UNSIGNED DEFAULT NULL,
  `last_ack_reminder_at` datetime DEFAULT NULL,
  `proof_uploaded_at` timestamp NULL DEFAULT NULL,
  `proof_upload_deadline` timestamp NULL DEFAULT NULL,
  `proof_reminder_count` int UNSIGNED NOT NULL DEFAULT '0',
  `last_proof_reminder_at` timestamp NULL DEFAULT NULL,
  `converted_to_unpaid_at` timestamp NULL DEFAULT NULL,
  `original_leave_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `requires_proof` tinyint(1) NOT NULL DEFAULT '0',
  `proof_approved_by` bigint UNSIGNED DEFAULT NULL,
  `proof_approved_at` timestamp NULL DEFAULT NULL,
  `service_months_at_application` decimal(6,2) DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled','auto_approved','partially_approved','hold','approved_pending_proof','converted_to_unpaid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `approved_by` bigint UNSIGNED DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `partial_approved_days` decimal(8,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `leave_requests`
--


-- --------------------------------------------------------

--
-- Table structure for table `login_otps`
--

CREATE TABLE `login_otps` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `challenge_token` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `max_attempts` tinyint UNSIGNED NOT NULL DEFAULT '5',
  `purpose` enum('login','qr_approve') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'login',
  `expires_at` timestamp NOT NULL,
  `consumed_at` timestamp NULL DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `login_otps`
--


-- --------------------------------------------------------

--
-- Table structure for table `meetings`
--

CREATE TABLE `meetings` (
  `id` bigint UNSIGNED NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('general','team','client','training','review') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'general',
  `is_mandatory` tinyint(1) NOT NULL DEFAULT '0',
  `late_threshold_minutes` int NOT NULL DEFAULT '5',
  `excessive_late_threshold_minutes` int NOT NULL DEFAULT '20',
  `department` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meeting_link` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qr_code_secret` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qr_code_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `status` enum('scheduled','ongoing','completed','cancelled','postponed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `cancellation_reason` text COLLATE utf8mb4_unicode_ci,
  `cancelled_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `meeting_attendance`
--

CREATE TABLE `meeting_attendance` (
  `id` bigint UNSIGNED NOT NULL,
  `meeting_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `check_in_time` datetime NOT NULL,
  `is_late` tinyint(1) NOT NULL DEFAULT '0',
  `minutes_late` int NOT NULL DEFAULT '0',
  `late_status` enum('on_time','late','excessive_late') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'on_time',
  `escalation_level` tinyint NOT NULL DEFAULT '0',
  `escalation_sent_at` timestamp NULL DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `sign_method` enum('qr_code','manual_override','email','qr_code_scan','manual_code') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'qr_code',
  `override_reason` text COLLATE utf8mb4_unicode_ci,
  `override_by` bigint UNSIGNED DEFAULT NULL,
  `excused` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `migrations`
--

CREATE TABLE `migrations` (
  `id` int UNSIGNED NOT NULL,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `migrations`
--


-- --------------------------------------------------------

--
-- Table structure for table `model_has_permissions`
--

CREATE TABLE `model_has_permissions` (
  `permission_id` bigint UNSIGNED NOT NULL,
  `model_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `model_has_roles`
--

CREATE TABLE `model_has_roles` (
  `role_id` bigint UNSIGNED NOT NULL,
  `model_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `model_has_roles`
--


-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `channel` enum('in_app','email','both') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'in_app',
  `category` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `priority` enum('low','normal','high','urgent') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `action_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action_label` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_id` bigint UNSIGNED DEFAULT NULL,
  `reference_type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `group_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `dismissible` tinyint(1) NOT NULL DEFAULT '1',
  `read_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `failed_at` timestamp NULL DEFAULT NULL,
  `failure_reason` text COLLATE utf8mb4_unicode_ci,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--


-- --------------------------------------------------------

--
-- Table structure for table `notification_preferences`
--

CREATE TABLE `notification_preferences` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `category` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `in_app` tinyint(1) NOT NULL DEFAULT '1',
  `email` tinyint(1) NOT NULL DEFAULT '0',
  `digest_only` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notification_preferences`
--


-- --------------------------------------------------------

--
-- Table structure for table `offers`
--

CREATE TABLE `offers` (
  `id` bigint UNSIGNED NOT NULL,
  `candidate_id` bigint UNSIGNED NOT NULL,
  `offer_letter_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `offer_letter_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signed_copy_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signed_copy_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `salary_offered` decimal(12,2) NOT NULL,
  `position` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `department` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contract_type` enum('permanent','fixed_term','consulting','internship') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manager_id` bigint UNSIGNED DEFAULT NULL,
  `notice_period_days` int DEFAULT NULL,
  `benefits` json DEFAULT NULL,
  `expiry_alerts_sent` json DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `start_date` date NOT NULL,
  `expiry_date` date NOT NULL,
  `status` enum('extended','accepted','declined','expired','countered','withdrawn') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'extended',
  `accepted_at` datetime DEFAULT NULL,
  `declined_at` timestamp NULL DEFAULT NULL,
  `withdrawn_at` timestamp NULL DEFAULT NULL,
  `withdrawn_by` bigint UNSIGNED DEFAULT NULL,
  `withdrawn_reason` text COLLATE utf8mb4_unicode_ci,
  `declined_reason` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `overtime_authorizations`
--

CREATE TABLE `overtime_authorizations` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `month_year` date NOT NULL,
  `project_id` bigint UNSIGNED DEFAULT NULL,
  `requested_hours` decimal(8,2) NOT NULL DEFAULT '0.00',
  `approved_hours` decimal(8,2) DEFAULT NULL,
  `weekend_holiday_hours` decimal(8,2) NOT NULL DEFAULT '0.00',
  `regular_hours_cap` decimal(8,2) DEFAULT NULL,
  `status` enum('pending','approved','rejected','revoked') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `reason` text COLLATE utf8mb4_unicode_ci,
  `manager_comment` text COLLATE utf8mb4_unicode_ci,
  `requested_by` bigint UNSIGNED DEFAULT NULL,
  `approved_by` bigint UNSIGNED DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `overtime_authorizations`
--


-- --------------------------------------------------------

--
-- Table structure for table `passkeys`
--

CREATE TABLE `passkeys` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `credential_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `credential` json NOT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `passkeys`
--


-- --------------------------------------------------------

--
-- Table structure for table `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_sync_logs`
--

CREATE TABLE `payroll_sync_logs` (
  `id` bigint UNSIGNED NOT NULL,
  `month_year` date NOT NULL,
  `records_count` int NOT NULL DEFAULT '0',
  `total_amount` decimal(15,2) DEFAULT NULL,
  `status` enum('pending','processing','completed','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `external_reference` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `response_payload` json DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `initiated_by` bigint UNSIGNED DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `permissions`
--

CREATE TABLE `permissions` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `permissions`
--


-- --------------------------------------------------------

--
-- Table structure for table `personal_access_tokens`
--

CREATE TABLE `personal_access_tokens` (
  `id` bigint UNSIGNED NOT NULL,
  `tokenable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `personal_access_tokens`
--


-- --------------------------------------------------------

--
-- Table structure for table `projects`
--

CREATE TABLE `projects` (
  `id` bigint UNSIGNED NOT NULL,
  `client_id` bigint UNSIGNED NOT NULL,
  `project_code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `project_type` enum('client','internal','hybrid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'client',
  `budgeted_hours` decimal(10,2) DEFAULT NULL,
  `hourly_rate` decimal(10,2) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `project_manager_id` bigint UNSIGNED DEFAULT NULL,
  `status` enum('planning','active','on_hold','completed','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'planning',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `projects`
--


-- --------------------------------------------------------

--
-- Table structure for table `project_assignments`
--

CREATE TABLE `project_assignments` (
  `id` bigint UNSIGNED NOT NULL,
  `project_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `allocation_percentage` decimal(5,2) NOT NULL DEFAULT '100.00',
  `role` enum('team_member','lead','senior','junior') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'team_member',
  `assigned_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `project_assignments`
--


-- --------------------------------------------------------

--
-- Table structure for table `project_change_requests`
--

CREATE TABLE `project_change_requests` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `current_project_id` bigint UNSIGNED DEFAULT NULL,
  `target_project_id` bigint UNSIGNED DEFAULT NULL,
  `type` enum('swap','change','concern','additional','meeting') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `requested_role` enum('team_member','lead','senior','junior') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `requested_allocation` decimal(5,2) DEFAULT NULL,
  `priority` enum('low','medium','high','urgent') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `status` enum('pending','acknowledged','approved','declined','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `reviewed_by` bigint UNSIGNED DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `project_change_requests`
--


-- --------------------------------------------------------

--
-- Table structure for table `pr_timesheets`
--

CREATE TABLE `pr_timesheets` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `month_year` date NOT NULL,
  `status` enum('draft','pending_l1','pending_l2','approved','rejected','recalled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `level1_approver_id` bigint UNSIGNED DEFAULT NULL,
  `level2_approver_id` bigint UNSIGNED DEFAULT NULL,
  `level1_approved_at` timestamp NULL DEFAULT NULL,
  `level2_approved_at` timestamp NULL DEFAULT NULL,
  `level1_rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `level2_rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `level1_approval_comment` text COLLATE utf8mb4_unicode_ci,
  `level2_approval_comment` text COLLATE utf8mb4_unicode_ci,
  `total_regular_hours` decimal(8,2) NOT NULL DEFAULT '0.00',
  `total_overtime_hours` decimal(8,2) NOT NULL DEFAULT '0.00',
  `total_weekend_holiday_hours` decimal(8,2) NOT NULL DEFAULT '0.00',
  `pdf_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pdf_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `exported_to_payroll` tinyint(1) NOT NULL DEFAULT '0',
  `exported_at` timestamp NULL DEFAULT NULL,
  `is_escalated` tinyint(1) NOT NULL DEFAULT '0',
  `escalated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pr_timesheets`
--


-- --------------------------------------------------------

--
-- Table structure for table `ps_timesheets`
--

CREATE TABLE `ps_timesheets` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `month_year` date NOT NULL,
  `status` enum('draft','template_generated','external_pending','external_signed','submitted_to_client','archived') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `client_manager_id` bigint UNSIGNED DEFAULT NULL,
  `client_manager_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signed_pdf_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signed_pdf_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `client_signature_date` timestamp NULL DEFAULT NULL,
  `template_generated_at` timestamp NULL DEFAULT NULL,
  `client_emailed_at` timestamp NULL DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `total_hours` decimal(8,2) NOT NULL DEFAULT '0.00',
  `total_weekend_holiday_hours` decimal(8,2) NOT NULL DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `public_holidays`
--

CREATE TABLE `public_holidays` (
  `id` bigint UNSIGNED NOT NULL,
  `holiday_date` date NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'company',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qr_login_challenges`
--

CREATE TABLE `qr_login_challenges` (
  `id` bigint UNSIGNED NOT NULL,
  `challenge` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint UNSIGNED DEFAULT NULL,
  `challenge_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','approved','consumed','expired') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `approved_by_id` bigint UNSIGNED DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `consumed_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `report_exports`
--

CREATE TABLE `report_exports` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `report_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `format` enum('csv','excel','pdf','json') COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_size` int DEFAULT NULL,
  `filters` json DEFAULT NULL,
  `record_count` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `requisitions`
--

CREATE TABLE `requisitions` (
  `id` bigint UNSIGNED NOT NULL,
  `requisition_code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `department` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `employment_type` enum('full_time','part_time','contract') COLLATE utf8mb4_unicode_ci NOT NULL,
  `employee_type_target` enum('ps','pr') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `experience_level` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `priority` enum('low','medium','high','critical') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `required_skills` json DEFAULT NULL,
  `salary_range_min` decimal(12,2) DEFAULT NULL,
  `salary_range_max` decimal(12,2) DEFAULT NULL,
  `salary_currency` varchar(3) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ZAR',
  `reason_for_hire` text COLLATE utf8mb4_unicode_ci,
  `status` enum('draft','pending_approval','approved','open','closed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `approved_by` bigint UNSIGNED DEFAULT NULL,
  `hiring_manager_id` bigint UNSIGNED DEFAULT NULL,
  `approval_date` date DEFAULT NULL,
  `target_start_date` date DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` bigint UNSIGNED NOT NULL,
  `team_foreign_key` bigint UNSIGNED DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--


-- --------------------------------------------------------

--
-- Table structure for table `role_has_permissions`
--

CREATE TABLE `role_has_permissions` (
  `permission_id` bigint UNSIGNED NOT NULL,
  `role_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `role_has_permissions`
--


-- --------------------------------------------------------

--
-- Table structure for table `saved_reports`
--

CREATE TABLE `saved_reports` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `report_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `filters` json DEFAULT NULL,
  `is_shared` tinyint(1) NOT NULL DEFAULT '0',
  `last_run_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `service_types`
--

CREATE TABLE `service_types` (
  `id` bigint UNSIGNED NOT NULL,
  `service_code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `service_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `has_benefits` tinyint(1) NOT NULL DEFAULT '0',
  `has_leave_accrual` tinyint(1) NOT NULL DEFAULT '0',
  `leave_accrual_rate` decimal(8,2) DEFAULT NULL,
  `has_probation_period` tinyint(1) NOT NULL DEFAULT '0',
  `probation_days` int DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `service_types`
--


-- --------------------------------------------------------

--
-- Table structure for table `sessions`
--

CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `system_configs`
--

CREATE TABLE `system_configs` (
  `id` bigint UNSIGNED NOT NULL,
  `config_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `config_value` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `config_type` enum('string','integer','decimal','boolean') COLLATE utf8mb4_unicode_ci NOT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_configs`
--


-- --------------------------------------------------------

--
-- Table structure for table `timesheet_configs`
--

CREATE TABLE `timesheet_configs` (
  `id` bigint UNSIGNED NOT NULL,
  `client_id` bigint UNSIGNED DEFAULT NULL,
  `scope_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `employee_type` enum('ps','pr','all') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `service_type` enum('permanent','contractor','temporary','intern','all') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `daily_regular_hours` decimal(5,2) NOT NULL DEFAULT '8.00',
  `max_hours_per_day` decimal(5,2) NOT NULL DEFAULT '24.00',
  `max_regular_hours_monthly` decimal(8,2) DEFAULT NULL,
  `max_overtime_hours_monthly` decimal(8,2) NOT NULL DEFAULT '15.00',
  `require_overtime_pre_approval` tinyint(1) NOT NULL DEFAULT '1',
  `allow_weekend_overtime` tinyint(1) NOT NULL DEFAULT '1',
  `allow_wfh` tinyint(1) NOT NULL DEFAULT '1',
  `allow_future_entries` tinyint(1) NOT NULL DEFAULT '0',
  `submission_deadline_day` int UNSIGNED NOT NULL DEFAULT '29',
  `close_after_days` int UNSIGNED NOT NULL DEFAULT '0',
  `description` text COLLATE utf8mb4_unicode_ci,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `timesheet_arrangement` enum('permanent','flexible') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'permanent',
  `fixed_monthly_hours` decimal(8,2) DEFAULT NULL,
  `require_weekend_holiday_pre_approval` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `timesheet_configs`
--


-- --------------------------------------------------------

--
-- Table structure for table `timesheet_details`
--

CREATE TABLE `timesheet_details` (
  `id` bigint UNSIGNED NOT NULL,
  `timesheet_parent_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `timesheet_parent_id` bigint UNSIGNED NOT NULL,
  `entry_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'work',
  `leave_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `leave_request_id` bigint UNSIGNED DEFAULT NULL,
  `work_date` date NOT NULL,
  `project_id` bigint UNSIGNED DEFAULT NULL,
  `hours_worked` decimal(8,2) NOT NULL,
  `is_overtime` tinyint(1) NOT NULL DEFAULT '0',
  `hour_category` enum('standard','overtime','weekend_holiday') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'standard',
  `task_description` text COLLATE utf8mb4_unicode_ci,
  `is_billable` tinyint(1) NOT NULL DEFAULT '1',
  `is_wfh` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `timesheet_details`
--


-- --------------------------------------------------------

--
-- Table structure for table `two_factor_auth`
--

CREATE TABLE `two_factor_auth` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `secret` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `backup_codes` text COLLATE utf8mb4_unicode_ci,
  `is_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `uat_sessions`
--

CREATE TABLE `uat_sessions` (
  `id` bigint UNSIGNED NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tester_id` bigint UNSIGNED NOT NULL,
  `started_at` timestamp NOT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `status` enum('in_progress','passed','failed','blocked') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'in_progress',
  `results` json DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint UNSIGNED NOT NULL,
  `employee_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pending_company_email` tinyint(1) NOT NULL DEFAULT '0',
  `company_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_changed_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `two_factor_secret` text COLLATE utf8mb4_unicode_ci,
  `two_factor_recovery_codes` text COLLATE utf8mb4_unicode_ci,
  `two_factor_confirmed_at` timestamp NULL DEFAULT NULL,
  `first_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile_photo` varchar(2048) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `department` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `position` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` enum('employee','manager','director','admin','recruiter','super_admin','operational_manager') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'employee',
  `employee_type` enum('ps','pr') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_type` enum('permanent','contractor','temporary','intern') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manager_id` bigint UNSIGNED DEFAULT NULL,
  `client_id` bigint UNSIGNED DEFAULT NULL,
  `project_id` bigint UNSIGNED DEFAULT NULL,
  `timesheet_config_id` bigint UNSIGNED DEFAULT NULL,
  `hire_date` date DEFAULT NULL,
  `termination_date` date DEFAULT NULL,
  `replacement_manager_id` bigint UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `leave_balance_annual` decimal(8,2) NOT NULL DEFAULT '0.00',
  `leave_balance_sick` decimal(8,2) NOT NULL DEFAULT '0.00',
  `leave_balance_family` decimal(8,2) NOT NULL DEFAULT '0.00',
  `leave_balance_unpaid` decimal(8,2) NOT NULL DEFAULT '0.00',
  `leave_balance_study` decimal(8,2) NOT NULL DEFAULT '0.00',
  `leave_balance_maternity` decimal(8,2) NOT NULL DEFAULT '0.00',
  `leave_balance_paternity` decimal(8,2) NOT NULL DEFAULT '0.00',
  `address` text COLLATE utf8mb4_unicode_ci,
  `emergency_contact_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emergency_contact_phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `two_factor_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `last_login_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `employee_sequence` int UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--


-- --------------------------------------------------------

--
-- Table structure for table `webhooks`
--

CREATE TABLE `webhooks` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_url` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `events` json NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `last_triggered_at` timestamp NULL DEFAULT NULL,
  `last_status` int DEFAULT NULL,
  `failure_count` int NOT NULL DEFAULT '0',
  `success_count` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `webhook_logs`
--

CREATE TABLE `webhook_logs` (
  `id` bigint UNSIGNED NOT NULL,
  `webhook_id` bigint UNSIGNED NOT NULL,
  `event` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` json DEFAULT NULL,
  `response_status` int DEFAULT NULL,
  `response_body` text COLLATE utf8mb4_unicode_ci,
  `duration_ms` int DEFAULT NULL,
  `attempt` tinyint NOT NULL DEFAULT '1',
  `status` enum('success','failed','retrying','dead_letter') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'success',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `signature` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `workflow_configs`
--

CREATE TABLE `workflow_configs` (
  `id` bigint UNSIGNED NOT NULL,
  `workflow_type` enum('PS_EXTERNAL','PR_INTERNAL') COLLATE utf8mb4_unicode_ci NOT NULL,
  `approval_chain` json DEFAULT NULL,
  `notification_settings` json DEFAULT NULL,
  `validation_rules` json DEFAULT NULL,
  `escalation_rules` json DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `workflow_configs`
--


--
-- Indexes for dumped tables
--

--
-- Indexes for table `approval_delegations`
--
ALTER TABLE `approval_delegations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_app_deleg_orig_deleg_start_end` (`original_approver_id`,`delegate_id`,`start_date`,`end_date`),
  ADD KEY `idx_app_deleg_orig_approver` (`original_approver_id`),
  ADD KEY `idx_app_deleg_delegate` (`delegate_id`),
  ADD KEY `idx_app_deleg_start_date` (`start_date`),
  ADD KEY `idx_app_deleg_end_date` (`end_date`),
  ADD KEY `idx_app_deleg_is_active` (`is_active`),
  ADD KEY `fk_app_deleg_created_by` (`created_by`),
  ADD KEY `approval_delegations_delegate_active_idx` (`delegate_id`,`is_active`);

--
-- Indexes for table `assets`
--
ALTER TABLE `assets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `assets_asset_tag_unique` (`asset_tag`),
  ADD KEY `assets_asset_tag_index` (`asset_tag`),
  ADD KEY `assets_serial_number_index` (`serial_number`),
  ADD KEY `assets_status_index` (`status`),
  ADD KEY `assets_current_assignee_id_index` (`current_assignee_id`),
  ADD KEY `assets_status_current_assignee_idx` (`status`,`current_assignee_id`);

--
-- Indexes for table `asset_custody_history`
--
ALTER TABLE `asset_custody_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `asset_custody_history_asset_id_index` (`asset_id`),
  ADD KEY `asset_custody_history_assigned_to_id_index` (`assigned_to_id`),
  ADD KEY `asset_custody_history_checkout_date_index` (`checkout_date`),
  ADD KEY `asset_custody_history_actual_return_date_index` (`actual_return_date`),
  ADD KEY `asset_custody_history_created_by_foreign` (`created_by`),
  ADD KEY `ach_asset_active_idx` (`asset_id`,`actual_return_date`);

--
-- Indexes for table `audit_chain_locks`
--
ALTER TABLE `audit_chain_locks`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `audit_logs_payload_hash_unique` (`payload_hash`),
  ADD KEY `audit_logs_user_id_index` (`user_id`),
  ADD KEY `audit_logs_action_index` (`action`),
  ADD KEY `audit_logs_table_name_index` (`table_name`),
  ADD KEY `audit_logs_record_id_index` (`record_id`),
  ADD KEY `audit_logs_timestamp_index` (`timestamp`),
  ADD KEY `audit_logs_chain_hash_index` (`chain_hash`),
  ADD KEY `idx_audit_log_type` (`log_type`),
  ADD KEY `idx_audit_request_id` (`request_id`),
  ADD KEY `idx_audit_http_status` (`http_status`),
  ADD KEY `audit_logs_severity_idx` (`severity`),
  ADD KEY `audit_logs_is_slow_idx` (`is_slow`),
  ADD KEY `audit_logs_request_id_idx` (`request_id`),
  ADD KEY `audit_logs_action_logtype_ts_idx` (`action`,`log_type`,`timestamp`),
  ADD KEY `audit_logs_table_record_idx` (`table_name`,`record_id`),
  ADD KEY `audit_logs_impersonated_by_index` (`impersonated_by_user_id`);

--
-- Indexes for table `cache`
--
ALTER TABLE `cache`
  ADD PRIMARY KEY (`key`),
  ADD KEY `cache_expiration_index` (`expiration`);

--
-- Indexes for table `cache_locks`
--
ALTER TABLE `cache_locks`
  ADD PRIMARY KEY (`key`),
  ADD KEY `cache_locks_expiration_index` (`expiration`);

--
-- Indexes for table `calendar_connections`
--
ALTER TABLE `calendar_connections`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `calendar_connections_user_provider_unique` (`user_id`,`provider`),
  ADD KEY `calendar_connections_is_active_idx` (`is_active`);

--
-- Indexes for table `candidates`
--
ALTER TABLE `candidates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `candidates_req_email_unique` (`requisition_id`,`email`),
  ADD KEY `candidates_requisition_id_index` (`requisition_id`),
  ADD KEY `candidates_email_index` (`email`),
  ADD KEY `candidates_current_stage_index` (`current_stage`),
  ADD KEY `candidates_applied_date_index` (`applied_date`),
  ADD KEY `candidates_hired_employee_id_foreign` (`hired_employee_id`),
  ADD KEY `candidates_rejected_by_idx` (`rejected_by`),
  ADD KEY `candidates_converted_from_offer_idx` (`converted_from_offer_id`);

--
-- Indexes for table `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `clients_registration_number_unique` (`registration_number`),
  ADD KEY `clients_company_name_index` (`company_name`),
  ADD KEY `clients_registration_number_index` (`registration_number`),
  ADD KEY `clients_is_active_index` (`is_active`),
  ADD KEY `clients_template_id_foreign` (`template_id`);

--
-- Indexes for table `client_managers`
--
ALTER TABLE `client_managers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `client_managers_client_id_index` (`client_id`),
  ADD KEY `client_managers_email_index` (`email`),
  ADD KEY `client_managers_is_primary_index` (`is_primary`);

--
-- Indexes for table `client_templates`
--
ALTER TABLE `client_templates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `client_templates_client_id_index` (`client_id`),
  ADD KEY `client_templates_is_active_index` (`is_active`),
  ADD KEY `client_templates_updated_by_foreign` (`updated_by`);

--
-- Indexes for table `contracts`
--
ALTER TABLE `contracts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `contracts_user_id_index` (`user_id`),
  ADD KEY `contracts_expiry_date_index` (`expiry_date`),
  ADD KEY `contracts_status_index` (`status`),
  ADD KEY `contracts_effective_date_index` (`effective_date`),
  ADD KEY `contracts_uploaded_by_foreign` (`uploaded_by`),
  ADD KEY `contracts_parent_contract_id_idx` (`parent_contract_id`),
  ADD KEY `contracts_status_expiry_idx` (`status`,`expiry_date`);

--
-- Indexes for table `dashboard_cache`
--
ALTER TABLE `dashboard_cache`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `dashboard_cache_user_widget_unique` (`user_id`,`widget_key`),
  ADD KEY `dashboard_cache_expires_idx` (`expires_at`);

--
-- Indexes for table `documents`
--
ALTER TABLE `documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `documents_user_id_idx` (`user_id`),
  ADD KEY `documents_is_shared_idx` (`is_shared`),
  ADD KEY `documents_category_idx` (`category`);

--
-- Indexes for table `employee_onboarding_items`
--
ALTER TABLE `employee_onboarding_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `eoi_user_item_unique` (`user_id`,`item_key`),
  ADD KEY `eoi_status_idx` (`status`),
  ADD KEY `eoi_completed_by_fk` (`completed_by`);

--
-- Indexes for table `employee_types`
--
ALTER TABLE `employee_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `employee_types_type_code_unique` (`type_code`);

--
-- Indexes for table `failed_jobs`
--
ALTER TABLE `failed_jobs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`);

--
-- Indexes for table `half_day_notices`
--
ALTER TABLE `half_day_notices`
  ADD PRIMARY KEY (`id`),
  ADD KEY `half_day_user_date_idx` (`user_id`,`notice_date`),
  ADD KEY `half_day_status_idx` (`status`),
  ADD KEY `half_day_manager_idx` (`manager_id`);

--
-- Indexes for table `interviews`
--
ALTER TABLE `interviews`
  ADD PRIMARY KEY (`id`),
  ADD KEY `interviews_candidate_id_index` (`candidate_id`),
  ADD KEY `interviews_interviewer_id_index` (`interviewer_id`),
  ADD KEY `interviews_scheduled_at_index` (`scheduled_at`),
  ADD KEY `interviews_status_index` (`status`),
  ADD KEY `interviews_cancelled_by_idx` (`cancelled_by`),
  ADD KEY `interviews_scheduled_status_idx` (`scheduled_at`,`status`);

--
-- Indexes for table `jobs`
--
ALTER TABLE `jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `jobs_queue_index` (`queue`);

--
-- Indexes for table `job_batches`
--
ALTER TABLE `job_batches`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `leave_balances`
--
ALTER TABLE `leave_balances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `lb_period_unique` (`user_id`,`leave_type`,`accrual_period`),
  ADD KEY `leave_balances_user_id_index` (`user_id`),
  ADD KEY `leave_balances_leave_type_index` (`leave_type`),
  ADD KEY `leave_balances_reference_id_reference_type_index` (`reference_id`,`reference_type`),
  ADD KEY `leave_balances_adjusted_by_foreign` (`adjusted_by`);

--
-- Indexes for table `leave_calendar`
--
ALTER TABLE `leave_calendar`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `leave_calendar_user_id_leave_date_unique` (`user_id`,`leave_date`),
  ADD KEY `leave_calendar_leave_date_index` (`leave_date`),
  ADD KEY `leave_calendar_is_approved_index` (`is_approved`),
  ADD KEY `leave_calendar_leave_request_id_foreign` (`leave_request_id`);

--
-- Indexes for table `leave_configs`
--
ALTER TABLE `leave_configs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `leave_configs_leave_type_unique` (`leave_type`),
  ADD KEY `leave_configs_updated_by_foreign` (`updated_by`);

--
-- Indexes for table `leave_reasons`
--
ALTER TABLE `leave_reasons`
  ADD PRIMARY KEY (`id`),
  ADD KEY `leave_reasons_type_active_idx` (`leave_type`,`is_active`),
  ADD KEY `leave_reasons_sort_idx` (`sort_order`),
  ADD KEY `leave_reasons_created_by_fk` (`created_by`);

--
-- Indexes for table `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `leave_requests_user_id_index` (`user_id`),
  ADD KEY `leave_requests_start_date_index` (`start_date`),
  ADD KEY `leave_requests_end_date_index` (`end_date`),
  ADD KEY `leave_requests_status_index` (`status`),
  ADD KEY `leave_requests_leave_type_index` (`leave_type`),
  ADD KEY `leave_requests_approved_by_foreign` (`approved_by`);

--
-- Indexes for table `login_otps`
--
ALTER TABLE `login_otps`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `login_otps_challenge_token_unique` (`challenge_token`),
  ADD KEY `login_otps_user_id_index` (`user_id`),
  ADD KEY `login_otps_expires_at_index` (`expires_at`),
  ADD KEY `login_otps_consumed_at_index` (`consumed_at`);

--
-- Indexes for table `meetings`
--
ALTER TABLE `meetings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `meetings_start_time_index` (`start_time`),
  ADD KEY `meetings_end_time_index` (`end_time`),
  ADD KEY `meetings_status_index` (`status`),
  ADD KEY `meetings_created_by_index` (`created_by`),
  ADD KEY `meetings_start_status_idx` (`start_time`,`status`);

--
-- Indexes for table `meeting_attendance`
--
ALTER TABLE `meeting_attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `meeting_attendance_meeting_id_user_id_unique` (`meeting_id`,`user_id`),
  ADD KEY `meeting_attendance_meeting_id_index` (`meeting_id`),
  ADD KEY `meeting_attendance_user_id_index` (`user_id`),
  ADD KEY `meeting_attendance_check_in_time_index` (`check_in_time`),
  ADD KEY `meeting_attendance_is_late_index` (`is_late`),
  ADD KEY `meeting_attendance_override_by_foreign` (`override_by`);

--
-- Indexes for table `migrations`
--
ALTER TABLE `migrations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `model_has_permissions`
--
ALTER TABLE `model_has_permissions`
  ADD PRIMARY KEY (`permission_id`,`model_id`,`model_type`),
  ADD KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`);

--
-- Indexes for table `model_has_roles`
--
ALTER TABLE `model_has_roles`
  ADD PRIMARY KEY (`role_id`,`model_id`,`model_type`),
  ADD KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `notifications_user_id_index` (`user_id`),
  ADD KEY `notifications_type_index` (`type`),
  ADD KEY `notifications_is_read_index` (`is_read`),
  ADD KEY `notifications_expires_at_index` (`expires_at`),
  ADD KEY `notifications_reference_id_reference_type_index` (`reference_id`,`reference_type`),
  ADD KEY `notifications_channel_idx` (`channel`),
  ADD KEY `notifications_category_idx` (`category`),
  ADD KEY `notifications_group_key_idx` (`group_key`);

--
-- Indexes for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `notification_preferences_user_category_unique` (`user_id`,`category`),
  ADD KEY `notification_preferences_user_id_idx` (`user_id`);

--
-- Indexes for table `offers`
--
ALTER TABLE `offers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `offers_candidate_id_index` (`candidate_id`),
  ADD KEY `offers_status_index` (`status`),
  ADD KEY `offers_expiry_date_index` (`expiry_date`),
  ADD KEY `offers_created_by_foreign` (`created_by`),
  ADD KEY `offers_manager_id_idx` (`manager_id`),
  ADD KEY `offers_withdrawn_by_idx` (`withdrawn_by`),
  ADD KEY `offers_status_expiry_idx` (`status`,`expiry_date`);

--
-- Indexes for table `overtime_authorizations`
--
ALTER TABLE `overtime_authorizations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `oa_user_month_status_idx` (`user_id`,`month_year`,`status`),
  ADD KEY `oa_status_idx` (`status`),
  ADD KEY `oa_project_fk` (`project_id`),
  ADD KEY `oa_requested_by_fk` (`requested_by`),
  ADD KEY `oa_approved_by_fk` (`approved_by`);

--
-- Indexes for table `passkeys`
--
ALTER TABLE `passkeys`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `passkeys_credential_id_unique` (`credential_id`),
  ADD KEY `passkeys_user_id_index` (`user_id`);

--
-- Indexes for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD PRIMARY KEY (`email`);

--
-- Indexes for table `payroll_sync_logs`
--
ALTER TABLE `payroll_sync_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `payroll_sync_logs_month_year_idx` (`month_year`),
  ADD KEY `payroll_sync_logs_status_idx` (`status`),
  ADD KEY `payroll_sync_logs_initiated_by_fk` (`initiated_by`);

--
-- Indexes for table `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`);

--
-- Indexes for table `personal_access_tokens`
--
ALTER TABLE `personal_access_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  ADD KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  ADD KEY `personal_access_tokens_expires_at_index` (`expires_at`);

--
-- Indexes for table `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `projects_project_code_unique` (`project_code`),
  ADD KEY `projects_client_id_index` (`client_id`),
  ADD KEY `projects_project_code_index` (`project_code`),
  ADD KEY `projects_project_manager_id_index` (`project_manager_id`),
  ADD KEY `projects_status_index` (`status`);

--
-- Indexes for table `project_assignments`
--
ALTER TABLE `project_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `project_assignments_project_id_user_id_assigned_date_unique` (`project_id`,`user_id`,`assigned_date`),
  ADD KEY `project_assignments_project_id_index` (`project_id`),
  ADD KEY `project_assignments_user_id_index` (`user_id`),
  ADD KEY `project_assignments_is_active_index` (`is_active`);

--
-- Indexes for table `project_change_requests`
--
ALTER TABLE `project_change_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pcr_user_status_idx` (`user_id`,`status`),
  ADD KEY `pcr_current_project_fk` (`current_project_id`),
  ADD KEY `pcr_target_project_fk` (`target_project_id`),
  ADD KEY `pcr_reviewed_by_fk` (`reviewed_by`);

--
-- Indexes for table `pr_timesheets`
--
ALTER TABLE `pr_timesheets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `pr_timesheets_user_month_unique` (`user_id`,`month_year`),
  ADD KEY `pr_timesheets_user_id_index` (`user_id`),
  ADD KEY `pr_timesheets_month_year_index` (`month_year`),
  ADD KEY `pr_timesheets_status_index` (`status`),
  ADD KEY `pr_timesheets_level1_approver_id_index` (`level1_approver_id`),
  ADD KEY `pr_timesheets_level2_approver_id_index` (`level2_approver_id`);

--
-- Indexes for table `ps_timesheets`
--
ALTER TABLE `ps_timesheets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ps_timesheets_user_month_unique` (`user_id`,`month_year`),
  ADD KEY `ps_timesheets_user_id_index` (`user_id`),
  ADD KEY `ps_timesheets_month_year_index` (`month_year`),
  ADD KEY `ps_timesheets_status_index` (`status`),
  ADD KEY `ps_timesheets_client_manager_id_foreign` (`client_manager_id`);

--
-- Indexes for table `public_holidays`
--
ALTER TABLE `public_holidays`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `holiday_date` (`holiday_date`);

--
-- Indexes for table `qr_login_challenges`
--
ALTER TABLE `qr_login_challenges`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `qr_login_challenges_challenge_unique` (`challenge`),
  ADD KEY `qr_login_challenges_user_id_index` (`user_id`),
  ADD KEY `qr_login_challenges_status_index` (`status`),
  ADD KEY `qr_login_challenges_expires_at_index` (`expires_at`),
  ADD KEY `qr_login_challenges_approved_by_foreign` (`approved_by_id`);

--
-- Indexes for table `report_exports`
--
ALTER TABLE `report_exports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `report_exports_user_idx` (`user_id`),
  ADD KEY `report_exports_type_idx` (`report_type`);

--
-- Indexes for table `requisitions`
--
ALTER TABLE `requisitions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `requisitions_requisition_code_unique` (`requisition_code`),
  ADD KEY `requisitions_requisition_code_index` (`requisition_code`),
  ADD KEY `requisitions_department_index` (`department`),
  ADD KEY `requisitions_status_index` (`status`),
  ADD KEY `requisitions_created_by_index` (`created_by`),
  ADD KEY `requisitions_approved_by_foreign` (`approved_by`),
  ADD KEY `requisitions_hiring_manager_idx` (`hiring_manager_id`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `roles_name_guard_name_unique` (`name`,`guard_name`),
  ADD KEY `roles_team_foreign_key_index` (`team_foreign_key`);

--
-- Indexes for table `role_has_permissions`
--
ALTER TABLE `role_has_permissions`
  ADD PRIMARY KEY (`permission_id`,`role_id`),
  ADD KEY `role_has_permissions_role_id_foreign` (`role_id`);

--
-- Indexes for table `saved_reports`
--
ALTER TABLE `saved_reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `saved_reports_user_idx` (`user_id`),
  ADD KEY `saved_reports_type_idx` (`report_type`);

--
-- Indexes for table `service_types`
--
ALTER TABLE `service_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `service_types_service_code_unique` (`service_code`);

--
-- Indexes for table `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sessions_user_id_index` (`user_id`),
  ADD KEY `sessions_last_activity_index` (`last_activity`);

--
-- Indexes for table `system_configs`
--
ALTER TABLE `system_configs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `system_configs_config_key_unique` (`config_key`),
  ADD KEY `system_configs_config_key_index` (`config_key`),
  ADD KEY `system_configs_updated_by_foreign` (`updated_by`);

--
-- Indexes for table `timesheet_configs`
--
ALTER TABLE `timesheet_configs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `timesheet_configs_scope_key_unique` (`scope_key`),
  ADD KEY `timesheet_configs_lookup_idx` (`employee_type`,`service_type`),
  ADD KEY `timesheet_configs_updated_by_fk` (`updated_by`),
  ADD KEY `timesheet_configs_client_id_foreign` (`client_id`);

--
-- Indexes for table `timesheet_details`
--
ALTER TABLE `timesheet_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `timesheet_details_work_date_index` (`work_date`),
  ADD KEY `timesheet_details_project_id_index` (`project_id`),
  ADD KEY `ts_details_parent_id_parent_type_idx` (`timesheet_parent_id`,`timesheet_parent_type`),
  ADD KEY `td_parent_entry_type_idx` (`timesheet_parent_type`,`timesheet_parent_id`,`entry_type`);

--
-- Indexes for table `two_factor_auth`
--
ALTER TABLE `two_factor_auth`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `two_factor_auth_user_id_unique` (`user_id`),
  ADD KEY `two_factor_auth_user_id_index` (`user_id`),
  ADD KEY `two_factor_auth_is_enabled_index` (`is_enabled`);

--
-- Indexes for table `uat_sessions`
--
ALTER TABLE `uat_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `uat_sessions_tester_id_idx` (`tester_id`),
  ADD KEY `uat_sessions_status_idx` (`status`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `users_email_unique` (`email`),
  ADD UNIQUE KEY `users_employee_number_unique` (`employee_number`),
  ADD KEY `users_employee_number_index` (`employee_number`),
  ADD KEY `users_email_index` (`email`),
  ADD KEY `users_role_index` (`role`),
  ADD KEY `users_employee_type_index` (`employee_type`),
  ADD KEY `users_service_type_index` (`service_type`),
  ADD KEY `users_manager_id_index` (`manager_id`),
  ADD KEY `users_client_id_index` (`client_id`),
  ADD KEY `users_project_id_index` (`project_id`),
  ADD KEY `users_is_active_index` (`is_active`),
  ADD KEY `users_hire_date_index` (`hire_date`),
  ADD KEY `users_termination_date_index` (`termination_date`),
  ADD KEY `users_last_login_at_index` (`last_login_at`),
  ADD KEY `users_employee_sequence_index` (`employee_sequence`),
  ADD KEY `users_pending_company_email_index` (`pending_company_email`),
  ADD KEY `fk_users_replacement_manager` (`replacement_manager_id`),
  ADD KEY `users_timesheet_config_fk` (`timesheet_config_id`);

--
-- Indexes for table `webhooks`
--
ALTER TABLE `webhooks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `webhooks_is_active_idx` (`is_active`),
  ADD KEY `webhooks_created_by_idx` (`created_by`);

--
-- Indexes for table `webhook_logs`
--
ALTER TABLE `webhook_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `webhook_logs_webhook_id_idx` (`webhook_id`),
  ADD KEY `webhook_logs_event_idx` (`event`),
  ADD KEY `webhook_logs_status_idx` (`status`),
  ADD KEY `webhook_logs_created_at_idx` (`created_at`);

--
-- Indexes for table `workflow_configs`
--
ALTER TABLE `workflow_configs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_wf_config_type` (`workflow_type`),
  ADD KEY `fk_wf_config_updated_by` (`updated_by`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `approval_delegations`
--
ALTER TABLE `approval_delegations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `assets`
--
ALTER TABLE `assets`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `asset_custody_history`
--
ALTER TABLE `asset_custody_history`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=125;

--
-- AUTO_INCREMENT for table `calendar_connections`
--
ALTER TABLE `calendar_connections`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `candidates`
--
ALTER TABLE `candidates`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clients`
--
ALTER TABLE `clients`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `client_managers`
--
ALTER TABLE `client_managers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `client_templates`
--
ALTER TABLE `client_templates`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `contracts`
--
ALTER TABLE `contracts`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `dashboard_cache`
--
ALTER TABLE `dashboard_cache`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `documents`
--
ALTER TABLE `documents`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `employee_onboarding_items`
--
ALTER TABLE `employee_onboarding_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `employee_types`
--
ALTER TABLE `employee_types`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `failed_jobs`
--
ALTER TABLE `failed_jobs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `half_day_notices`
--
ALTER TABLE `half_day_notices`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `interviews`
--
ALTER TABLE `interviews`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `jobs`
--
ALTER TABLE `jobs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `leave_balances`
--
ALTER TABLE `leave_balances`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=59;

--
-- AUTO_INCREMENT for table `leave_calendar`
--
ALTER TABLE `leave_calendar`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `leave_configs`
--
ALTER TABLE `leave_configs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `leave_reasons`
--
ALTER TABLE `leave_reasons`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=39;

--
-- AUTO_INCREMENT for table `leave_requests`
--
ALTER TABLE `leave_requests`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `login_otps`
--
ALTER TABLE `login_otps`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=44;

--
-- AUTO_INCREMENT for table `meetings`
--
ALTER TABLE `meetings`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `meeting_attendance`
--
ALTER TABLE `meeting_attendance`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `migrations`
--
ALTER TABLE `migrations`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=280;

--
-- AUTO_INCREMENT for table `offers`
--
ALTER TABLE `offers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `overtime_authorizations`
--
ALTER TABLE `overtime_authorizations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `passkeys`
--
ALTER TABLE `passkeys`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `payroll_sync_logs`
--
ALTER TABLE `payroll_sync_logs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=42;

--
-- AUTO_INCREMENT for table `personal_access_tokens`
--
ALTER TABLE `personal_access_tokens`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `projects`
--
ALTER TABLE `projects`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `project_assignments`
--
ALTER TABLE `project_assignments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `project_change_requests`
--
ALTER TABLE `project_change_requests`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `pr_timesheets`
--
ALTER TABLE `pr_timesheets`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `ps_timesheets`
--
ALTER TABLE `ps_timesheets`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `public_holidays`
--
ALTER TABLE `public_holidays`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `qr_login_challenges`
--
ALTER TABLE `qr_login_challenges`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `report_exports`
--
ALTER TABLE `report_exports`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `requisitions`
--
ALTER TABLE `requisitions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `saved_reports`
--
ALTER TABLE `saved_reports`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `service_types`
--
ALTER TABLE `service_types`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `system_configs`
--
ALTER TABLE `system_configs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=47;

--
-- AUTO_INCREMENT for table `timesheet_configs`
--
ALTER TABLE `timesheet_configs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `timesheet_details`
--
ALTER TABLE `timesheet_details`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `two_factor_auth`
--
ALTER TABLE `two_factor_auth`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `uat_sessions`
--
ALTER TABLE `uat_sessions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `webhooks`
--
ALTER TABLE `webhooks`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `webhook_logs`
--
ALTER TABLE `webhook_logs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `workflow_configs`
--
ALTER TABLE `workflow_configs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `approval_delegations`
--
ALTER TABLE `approval_delegations`
  ADD CONSTRAINT `fk_app_deleg_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_app_deleg_delegate` FOREIGN KEY (`delegate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_app_deleg_orig_approver` FOREIGN KEY (`original_approver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `assets`
--
ALTER TABLE `assets`
  ADD CONSTRAINT `assets_current_assignee_id_foreign` FOREIGN KEY (`current_assignee_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `asset_custody_history`
--
ALTER TABLE `asset_custody_history`
  ADD CONSTRAINT `asset_custody_history_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `asset_custody_history_assigned_to_id_foreign` FOREIGN KEY (`assigned_to_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `asset_custody_history_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `calendar_connections`
--
ALTER TABLE `calendar_connections`
  ADD CONSTRAINT `calendar_connections_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `candidates`
--
ALTER TABLE `candidates`
  ADD CONSTRAINT `candidates_hired_employee_id_foreign` FOREIGN KEY (`hired_employee_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `candidates_requisition_id_foreign` FOREIGN KEY (`requisition_id`) REFERENCES `requisitions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `clients`
--
ALTER TABLE `clients`
  ADD CONSTRAINT `clients_template_id_foreign` FOREIGN KEY (`template_id`) REFERENCES `client_templates` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `client_managers`
--
ALTER TABLE `client_managers`
  ADD CONSTRAINT `client_managers_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `client_templates`
--
ALTER TABLE `client_templates`
  ADD CONSTRAINT `client_templates_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `client_templates_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `contracts`
--
ALTER TABLE `contracts`
  ADD CONSTRAINT `contracts_parent_contract_id_fk` FOREIGN KEY (`parent_contract_id`) REFERENCES `contracts` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `contracts_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `contracts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `dashboard_cache`
--
ALTER TABLE `dashboard_cache`
  ADD CONSTRAINT `dashboard_cache_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `employee_onboarding_items`
--
ALTER TABLE `employee_onboarding_items`
  ADD CONSTRAINT `eoi_completed_by_fk` FOREIGN KEY (`completed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `eoi_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `half_day_notices`
--
ALTER TABLE `half_day_notices`
  ADD CONSTRAINT `half_day_manager_fk` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `half_day_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `interviews`
--
ALTER TABLE `interviews`
  ADD CONSTRAINT `interviews_candidate_id_foreign` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `interviews_interviewer_id_foreign` FOREIGN KEY (`interviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `leave_balances`
--
ALTER TABLE `leave_balances`
  ADD CONSTRAINT `leave_balances_adjusted_by_foreign` FOREIGN KEY (`adjusted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `leave_balances_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `leave_calendar`
--
ALTER TABLE `leave_calendar`
  ADD CONSTRAINT `leave_calendar_leave_request_id_foreign` FOREIGN KEY (`leave_request_id`) REFERENCES `leave_requests` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `leave_calendar_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `leave_configs`
--
ALTER TABLE `leave_configs`
  ADD CONSTRAINT `leave_configs_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `leave_reasons`
--
ALTER TABLE `leave_reasons`
  ADD CONSTRAINT `leave_reasons_created_by_fk` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD CONSTRAINT `leave_requests_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `leave_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `login_otps`
--
ALTER TABLE `login_otps`
  ADD CONSTRAINT `login_otps_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `meetings`
--
ALTER TABLE `meetings`
  ADD CONSTRAINT `meetings_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `meeting_attendance`
--
ALTER TABLE `meeting_attendance`
  ADD CONSTRAINT `meeting_attendance_meeting_id_foreign` FOREIGN KEY (`meeting_id`) REFERENCES `meetings` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `meeting_attendance_override_by_foreign` FOREIGN KEY (`override_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `meeting_attendance_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `model_has_permissions`
--
ALTER TABLE `model_has_permissions`
  ADD CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `model_has_roles`
--
ALTER TABLE `model_has_roles`
  ADD CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  ADD CONSTRAINT `notification_preferences_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `offers`
--
ALTER TABLE `offers`
  ADD CONSTRAINT `offers_candidate_id_foreign` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `offers_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `overtime_authorizations`
--
ALTER TABLE `overtime_authorizations`
  ADD CONSTRAINT `oa_approved_by_fk` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `oa_project_fk` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `oa_requested_by_fk` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `oa_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `passkeys`
--
ALTER TABLE `passkeys`
  ADD CONSTRAINT `passkeys_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payroll_sync_logs`
--
ALTER TABLE `payroll_sync_logs`
  ADD CONSTRAINT `payroll_sync_logs_initiated_by_fk` FOREIGN KEY (`initiated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `projects_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `projects_project_manager_id_foreign` FOREIGN KEY (`project_manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `project_assignments`
--
ALTER TABLE `project_assignments`
  ADD CONSTRAINT `project_assignments_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `project_assignments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `project_change_requests`
--
ALTER TABLE `project_change_requests`
  ADD CONSTRAINT `pcr_current_project_fk` FOREIGN KEY (`current_project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pcr_reviewed_by_fk` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pcr_target_project_fk` FOREIGN KEY (`target_project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pcr_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `pr_timesheets`
--
ALTER TABLE `pr_timesheets`
  ADD CONSTRAINT `pr_timesheets_level1_approver_id_foreign` FOREIGN KEY (`level1_approver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pr_timesheets_level2_approver_id_foreign` FOREIGN KEY (`level2_approver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pr_timesheets_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `ps_timesheets`
--
ALTER TABLE `ps_timesheets`
  ADD CONSTRAINT `ps_timesheets_client_manager_id_foreign` FOREIGN KEY (`client_manager_id`) REFERENCES `client_managers` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `ps_timesheets_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `qr_login_challenges`
--
ALTER TABLE `qr_login_challenges`
  ADD CONSTRAINT `qr_login_challenges_approved_by_foreign` FOREIGN KEY (`approved_by_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `qr_login_challenges_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `report_exports`
--
ALTER TABLE `report_exports`
  ADD CONSTRAINT `report_exports_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `requisitions`
--
ALTER TABLE `requisitions`
  ADD CONSTRAINT `requisitions_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `requisitions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `role_has_permissions`
--
ALTER TABLE `role_has_permissions`
  ADD CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `saved_reports`
--
ALTER TABLE `saved_reports`
  ADD CONSTRAINT `saved_reports_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `system_configs`
--
ALTER TABLE `system_configs`
  ADD CONSTRAINT `system_configs_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `timesheet_configs`
--
ALTER TABLE `timesheet_configs`
  ADD CONSTRAINT `timesheet_configs_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `timesheet_configs_updated_by_fk` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `timesheet_details`
--
ALTER TABLE `timesheet_details`
  ADD CONSTRAINT `timesheet_details_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `two_factor_auth`
--
ALTER TABLE `two_factor_auth`
  ADD CONSTRAINT `two_factor_auth_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `uat_sessions`
--
ALTER TABLE `uat_sessions`
  ADD CONSTRAINT `uat_sessions_tester_id_fk` FOREIGN KEY (`tester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_replacement_manager` FOREIGN KEY (`replacement_manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `users_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `users_manager_id_foreign` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `users_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `users_timesheet_config_fk` FOREIGN KEY (`timesheet_config_id`) REFERENCES `timesheet_configs` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `webhooks`
--
ALTER TABLE `webhooks`
  ADD CONSTRAINT `webhooks_created_by_fk` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `webhook_logs`
--
ALTER TABLE `webhook_logs`
  ADD CONSTRAINT `webhook_logs_webhook_id_fk` FOREIGN KEY (`webhook_id`) REFERENCES `webhooks` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `workflow_configs`
--
ALTER TABLE `workflow_configs`
  ADD CONSTRAINT `fk_wf_config_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

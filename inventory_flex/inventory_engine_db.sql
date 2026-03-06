-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Mar 06, 2026 at 07:17 AM
-- Server version: 9.1.0
-- PHP Version: 8.3.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `inventory_engine_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `api_clients`
--

DROP TABLE IF EXISTS `api_clients`;
CREATE TABLE IF NOT EXISTS `api_clients` (
  `client_id` int NOT NULL AUTO_INCREMENT,
  `client_name` varchar(100) NOT NULL,
  `api_key_hash` varchar(255) NOT NULL,
  `status` enum('active','suspended') NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `api_clients`
--

INSERT INTO `api_clients` (`client_id`, `client_name`, `api_key_hash`, `status`, `created_at`) VALUES
(1, 'Main Brach', '$2y$10$Vtjae5dSqmXoUowagR9.Z.pf7yxNvHTjuAuERk5dMupCvdiUhIN7O', 'active', '2026-03-05 03:54:48');

-- --------------------------------------------------------

--
-- Table structure for table `bom_mappings`
--

DROP TABLE IF EXISTS `bom_mappings`;
CREATE TABLE IF NOT EXISTS `bom_mappings` (
  `mapping_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `external_product_id` varchar(100) NOT NULL,
  `external_variant_id` varchar(100) DEFAULT NULL,
  `item_id` int NOT NULL,
  `quantity_needed` decimal(10,4) NOT NULL,
  `yield_percent` decimal(5,2) NOT NULL DEFAULT '100.00',
  PRIMARY KEY (`mapping_id`),
  KEY `client_id` (`client_id`),
  KEY `external_lookup` (`external_product_id`,`external_variant_id`),
  KEY `fk_bom_item` (`item_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `bom_mappings`
--

INSERT INTO `bom_mappings` (`mapping_id`, `client_id`, `external_product_id`, `external_variant_id`, `item_id`, `quantity_needed`, `yield_percent`) VALUES
(2, 1, 'PROD-001', NULL, 1, 200.0000, 100.00);

-- --------------------------------------------------------

--
-- Table structure for table `inv_batches`
--

DROP TABLE IF EXISTS `inv_batches`;
CREATE TABLE IF NOT EXISTS `inv_batches` (
  `batch_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `item_id` int NOT NULL,
  `po_id` int DEFAULT NULL,
  `qty_initial` decimal(10,4) NOT NULL,
  `qty_remaining` decimal(10,4) NOT NULL,
  `landed_cost` decimal(10,4) NOT NULL,
  `expiry_date` date DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`batch_id`),
  KEY `client_id` (`client_id`),
  KEY `branch_id` (`branch_id`),
  KEY `item_id` (`item_id`),
  KEY `po_id` (`po_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inv_branches`
--

DROP TABLE IF EXISTS `inv_branches`;
CREATE TABLE IF NOT EXISTS `inv_branches` (
  `branch_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `branch_name` varchar(100) NOT NULL,
  `is_hq` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`branch_id`),
  KEY `client_id` (`client_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `inv_branches`
--

INSERT INTO `inv_branches` (`branch_id`, `client_id`, `branch_name`, `is_hq`, `created_at`) VALUES
(1, 1, 'Main Branch', 1, '2026-03-06 05:59:36');

-- --------------------------------------------------------

--
-- Table structure for table `inv_branch_stock`
--

DROP TABLE IF EXISTS `inv_branch_stock`;
CREATE TABLE IF NOT EXISTS `inv_branch_stock` (
  `stock_id` int NOT NULL AUTO_INCREMENT,
  `branch_id` int NOT NULL,
  `item_id` int NOT NULL,
  `stock_level` decimal(10,4) NOT NULL DEFAULT '0.0000',
  `reorder_level` decimal(10,4) NOT NULL DEFAULT '0.0000',
  `last_updated` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`stock_id`),
  UNIQUE KEY `unique_branch_item` (`branch_id`,`item_id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `inv_branch_stock`
--

INSERT INTO `inv_branch_stock` (`stock_id`, `branch_id`, `item_id`, `stock_level`, `reorder_level`, `last_updated`) VALUES
(1, 1, 1, 0.0000, 5.0000, '2026-03-06 05:59:36'),
(2, 1, 2, 5000.0000, 10.0000, '2026-03-06 06:13:59');

-- --------------------------------------------------------

--
-- Table structure for table `inv_categories`
--

DROP TABLE IF EXISTS `inv_categories`;
CREATE TABLE IF NOT EXISTS `inv_categories` (
  `category_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `name` varchar(100) NOT NULL,
  PRIMARY KEY (`category_id`),
  KEY `client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inv_items`
--

DROP TABLE IF EXISTS `inv_items`;
CREATE TABLE IF NOT EXISTS `inv_items` (
  `item_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `category_id` int DEFAULT NULL,
  `sku` varchar(50) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `type` enum('raw_material','retail','packaging') NOT NULL DEFAULT 'raw_material',
  `unit_of_measure` varchar(20) NOT NULL,
  `requires_expiry` tinyint(1) NOT NULL DEFAULT '0',
  `moving_average_cost` decimal(10,4) NOT NULL DEFAULT '0.0000',
  `status` enum('active','archived') NOT NULL DEFAULT 'active',
  `last_updated` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`item_id`),
  KEY `client_id` (`client_id`),
  KEY `fk_item_cat` (`category_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `inv_items`
--

INSERT INTO `inv_items` (`item_id`, `client_id`, `category_id`, `sku`, `name`, `type`, `unit_of_measure`, `requires_expiry`, `moving_average_cost`, `status`, `last_updated`) VALUES
(1, 1, NULL, '00001', 'Oats Side Almond Milk', 'raw_material', 'ml', 0, 0.7000, 'active', '2026-03-05 05:36:21'),
(2, 1, NULL, '', 'Coffee Beans', 'raw_material', 'grams', 0, 0.1400, 'active', '2026-03-06 06:13:59');

-- --------------------------------------------------------

--
-- Table structure for table `inv_po_items`
--

DROP TABLE IF EXISTS `inv_po_items`;
CREATE TABLE IF NOT EXISTS `inv_po_items` (
  `po_item_id` int NOT NULL AUTO_INCREMENT,
  `po_id` int NOT NULL,
  `item_id` int NOT NULL,
  `qty_ordered` decimal(10,4) NOT NULL,
  `qty_received` decimal(10,4) NOT NULL DEFAULT '0.0000',
  `unit_cost` decimal(10,4) NOT NULL,
  PRIMARY KEY (`po_item_id`),
  KEY `po_id` (`po_id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inv_purchase_orders`
--

DROP TABLE IF EXISTS `inv_purchase_orders`;
CREATE TABLE IF NOT EXISTS `inv_purchase_orders` (
  `po_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `supplier_id` int NOT NULL,
  `po_number` varchar(50) NOT NULL,
  `status` enum('draft','ordered','partially_received','received','cancelled') NOT NULL DEFAULT 'draft',
  `shipping_fee` decimal(10,4) NOT NULL DEFAULT '0.0000',
  `created_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`po_id`),
  KEY `client_id` (`client_id`),
  KEY `branch_id` (`branch_id`),
  KEY `supplier_id` (`supplier_id`),
  KEY `created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inv_stocktakes`
--

DROP TABLE IF EXISTS `inv_stocktakes`;
CREATE TABLE IF NOT EXISTS `inv_stocktakes` (
  `stocktake_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `status` enum('draft','completed') NOT NULL DEFAULT 'draft',
  `created_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`stocktake_id`),
  KEY `client_id` (`client_id`),
  KEY `branch_id` (`branch_id`),
  KEY `created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inv_stocktake_items`
--

DROP TABLE IF EXISTS `inv_stocktake_items`;
CREATE TABLE IF NOT EXISTS `inv_stocktake_items` (
  `st_item_id` int NOT NULL AUTO_INCREMENT,
  `stocktake_id` int NOT NULL,
  `item_id` int NOT NULL,
  `expected_qty` decimal(10,4) NOT NULL,
  `counted_qty` decimal(10,4) DEFAULT NULL,
  `variance` decimal(10,4) DEFAULT NULL,
  PRIMARY KEY (`st_item_id`),
  KEY `stocktake_id` (`stocktake_id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inv_suppliers`
--

DROP TABLE IF EXISTS `inv_suppliers`;
CREATE TABLE IF NOT EXISTS `inv_suppliers` (
  `supplier_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `name` varchar(150) NOT NULL,
  `contact_person` varchar(100) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`supplier_id`),
  KEY `client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inv_transactions`
--

DROP TABLE IF EXISTS `inv_transactions`;
CREATE TABLE IF NOT EXISTS `inv_transactions` (
  `transaction_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `item_id` int NOT NULL,
  `type` enum('RESTOCK','SALE','SPOILAGE','ADJUSTMENT','REFUND','RETURN_TO_SUPPLIER') NOT NULL,
  `quantity_changed` decimal(10,4) NOT NULL,
  `cost_at_transaction` decimal(10,4) NOT NULL DEFAULT '0.0000',
  `external_reference_id` varchar(100) DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`transaction_id`),
  KEY `client_id` (`client_id`),
  KEY `item_id` (`item_id`),
  KEY `external_reference_id` (`external_reference_id`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `inv_transactions`
--

INSERT INTO `inv_transactions` (`transaction_id`, `client_id`, `item_id`, `type`, `quantity_changed`, `cost_at_transaction`, `external_reference_id`, `remarks`, `created_at`) VALUES
(1, 1, 1, 'RESTOCK', 1000.0000, 0.7000, NULL, 'Initial stock upon creation', '2026-03-05 04:03:06'),
(2, 1, 1, 'ADJUSTMENT', 2000.0000, 0.7000, NULL, '', '2026-03-05 05:24:00'),
(3, 1, 1, 'SALE', -400.0000, 0.7000, 'TRX-TEST-59991', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:24:48'),
(4, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-2343', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:05'),
(5, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-94095', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:05'),
(6, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-19225', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:05'),
(7, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-94751', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:05'),
(8, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-37611', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:05'),
(9, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-54209', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:06'),
(10, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-20880', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:06'),
(11, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-32418', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:06'),
(12, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-8683', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:06'),
(13, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-36672', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:06'),
(14, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-15567', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:06'),
(15, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-84757', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:07'),
(16, 1, 1, 'SALE', -200.0000, 0.7000, 'TRX-TEST-42218', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:25:07'),
(17, 1, 1, 'ADJUSTMENT', 10000.0000, 0.7000, NULL, 'Restock', '2026-03-05 05:35:06'),
(18, 1, 1, 'SALE', -2000.0000, 0.7000, 'TRX-TEST-15939', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:35:56'),
(19, 1, 1, 'SALE', -8000.0000, 0.7000, 'TRX-TEST-84', 'Auto-deduction for POS sale: PROD-001', '2026-03-05 05:36:21'),
(20, 1, 2, 'RESTOCK', 5000.0000, 0.1400, NULL, 'Initial stock upon creation', '2026-03-06 06:13:59');

-- --------------------------------------------------------

--
-- Table structure for table `inv_transfers`
--

DROP TABLE IF EXISTS `inv_transfers`;
CREATE TABLE IF NOT EXISTS `inv_transfers` (
  `transfer_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `from_branch_id` int NOT NULL,
  `to_branch_id` int NOT NULL,
  `status` enum('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
  `created_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`transfer_id`),
  KEY `client_id` (`client_id`),
  KEY `from_branch_id` (`from_branch_id`),
  KEY `to_branch_id` (`to_branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inv_transfer_items`
--

DROP TABLE IF EXISTS `inv_transfer_items`;
CREATE TABLE IF NOT EXISTS `inv_transfer_items` (
  `transfer_item_id` int NOT NULL AUTO_INCREMENT,
  `transfer_id` int NOT NULL,
  `item_id` int NOT NULL,
  `qty` decimal(10,4) NOT NULL,
  PRIMARY KEY (`transfer_item_id`),
  KEY `transfer_id` (`transfer_id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `processed_webhooks`
--

DROP TABLE IF EXISTS `processed_webhooks`;
CREATE TABLE IF NOT EXISTS `processed_webhooks` (
  `webhook_id` varchar(100) NOT NULL,
  `client_id` int NOT NULL,
  `status` enum('processed','failed') NOT NULL,
  `processed_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`webhook_id`,`client_id`),
  KEY `fk_webhook_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `processed_webhooks`
--

INSERT INTO `processed_webhooks` (`webhook_id`, `client_id`, `status`, `processed_at`) VALUES
('TRX-TEST-10932', 1, 'processed', '2026-03-05 05:24:06'),
('TRX-TEST-14081', 1, 'processed', '2026-03-05 05:22:52'),
('TRX-TEST-15567', 1, 'processed', '2026-03-05 05:25:06'),
('TRX-TEST-15939', 1, 'processed', '2026-03-05 05:35:56'),
('TRX-TEST-15972', 1, 'processed', '2026-03-05 05:22:36'),
('TRX-TEST-16228', 1, 'processed', '2026-03-05 05:24:07'),
('TRX-TEST-18037', 1, 'processed', '2026-03-05 05:22:51'),
('TRX-TEST-19225', 1, 'processed', '2026-03-05 05:25:05'),
('TRX-TEST-20880', 1, 'processed', '2026-03-05 05:25:06'),
('TRX-TEST-2343', 1, 'processed', '2026-03-05 05:25:05'),
('TRX-TEST-25102', 1, 'processed', '2026-03-05 05:22:52'),
('TRX-TEST-29361', 1, 'processed', '2026-03-05 05:22:50'),
('TRX-TEST-32418', 1, 'processed', '2026-03-05 05:25:06'),
('TRX-TEST-33682', 1, 'processed', '2026-03-05 05:22:37'),
('TRX-TEST-33692', 1, 'processed', '2026-03-05 05:22:37'),
('TRX-TEST-34021', 1, 'processed', '2026-03-05 05:24:07'),
('TRX-TEST-35189', 1, 'processed', '2026-03-05 05:22:51'),
('TRX-TEST-35505', 1, 'processed', '2026-03-05 05:24:06'),
('TRX-TEST-36672', 1, 'processed', '2026-03-05 05:25:06'),
('TRX-TEST-37611', 1, 'processed', '2026-03-05 05:25:05'),
('TRX-TEST-41349', 1, 'processed', '2026-03-05 05:22:35'),
('TRX-TEST-42218', 1, 'processed', '2026-03-05 05:25:07'),
('TRX-TEST-45622', 1, 'processed', '2026-03-05 05:22:51'),
('TRX-TEST-50014', 1, 'processed', '2026-03-05 05:24:07'),
('TRX-TEST-53547', 1, 'processed', '2026-03-05 05:22:51'),
('TRX-TEST-54104', 1, 'processed', '2026-03-05 05:22:37'),
('TRX-TEST-54209', 1, 'processed', '2026-03-05 05:25:06'),
('TRX-TEST-54390', 1, 'processed', '2026-03-05 05:22:35'),
('TRX-TEST-55310', 1, 'processed', '2026-03-05 05:22:35'),
('TRX-TEST-56023', 1, 'processed', '2026-03-05 05:22:50'),
('TRX-TEST-58121', 1, 'processed', '2026-03-05 05:24:07'),
('TRX-TEST-58606', 1, 'processed', '2026-03-05 05:22:50'),
('TRX-TEST-59991', 1, 'processed', '2026-03-05 05:24:48'),
('TRX-TEST-60443', 1, 'processed', '2026-03-05 05:22:51'),
('TRX-TEST-61590', 1, 'processed', '2026-03-05 05:22:50'),
('TRX-TEST-62223', 1, 'processed', '2026-03-05 05:24:07'),
('TRX-TEST-63865', 1, 'processed', '2026-03-05 05:22:37'),
('TRX-TEST-63968', 1, 'processed', '2026-03-05 05:22:36'),
('TRX-TEST-63973', 1, 'processed', '2026-03-05 05:22:36'),
('TRX-TEST-64346', 1, 'processed', '2026-03-05 05:22:36'),
('TRX-TEST-64659', 1, 'processed', '2026-03-05 05:22:35'),
('TRX-TEST-65239', 1, 'processed', '2026-03-05 05:22:52'),
('TRX-TEST-71464', 1, 'processed', '2026-03-05 05:22:37'),
('TRX-TEST-72708', 1, 'processed', '2026-03-05 05:22:36'),
('TRX-TEST-72914', 1, 'processed', '2026-03-05 05:22:50'),
('TRX-TEST-74561', 1, 'processed', '2026-03-05 05:22:33'),
('TRX-TEST-77053', 1, 'processed', '2026-03-05 05:22:50'),
('TRX-TEST-80372', 1, 'processed', '2026-03-05 05:22:51'),
('TRX-TEST-84', 1, 'processed', '2026-03-05 05:36:21'),
('TRX-TEST-84757', 1, 'processed', '2026-03-05 05:25:07'),
('TRX-TEST-84836', 1, 'processed', '2026-03-05 05:24:06'),
('TRX-TEST-84936', 1, 'processed', '2026-03-05 05:22:38'),
('TRX-TEST-85826', 1, 'processed', '2026-03-05 05:22:35'),
('TRX-TEST-8683', 1, 'processed', '2026-03-05 05:25:06'),
('TRX-TEST-86919', 1, 'processed', '2026-03-05 05:24:06'),
('TRX-TEST-90366', 1, 'processed', '2026-03-05 05:22:36'),
('TRX-TEST-91715', 1, 'processed', '2026-03-05 05:24:06'),
('TRX-TEST-92242', 1, 'processed', '2026-03-05 05:22:37'),
('TRX-TEST-93382', 1, 'processed', '2026-03-05 05:22:38'),
('TRX-TEST-94095', 1, 'processed', '2026-03-05 05:25:05'),
('TRX-TEST-94751', 1, 'processed', '2026-03-05 05:25:05'),
('TRX-TEST-94852', 1, 'processed', '2026-03-05 05:22:36'),
('TRX-TEST-98020', 1, 'processed', '2026-03-05 05:22:35');

-- --------------------------------------------------------

--
-- Table structure for table `system_audit_logs`
--

DROP TABLE IF EXISTS `system_audit_logs`;
CREATE TABLE IF NOT EXISTS `system_audit_logs` (
  `log_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `admin_id` int NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `target_table` varchar(50) NOT NULL,
  `target_id` int NOT NULL,
  `old_values` json DEFAULT NULL,
  `new_values` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  KEY `client_id` (`client_id`),
  KEY `admin_id` (`admin_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `system_audit_logs`
--

INSERT INTO `system_audit_logs` (`log_id`, `client_id`, `admin_id`, `action_type`, `target_table`, `target_id`, `old_values`, `new_values`, `created_at`) VALUES
(1, 1, 1, 'CREATE', 'inv_items', 2, NULL, NULL, '2026-03-06 06:13:59');

-- --------------------------------------------------------

--
-- Table structure for table `web_admins`
--

DROP TABLE IF EXISTS `web_admins`;
CREATE TABLE IF NOT EXISTS `web_admins` (
  `admin_id` int NOT NULL AUTO_INCREMENT,
  `client_id` int NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('global_admin','branch_manager') NOT NULL DEFAULT 'global_admin',
  `branch_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`admin_id`),
  UNIQUE KEY `username` (`username`),
  KEY `fk_admin_tenant` (`client_id`),
  KEY `fk_admin_branch` (`branch_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `web_admins`
--

INSERT INTO `web_admins` (`admin_id`, `client_id`, `username`, `password_hash`, `role`, `branch_id`, `created_at`) VALUES
(1, 1, 'Hansifies', '$2y$10$0NyfBoXmLUPXlD3noNxB0OW6sxiL/JwAuNC6LrR4mkcJGRiMxfzCK', 'global_admin', NULL, '2026-03-05 03:54:48');

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bom_mappings`
--
ALTER TABLE `bom_mappings`
  ADD CONSTRAINT `fk_bom_client` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_bom_item` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_batches`
--
ALTER TABLE `inv_batches`
  ADD CONSTRAINT `inv_batches_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_batches_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `inv_branches` (`branch_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_batches_ibfk_3` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_batches_ibfk_4` FOREIGN KEY (`po_id`) REFERENCES `inv_purchase_orders` (`po_id`) ON DELETE SET NULL;

--
-- Constraints for table `inv_branches`
--
ALTER TABLE `inv_branches`
  ADD CONSTRAINT `inv_branches_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_branch_stock`
--
ALTER TABLE `inv_branch_stock`
  ADD CONSTRAINT `inv_branch_stock_ibfk_1` FOREIGN KEY (`branch_id`) REFERENCES `inv_branches` (`branch_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_branch_stock_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_categories`
--
ALTER TABLE `inv_categories`
  ADD CONSTRAINT `fk_cat_client` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_items`
--
ALTER TABLE `inv_items`
  ADD CONSTRAINT `fk_item_cat` FOREIGN KEY (`category_id`) REFERENCES `inv_categories` (`category_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_item_client` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_po_items`
--
ALTER TABLE `inv_po_items`
  ADD CONSTRAINT `inv_po_items_ibfk_1` FOREIGN KEY (`po_id`) REFERENCES `inv_purchase_orders` (`po_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_po_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_purchase_orders`
--
ALTER TABLE `inv_purchase_orders`
  ADD CONSTRAINT `inv_purchase_orders_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_purchase_orders_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `inv_branches` (`branch_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_purchase_orders_ibfk_3` FOREIGN KEY (`supplier_id`) REFERENCES `inv_suppliers` (`supplier_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_purchase_orders_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `web_admins` (`admin_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_stocktakes`
--
ALTER TABLE `inv_stocktakes`
  ADD CONSTRAINT `inv_stocktakes_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_stocktakes_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `inv_branches` (`branch_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_stocktakes_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `web_admins` (`admin_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_stocktake_items`
--
ALTER TABLE `inv_stocktake_items`
  ADD CONSTRAINT `inv_stocktake_items_ibfk_1` FOREIGN KEY (`stocktake_id`) REFERENCES `inv_stocktakes` (`stocktake_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_stocktake_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_suppliers`
--
ALTER TABLE `inv_suppliers`
  ADD CONSTRAINT `inv_suppliers_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_transactions`
--
ALTER TABLE `inv_transactions`
  ADD CONSTRAINT `fk_tx_client` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_tx_item` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_transfers`
--
ALTER TABLE `inv_transfers`
  ADD CONSTRAINT `inv_transfers_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_transfers_ibfk_2` FOREIGN KEY (`from_branch_id`) REFERENCES `inv_branches` (`branch_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_transfers_ibfk_3` FOREIGN KEY (`to_branch_id`) REFERENCES `inv_branches` (`branch_id`) ON DELETE CASCADE;

--
-- Constraints for table `inv_transfer_items`
--
ALTER TABLE `inv_transfer_items`
  ADD CONSTRAINT `inv_transfer_items_ibfk_1` FOREIGN KEY (`transfer_id`) REFERENCES `inv_transfers` (`transfer_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `inv_transfer_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `inv_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `processed_webhooks`
--
ALTER TABLE `processed_webhooks`
  ADD CONSTRAINT `fk_webhook_client` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE;

--
-- Constraints for table `system_audit_logs`
--
ALTER TABLE `system_audit_logs`
  ADD CONSTRAINT `system_audit_logs_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `system_audit_logs_ibfk_2` FOREIGN KEY (`admin_id`) REFERENCES `web_admins` (`admin_id`) ON DELETE CASCADE;

--
-- Constraints for table `web_admins`
--
ALTER TABLE `web_admins`
  ADD CONSTRAINT `fk_admin_branch` FOREIGN KEY (`branch_id`) REFERENCES `inv_branches` (`branch_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_admin_tenant` FOREIGN KEY (`client_id`) REFERENCES `api_clients` (`client_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- Insurance-Ready Asset Management System
-- Database Schema & Realistic Print Shop Seed Data

CREATE DATABASE IF NOT EXISTS `printshop_assets`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `printshop_assets`;

SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------------------
-- 1. Users Table
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(60) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
    `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 2. Settings Table
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `shop_name` VARCHAR(150) NOT NULL DEFAULT 'Danuji Book Shop',
    `currency_symbol` VARCHAR(15) NOT NULL DEFAULT 'LKR',
    `insurance_provider` VARCHAR(150) DEFAULT NULL,
    `policy_number` VARCHAR(100) DEFAULT NULL,
    `default_valuation_type` ENUM('depreciated', 'replacement') NOT NULL DEFAULT 'depreciated',
    `theme_mode` ENUM('light', 'dark', 'auto') NOT NULL DEFAULT 'auto',
    `font_size_px` TINYINT UNSIGNED NOT NULL DEFAULT 15,
    `github_repo` VARCHAR(150) NOT NULL DEFAULT 'DarkPhoenix2016/ASM-Asset-Management-System',
    `update_branch` VARCHAR(60) NOT NULL DEFAULT 'release',
    `auto_update_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `installed_commit_sha` VARCHAR(64) DEFAULT NULL,
    `last_update_check` TIMESTAMP NULL DEFAULT NULL,
    `last_updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 3. Categories Table
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `code_prefix` VARCHAR(16) NOT NULL,
    `default_useful_life_years` INT UNSIGNED NOT NULL DEFAULT 5,
    `description` TEXT DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_code_prefix` (`code_prefix`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 4. Locations Table
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `locations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `notes` TEXT DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_locations_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 5. Assets Table
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `asset_code` VARCHAR(50) NOT NULL,
    `name` VARCHAR(160) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `location_id` INT UNSIGNED NOT NULL,
    `parent_asset_id` INT UNSIGNED DEFAULT NULL,
    `brand_model` VARCHAR(150) DEFAULT NULL,
    `serial_number` VARCHAR(120) DEFAULT NULL,
    `purchase_date` DATE NOT NULL,
    `purchase_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `is_bundle_included` TINYINT(1) NOT NULL DEFAULT 0,
    `useful_life_years` INT UNSIGNED NOT NULL DEFAULT 5,
    `salvage_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `current_replacement_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('Active', 'Under Repair', 'Retired', 'Disposed') NOT NULL DEFAULT 'Active',
    `supplier_name` VARCHAR(150) DEFAULT NULL,
    `invoice_number` VARCHAR(100) DEFAULT NULL,
    `warranty_expiry` DATE DEFAULT NULL,
    `photo_path` VARCHAR(255) DEFAULT NULL,
    `receipt_path` VARCHAR(255) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_assets_asset_code` (`asset_code`),
    KEY `idx_assets_category` (`category_id`),
    KEY `idx_assets_location` (`location_id`),
    KEY `idx_assets_parent` (`parent_asset_id`),
    KEY `idx_assets_status` (`status`),
    KEY `idx_assets_purchase_date` (`purchase_date`),
    CONSTRAINT `fk_assets_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_assets_location`
        FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_assets_parent`
        FOREIGN KEY (`parent_asset_id`) REFERENCES `assets` (`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- --------------------------------------------------------
-- Seed Default Admin Account (admin / admin123)
-- --------------------------------------------------------
INSERT INTO `users` (`id`, `username`, `password_hash`, `role`, `must_change_password`) VALUES
    (1, 'admin', '$2y$10$fKiT5KrtGa/4yrFHykwx4OnP7yBsyMAJDZtgA1YSVS1FBjKL3Ce.2', 'admin', 1)
ON DUPLICATE KEY UPDATE `username` = VALUES(`username`);

-- --------------------------------------------------------
-- Seed Default Shop & Insurance Settings
-- --------------------------------------------------------
INSERT INTO `settings` (`id`, `shop_name`, `currency_symbol`, `insurance_provider`, `policy_number`, `default_valuation_type`, `theme_mode`, `font_size_px`, `github_repo`, `update_branch`, `auto_update_enabled`) VALUES
    (1, 'Danuji Book Shop', 'LKR', 'Ceylinco General Insurance PLC', 'FIRE-BIZ-2026-04821', 'replacement', 'auto', 15, 'DarkPhoenix2016/ASM-Asset-Management-System', 'release', 1)
ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);

-- --------------------------------------------------------
-- Seed Required Asset Categories
-- --------------------------------------------------------
INSERT INTO `categories` (`id`, `name`, `code_prefix`, `default_useful_life_years`, `description`) VALUES
    (1, 'Heavy Print Machinery', 'HPM', 7, 'Photocopiers, wide-format printers, guillotines, laminators'),
    (2, 'IT & Counter Equipment', 'ITC', 4, 'PCs, monitors, UPS units, barcode scanners, POS'),
    (3, 'Furniture & Fixtures', 'FFX', 10, 'Walk-in counters, glass display cabinets, AC units'),
    (4, 'Security & Networking', 'SEC', 5, 'CCTV DVRs, cameras, routers, switches')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- --------------------------------------------------------
-- Seed Shop Locations
-- --------------------------------------------------------
INSERT INTO `locations` (`id`, `name`, `notes`) VALUES
    (1, 'Walk-in Counter 1', 'Primary customer service & quick-print desk'),
    (2, 'Walk-in Counter 2', 'Design consultation, scanning & billing counter'),
    (3, 'Print Room', 'Main digital production & wide-format printing floor'),
    (4, 'Finishing & Binding Area', 'Cutting, laminating, spiral & thermal binding station'),
    (5, 'Back Office', 'Admin workstation, file archive & network rack'),
    (6, 'Storage', 'Paper stockroom, toners & backup equipment')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- --------------------------------------------------------
-- Seed 8 Realistic Print Shop Assets
-- --------------------------------------------------------
INSERT INTO `assets` (
    `asset_code`, `name`, `description`, `category_id`, `location_id`,
    `brand_model`, `serial_number`, `purchase_date`, `purchase_price`,
    `useful_life_years`, `salvage_value`, `current_replacement_value`,
    `status`, `supplier_name`, `invoice_number`, `warranty_expiry`, `notes`
) VALUES
(
    'HPM-0001',
    'High-Speed Color Multifunction Photocopier',
    'A3/SRA3 color laser production copier with duplex ADF and booklet finisher for walk-in and commercial print runs.',
    1, 3,
    'Konica Minolta bizhub C360i',
    'KM-C360I-884210',
    '2023-03-15',
    1850000.00,
    7,
    180000.00,
    2250000.00,
    'Active',
    'Metropolitan Office (Pvt) Ltd',
    'INV-MO-2023-1142',
    '2026-03-15',
    'Covered under annual preventive maintenance service agreement.'
),
(
    'HPM-0002',
    '36-Inch Wide-Format Technical & Poster Printer',
    'Roll-fed 36-inch pigment inkjet plotter for architectural CAD drawings, banners, and promotional posters.',
    1, 3,
    'Epson SureColor T5430',
    'EP-T5430-559012',
    '2024-01-20',
    920000.00,
    7,
    75000.00,
    1080000.00,
    'Active',
    'Epson Authorized Systems Lanka',
    'INV-EAS-2024-0089',
    '2027-01-20',
    'Includes floor stand and catch basket; uses 350ml pigment cartridges.'
),
(
    'HPM-0003',
    'Electric Heavy-Duty Paper Guillotine',
    'Programmable 460mm electric stack paper cutter with infrared safety curtain and optical cutting line.',
    1, 4,
    'IDEAL 4850 Programmable Cutter',
    'IDL-4850-301944',
    '2022-07-10',
    680000.00,
    7,
    80000.00,
    890000.00,
    'Active',
    'Lanka Print Finishers Supplies',
    'INV-LPF-2022-0412',
    '2024-07-10',
    'Spare hardened steel blade stored in Storage room.'
),
(
    'HPM-0004',
    'A3 Heavy-Duty Thermal Roll Laminator',
    'Dual-sided hot/cold commercial pouch and roll laminator with digital temperature control.',
    1, 4,
    'GBC Ultima 65 Roll Laminator',
    'GBC-U65-772109',
    '2023-09-05',
    245000.00,
    7,
    20000.00,
    295000.00,
    'Under Repair',
    'Colombo Binding & Laminating Mart',
    'INV-CBL-2023-0619',
    '2025-09-05',
    'Upper silicone roller sent for replacement; machine remains on premises.'
),
(
    'ITC-0001',
    'Counter 1 Design & POS Workstation PC',
    'Intel Core i7, 32GB RAM, 1TB NVMe SSD, 24-inch IPS color-calibrated monitor, thermal receipt printer, and barcode scanner.',
    2, 1,
    'Dell OptiPlex 7010 + Dell P2422H',
    'DL-7010-9F4K2M3',
    '2024-06-12',
    365000.00,
    4,
    30000.00,
    410000.00,
    'Active',
    'Barclays Computers (Pvt) Ltd',
    'INV-BC-2024-8821',
    '2027-06-12',
    'Runs CorelDRAW, Adobe Illustrator, and front-desk billing POS.'
),
(
    'ITC-0002',
    'Online Pure Sine-Wave 3kVA UPS System',
    'Double-conversion online UPS protecting the wide-format printer and counter workstations against voltage surges.',
    2, 3,
    'APC Easy UPS On-Line SRV 3000VA',
    'APC-SRV3K-228471',
    '2024-02-01',
    295000.00,
    4,
    25000.00,
    340000.00,
    'Active',
    'PowerGuard Solutions',
    'INV-PG-2024-0214',
    '2026-02-01',
    'Battery bank checked quarterly.'
),
(
    'FFX-0001',
    'Custom L-Shaped Walk-in Service Counter & Glass Display',
    '12-foot melamine & aluminum walk-in reception counter with tempered glass display shelving and lockable cash drawers.',
    3, 1,
    'Custom Fabricated Commercial Counter',
    'CUST-CTR-01',
    '2022-04-01',
    450000.00,
    10,
    45000.00,
    620000.00,
    'Active',
    'Apex Interior & Shopfitters',
    'INV-AIS-2022-0098',
    NULL,
    'Fixed shopfront fixture spanning Walk-in Counter 1 and 2.'
),
(
    'SEC-0001',
    '8-Channel CCTV DVR & HD Dome Camera Kit',
    '8-channel 4MP Turbo HD DVR with 4TB surveillance HDD and 6 night-vision cameras covering counters, print floor, and entrance.',
    4, 5,
    'Hikvision DS-7208HUHI-K1 + 6x DS-2CE56H0T',
    'HIK-7208-661904',
    '2023-11-18',
    185000.00,
    5,
    15000.00,
    215000.00,
    'Active',
    'SafeWatch Security Systems',
    'INV-SW-2023-0943',
    '2025-11-18',
    '30-day continuous recording loop; connected to back-office UPS.'
)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- Sample Linked Child Sub-Assets for Counter 1 PC (ITC-0001)
INSERT INTO `assets` (
    `asset_code`, `name`, `description`, `category_id`, `location_id`, `parent_asset_id`,
    `brand_model`, `serial_number`, `purchase_date`, `purchase_price`, `is_bundle_included`,
    `useful_life_years`, `salvage_value`, `current_replacement_value`,
    `status`, `supplier_name`, `invoice_number`, `warranty_expiry`, `notes`
)
SELECT
    'ITC-0003',
    'Counter 1 24-Inch IPS Design Monitor',
    'Full HD 24-inch IPS color-calibrated display linked to Counter 1 PC.',
    2, 1, p.id,
    'Dell P2422H 24" IPS',
    'DL-P2422H-77319A',
    '2024-06-12',
    0.00,
    1,
    4,
    0.00,
    68000.00,
    'Active',
    'Barclays Computers (Pvt) Ltd',
    'INV-BC-2024-8821',
    '2027-06-12',
    'Purchased under the same workstation bundle invoice as ITC-0001.'
FROM `assets` p WHERE p.asset_code = 'ITC-0001'
ON DUPLICATE KEY UPDATE `parent_asset_id` = VALUES(`parent_asset_id`);

INSERT INTO `assets` (
    `asset_code`, `name`, `description`, `category_id`, `location_id`, `parent_asset_id`,
    `brand_model`, `serial_number`, `purchase_date`, `purchase_price`, `is_bundle_included`,
    `useful_life_years`, `salvage_value`, `current_replacement_value`,
    `status`, `supplier_name`, `invoice_number`, `warranty_expiry`, `notes`
)
SELECT
    'ITC-0004',
    'Counter 1 USB 2D Barcode Scanner',
    'Handheld POS barcode scanner connected to Counter 1 billing workstation.',
    2, 1, p.id,
    'Zebra DS2208 USB Scanner',
    'ZB-DS2208-41892C',
    '2024-06-12',
    24500.00,
    0,
    4,
    2000.00,
    28000.00,
    'Active',
    'Barclays Computers (Pvt) Ltd',
    'INV-BC-2024-8821',
    '2026-06-12',
    'Separately allocated value from workstation invoice for individual surge/damage coverage.'
FROM `assets` p WHERE p.asset_code = 'ITC-0001'
ON DUPLICATE KEY UPDATE `parent_asset_id` = VALUES(`parent_asset_id`);

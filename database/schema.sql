-- Riah Essentialsgh (riahgh) — MySQL / MariaDB Schema
-- Safe to run multiple times in phpMyAdmin or MySQL CLI.

CREATE TABLE IF NOT EXISTS `settings` (
  `key`        VARCHAR(64) NOT NULL,
  `value_json` LONGTEXT NOT NULL,
  `updated_at` VARCHAR(40) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
  `slug`             VARCHAR(120) NOT NULL,
  `name`             VARCHAR(255) NOT NULL,
  `category`         VARCHAR(120) NOT NULL DEFAULT '',
  `price`            DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `compare_at_price` DECIMAL(10,2) DEFAULT NULL,
  `featured`         TINYINT(1) NOT NULL DEFAULT 0,
  `featured_rank`    INT NOT NULL DEFAULT 99,
  `sort_order`       INT NOT NULL DEFAULT 0,
  `data_json`        LONGTEXT NOT NULL,
  `updated_at`       VARCHAR(40) NOT NULL,
  PRIMARY KEY (`slug`),
  KEY `idx_products_sort` (`sort_order`, `featured_rank`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `orders` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference`   VARCHAR(64) NOT NULL,
  `customer_id` VARCHAR(64) DEFAULT NULL,
  `phone_key`   VARCHAR(32) NOT NULL DEFAULT '',
  `status`      VARCHAR(32) NOT NULL DEFAULT 'pending',
  `total`       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `data_json`   LONGTEXT NOT NULL,
  `created_at`  VARCHAR(40) NOT NULL,
  `updated_at`  VARCHAR(40) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_orders_ref` (`reference`),
  KEY `idx_orders_phone` (`phone_key`),
  KEY `idx_orders_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customers` (
  `id`            VARCHAR(64) NOT NULL,
  `name`          VARCHAR(150) NOT NULL,
  `phone`         VARCHAR(40) NOT NULL,
  `phone_key`     VARCHAR(32) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at`    VARCHAR(40) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_customers_phone` (`phone_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `messages` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `status`     VARCHAR(32) NOT NULL DEFAULT 'new',
  `data_json`  LONGTEXT NOT NULL,
  `created_at` VARCHAR(40) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `wholesale` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `status`     VARCHAR(32) NOT NULL DEFAULT 'new',
  `data_json`  LONGTEXT NOT NULL,
  `created_at` VARCHAR(40) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admins` (
  `username`         VARCHAR(150) NOT NULL,
  `display_name`     VARCHAR(150) NOT NULL DEFAULT '',
  `password_hash`    VARCHAR(255) NOT NULL,
  `role`             VARCHAR(32) NOT NULL DEFAULT 'super_admin',
  `permissions_json` LONGTEXT NOT NULL,
  `updated_at`       VARCHAR(40) NOT NULL,
  PRIMARY KEY (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

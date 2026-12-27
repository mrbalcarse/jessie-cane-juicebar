-- =============================================================================
-- Jessie Cane - jessiecane schema aligned with customer menu (drinks.php / drinks.js)
-- MySQL 8.0+
--
-- Seed rules:
--   - No rows in users (no customer accounts). Registration creates customers.
--   - Products = DEFAULT_MENU_ITEMS in public/customer/js/drinks.js (12 drinks).
--   - Descriptions match desc from that array (same as first-load menu in browser).
--   - No seed orders or order_items; new lines should use names/prices from products.
--   - Branches only. Staff credentials are never seeded.
--
-- Full DDL through product triggers (drops/recreates tables). Prefer phpMyAdmin import; PHP PDO cannot run DELIMITER blocks.
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `jessiecane` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `jessiecane`;

DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `delivery_tracking`;
DROP TABLE IF EXISTS `cashier_login_2fa`;
DROP TABLE IF EXISTS `event_inquiries`;
DROP TABLE IF EXISTS `cart_items`;
DROP TABLE IF EXISTS `cart`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `inquiries`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `cashiers`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `branches`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- branches
-- -----------------------------------------------------------------------------
CREATE TABLE `branches` (
  `branch_id` int NOT NULL AUTO_INCREMENT,
  `branch_name` varchar(100) NOT NULL,
  `branch_code` varchar(20) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `date_created` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`branch_id`),
  UNIQUE KEY `branch_code` (`branch_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- users (+ Google OAuth + API id alias)
-- -----------------------------------------------------------------------------
CREATE TABLE `users` (
  `user_id` int NOT NULL AUTO_INCREMENT,
  `firstname` varchar(50) DEFAULT NULL,
  `lastname` varchar(50) DEFAULT NULL,
  `username` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `google_id` varchar(255) DEFAULT NULL,
  `role` enum('customer','admin','cashier') DEFAULT 'customer',
  `is_active` tinyint(1) DEFAULT '1',
  `date_created` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_google_id` (`google_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- products (+ API id alias)
-- -----------------------------------------------------------------------------
CREATE TABLE `products` (
  `product_id` int NOT NULL AUTO_INCREMENT,
  `product_name` varchar(100) NOT NULL,
  `category` varchar(50) DEFAULT 'Sugarcane Drinks',
  `description` text,
  `price_regular` decimal(10,2) NOT NULL,
  `price_tall` decimal(10,2) NOT NULL,
  `image_url` varchar(255) DEFAULT NULL,
  `is_available` tinyint(1) DEFAULT '1',
  `date_created` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- cart / cart_items
-- -----------------------------------------------------------------------------
CREATE TABLE `cart` (
  `cart_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `date_created` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `date_updated` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`cart_id`),
  KEY `fk_cart_user` (`user_id`),
  CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `cart_items` (
  `cart_item_id` int NOT NULL AUTO_INCREMENT,
  `cart_id` int NOT NULL,
  `product_id` int NOT NULL,
  `size` enum('small','medium','large') DEFAULT 'medium',
  `quantity` int DEFAULT '1',
  `sugar_level` varchar(20) DEFAULT '100%',
  `ice_level` varchar(20) DEFAULT 'Regular',
  `add_ons` varchar(255) DEFAULT NULL,
  `special_instructions` text,
  `date_added` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`cart_item_id`),
  KEY `fk_cart_items_cart` (`cart_id`),
  KEY `fk_cart_items_product` (`product_id`),
  CONSTRAINT `fk_cart_items_cart` FOREIGN KEY (`cart_id`) REFERENCES `cart` (`cart_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cart_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- cashiers
-- -----------------------------------------------------------------------------
CREATE TABLE `cashiers` (
  `cashier_id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `firstname` varchar(50) DEFAULT NULL,
  `lastname` varchar(50) DEFAULT NULL,
  `branch_id` int DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `date_created` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`cashier_id`),
  UNIQUE KEY `email` (`email`),
  KEY `fk_cashiers_branch` (`branch_id`),
  CONSTRAINT `fk_cashiers_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`branch_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- inquiries (contact form / legacy table)
-- -----------------------------------------------------------------------------
CREATE TABLE `inquiries` (
  `inquiry_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `subject` varchar(200) DEFAULT NULL,
  `message` text NOT NULL,
  `status` enum('pending','read','replied','closed') DEFAULT 'pending',
  `admin_reply` text,
  `date_created` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `date_replied` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`inquiry_id`),
  KEY `fk_inquiries_user` (`user_id`),
  CONSTRAINT `fk_inquiries_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- orders (+ branch_id + generated reporting helpers)
-- -----------------------------------------------------------------------------
CREATE TABLE `orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` varchar(20) NOT NULL,
  `user_id` int DEFAULT NULL,
  `customer_name` varchar(100) NOT NULL,
  `customer_username` varchar(100) DEFAULT NULL,
  `customer_email` varchar(100) DEFAULT NULL,
  `customer_phone` varchar(50) DEFAULT NULL,
  `customer_notes` text,
  `branch` varchar(100) NOT NULL,
  `branch_id` int DEFAULT NULL,
  `subtotal` decimal(10,2) NOT NULL DEFAULT '0.00',
  `tax` decimal(10,2) NOT NULL DEFAULT '0.00',
  `total` decimal(10,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(10,2) GENERATED ALWAYS AS (`total`) STORED,
  `amount_received` decimal(10,2) NOT NULL DEFAULT '0.00',
  `change_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `order_type` varchar(20) DEFAULT 'Digital',
  `is_guest` tinyint(1) DEFAULT '1',
  `timestamp` bigint DEFAULT NULL,
  `order_date` varchar(20) DEFAULT NULL,
  `order_time` varchar(20) DEFAULT NULL,
  `payment_method` varchar(20) DEFAULT 'GCash',
  `payment_status` varchar(20) DEFAULT 'Pending',
  `order_status` varchar(20) DEFAULT 'Pending',
  `status` varchar(32) GENERATED ALWAYS AS (LOWER(TRIM(`order_status`))) STORED,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_code` (`order_id`),
  KEY `idx_orders_branch_id` (`branch_id`),
  KEY `idx_orders_user` (`user_id`),
  KEY `idx_orders_status` (`status`),
  CONSTRAINT `fk_orders_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`branch_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- order_items (order_id = numeric orders.id)
-- -----------------------------------------------------------------------------
CREATE TABLE `order_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL,
  `product_name` varchar(100) NOT NULL,
  `size` varchar(20) DEFAULT 'Regular',
  `special` varchar(100) DEFAULT NULL,
  `notes` text,
  `quantity` int NOT NULL DEFAULT '1',
  `price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `total_price` decimal(12,2) GENERATED ALWAYS AS (`price` * `quantity`) STORED,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- Event inquiries (api/api/users/inquiries.php)
-- -----------------------------------------------------------------------------
CREATE TABLE `event_inquiries` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `event_type` varchar(100) DEFAULT NULL,
  `event_date` varchar(50) DEFAULT NULL,
  `guest_count` int DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_inquiries_user` (`user_id`),
  CONSTRAINT `fk_event_inquiries_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- Rider GPS (update_location.php)
-- -----------------------------------------------------------------------------
CREATE TABLE `delivery_tracking` (
  `order_id` varchar(50) NOT NULL,
  `latitude` decimal(10,7) NOT NULL,
  `longitude` decimal(10,7) NOT NULL,
  `location_time` datetime NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  KEY `idx_updated_at` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- Cashier OTP / admin approval (public/admin/admin.php, login_cashier.php)
-- -----------------------------------------------------------------------------
CREATE TABLE `cashier_login_2fa` (
  `id` int NOT NULL AUTO_INCREMENT,
  `cashier_id` int NOT NULL,
  `cashier_email` varchar(120) NOT NULL,
  `branch` varchar(40) NOT NULL,
  `otp_code` varchar(10) NOT NULL,
  `status` enum('pending','used','expired') NOT NULL DEFAULT 'pending',
  `attempts` int NOT NULL DEFAULT '0',
  `admin_seen` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` datetime NOT NULL,
  `verified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cashier_login_2fa_cashier` (`cashier_id`),
  CONSTRAINT `fk_cashier_login_2fa_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `cashiers` (`cashier_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- Payments â€” PayMongo + legacy Xendit GCash (api/api/payments/*)
-- -----------------------------------------------------------------------------
CREATE TABLE `payments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL COMMENT 'Numeric FK to orders.id',
  `paymongo_intent_id` varchar(255) DEFAULT NULL,
  `paymongo_link_id` varchar(255) DEFAULT NULL,
  `xendit_id` varchar(255) DEFAULT NULL,
  `xendit_reference` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'Pending',
  `metadata` mediumtext,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payments_order_id` (`order_id`),
  KEY `idx_paymongo_intent` (`paymongo_intent_id`),
  KEY `idx_xendit_id` (`xendit_id`),
  CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -----------------------------------------------------------------------------
-- Writable API aliases for products (name, image) â€” synced with canonical cols
-- -----------------------------------------------------------------------------
ALTER TABLE `products`
  ADD COLUMN `name` varchar(100) DEFAULT NULL AFTER `product_name`,
  ADD COLUMN `image` varchar(255) DEFAULT NULL AFTER `image_url`;

DELIMITER $$

CREATE TRIGGER `trg_products_bi` BEFORE INSERT ON `products` FOR EACH ROW
BEGIN
  IF (NEW.`product_name` IS NULL OR NEW.`product_name` = '') AND NEW.`name` IS NOT NULL THEN
    SET NEW.`product_name` = NEW.`name`;
  END IF;
  IF NEW.`name` IS NULL OR NEW.`name` = '' THEN
    SET NEW.`name` = NEW.`product_name`;
  END IF;
  IF NEW.`image_url` IS NULL AND NEW.`image` IS NOT NULL THEN
    SET NEW.`image_url` = NEW.`image`;
  END IF;
  IF NEW.`image` IS NULL OR NEW.`image` = '' THEN
    SET NEW.`image` = NEW.`image_url`;
  END IF;
END$$

CREATE TRIGGER `trg_products_bu` BEFORE UPDATE ON `products` FOR EACH ROW
BEGIN
  IF NEW.`name` <=> OLD.`name` AND NOT (NEW.`product_name` <=> OLD.`product_name`) THEN
    SET NEW.`name` = NEW.`product_name`;
  ELSEIF NOT (NEW.`name` <=> OLD.`name`) THEN
    SET NEW.`product_name` = NEW.`name`;
  END IF;
  IF NEW.`image` <=> OLD.`image` AND NOT (NEW.`image_url` <=> OLD.`image_url`) THEN
    SET NEW.`image` = NEW.`image_url`;
  ELSEIF NOT (NEW.`image` <=> OLD.`image`) THEN
    SET NEW.`image_url` = NEW.`image`;
  END IF;
END$$

DELIMITER ;

-- -----------------------------------------------------------------------------
-- Seed data (menu from public/customer/js/drinks.js DEFAULT_MENU_ITEMS)
-- -----------------------------------------------------------------------------
INSERT INTO `branches` (`branch_id`, `branch_name`, `branch_code`, `address`, `phone`, `is_active`, `date_created`) VALUES
(1, 'SM Fairview', 'fairview', 'SM City Fairview, Quirino Highway, Quezon City', '02-1234-5678', 1, '2025-11-24 22:03:51'),
(2, 'SM San Jose del Monte', 'sjdm', 'SM City San Jose del Monte, Bulacan', '044-123-4567', 1, '2025-11-24 22:03:51');

INSERT INTO `products` (`product_id`, `product_name`, `name`, `category`, `description`, `price_regular`, `price_tall`, `image_url`, `image`, `is_available`, `date_created`) VALUES
(1, 'Pure Sugarcane', 'Pure Sugarcane', 'Sugarcane Drinks', 'Freshly pressed sugarcane juice in its purest form — naturally sweet, refreshing, and energizing with no added sugar or preservatives.', 79.00, 109.00, 'pure-sugarcane.png', 'pure-sugarcane.png', 1, NOW()),
(2, 'Calamansi Cane', 'Calamansi Cane', 'Sugarcane Drinks', 'A zesty twist on classic sugarcane juice, blended with the tangy freshness of calamansi for a perfectly balanced sweet and citrusy drink.', 89.00, 119.00, 'calamansi-cane.png', 'calamansi-cane.png', 1, NOW()),
(3, 'Lemon Cane', 'Lemon Cane', 'Sugarcane Drinks', 'Freshly squeezed lemon combined with pure sugarcane juice, creating a crisp and revitalizing drink that awakens your senses.', 89.00, 119.00, 'lemon-cane.png', 'lemon-cane.png', 1, NOW()),
(4, 'Yakult Cane', 'Yakult Cane', 'Sugarcane Drinks', 'A delightful mix of sugarcane juice and Yakult — smooth, creamy, and packed with probiotics for a unique sweet-tangy flavor.', 89.00, 119.00, 'yakult-cane.png', 'yakult-cane.png', 1, NOW()),
(5, 'Calamansi Yakult Cane', 'Calamansi Yakult Cane', 'Sugarcane Drinks', 'A refreshing blend of calamansi, Yakult, and sugarcane juice — the perfect harmony of sweet, sour, and creamy goodness.', 99.00, 129.00, 'calamansi-yakult-cane.png', 'calamansi-yakult-cane.png', 1, NOW()),
(6, 'Lemon Yakult Cane', 'Lemon Yakult Cane', 'Sugarcane Drinks', 'Experience a fusion of lemon''s zesty tang with Yakult''s smooth creaminess, all complemented by naturally sweet sugarcane.', 99.00, 129.00, 'lemon-yakult-cane.png', 'lemon-yakult-cane.png', 1, NOW()),
(7, 'Lychee Cane', 'Lychee Cane', 'Sugarcane Drinks', 'A fragrant and fruity treat made with the exotic sweetness of lychee and the crisp freshness of sugarcane juice.', 99.00, 129.00, 'lychee-cane.png', 'lychee-cane.png', 1, NOW()),
(8, 'Orange Cane', 'Orange Cane', 'Sugarcane Drinks', 'Fresh orange juice blended with pure sugarcane extract for a bright, citrusy burst of sunshine in every sip.', 109.00, 139.00, 'orange-cane.png', 'orange-cane.png', 1, NOW()),
(9, 'Passion Fruit Cane', 'Passion Fruit Cane', 'Sugarcane Drinks', 'A tropical blend of tangy passion fruit and naturally sweet sugarcane — vibrant, juicy, and irresistibly refreshing.', 109.00, 139.00, 'passion-fruit-cane.png', 'passion-fruit-cane.png', 1, NOW()),
(10, 'Watermelon Cane', 'Watermelon Cane', 'Sugarcane Drinks', 'A hydrating fusion of freshly pressed watermelon and sugarcane juice, offering a light, cooling sweetness that''s perfect for hot days.', 109.00, 139.00, 'watermelon-cane.png', 'watermelon-cane.png', 1, NOW()),
(11, 'Dragon Fruit Cane', 'Dragon Fruit Cane', 'Sugarcane Drinks', 'A vibrant blend of dragon fruit and pure sugarcane juice — visually stunning, naturally sweet, and loaded with antioxidants.', 119.00, 149.00, 'dragon-fruit-cane.png', 'dragon-fruit-cane.png', 1, NOW()),
(12, 'Strawberry Yogurt Cane', 'Strawberry Yogurt Cane', 'Sugarcane Drinks', 'Creamy strawberry yogurt meets sweet sugarcane for a smooth, fruity, and indulgent drink that''s both refreshing and satisfying.', 119.00, 149.00, 'strawberry-yogurt-cane.png', 'strawberry-yogurt-cane.png', 1, NOW());

-- Provision staff privately with tools/create-staff.php.

ALTER TABLE `branches` AUTO_INCREMENT = 3;
ALTER TABLE `users` AUTO_INCREMENT = 1;
ALTER TABLE `products` AUTO_INCREMENT = 13;
ALTER TABLE `cashiers` AUTO_INCREMENT = 3;
ALTER TABLE `orders` AUTO_INCREMENT = 1;
ALTER TABLE `order_items` AUTO_INCREMENT = 1;

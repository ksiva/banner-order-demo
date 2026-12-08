-- Banner configurator tables for MySQL 5.7+ / MariaDB 10.3+.
-- Prefix "banner_" keeps them apart from the shop's own tables. bin/install.php uses the prefix from config.php; for a phpMyAdmin import with another prefix, replace "banner_" in this file and seed.sql first.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS banner_settings (
  k VARCHAR(64) NOT NULL PRIMARY KEY,
  v TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS banner_materials (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  rate_cents INT UNSIGNED NOT NULL COMMENT 'price per ft2 (imperial) or m2 (metric), in cents',
  sort INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS banner_finishing_groups (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  help VARCHAR(255) NOT NULL DEFAULT '',
  advise_area INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'recommend this group on banners larger than this many ft2 or m2 (0 = never)',
  sort INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS banner_finishing_options (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  label VARCHAR(120) NOT NULL,
  charge_type VARCHAR(16) NOT NULL DEFAULT 'free' COMMENT 'free | flat | per_length | per_piece | per_area',
  amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
  edges VARCHAR(16) NOT NULL DEFAULT 'none' COMMENT 'all | top_bottom | left_right | top | corners | none',
  spacing INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'per_piece: max gap in inches or cm',
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  only_materials VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'material ids this choice is limited to, comma separated (empty = all)',
  sort INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  KEY idx_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS banner_orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  job_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  qty INT UNSIGNED NOT NULL,
  width INT UNSIGNED NOT NULL,
  height INT UNSIGNED NOT NULL,
  units VARCHAR(8) NOT NULL,
  material_name VARCHAR(120) NOT NULL,
  options_json TEXT NOT NULL,
  artwork_file VARCHAR(64) NOT NULL DEFAULT '',
  artwork_name VARCHAR(255) NOT NULL DEFAULT '',
  artwork_notes TEXT NOT NULL,
  unit_cents INT UNSIGNED NOT NULL,
  total_cents INT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'new'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS banner_admins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS banner_login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  at INT UNSIGNED NOT NULL,
  KEY idx_ip_at (ip, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

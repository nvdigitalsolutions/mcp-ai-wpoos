-- Fixture DDL for the D3-2 classification check.
--
-- Mirrors the pilot shape: two tenant-scoped relations whose tenant column
-- leads a composite index, plus one shared and one system relation. The CI job
-- runs `bin/check-tenant-schema.php` against this file and the matching
-- manifest; a tenant relation with no tenant column, a missing index, or an
-- extra unclassified table must fail.

CREATE TABLE `currencies` (
  `code` CHAR(3) NOT NULL,
  `label` VARCHAR(64) NOT NULL,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `schema_migrations` (
  `version` VARCHAR(64) NOT NULL,
  `applied_at` DATETIME NOT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `orders` (
  `order_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` VARCHAR(64) NOT NULL,
  `total_minor` BIGINT NOT NULL DEFAULT 0,
  `placed_at` DATETIME NOT NULL,
  PRIMARY KEY (`order_id`),
  KEY `tenant_placed` (`tenant_id`, `placed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `order_lines` (
  `line_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` VARCHAR(64) NOT NULL,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `amount_minor` BIGINT NOT NULL DEFAULT 0,
  PRIMARY KEY (`line_id`),
  KEY `tenant_order` (`tenant_id`, `order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

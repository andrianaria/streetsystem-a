-- Create table to record generated exports (xlsx, pdf, etc.)
CREATE TABLE IF NOT EXISTS `generated_file` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `outlet_id` int DEFAULT NULL,
  `feature` varchar(100) NOT NULL,
  `download_filename` varchar(255) NOT NULL,
  `stored_path` varchar(500) NOT NULL,
  `mime_type` varchar(150) NOT NULL,
  `params_json` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_generated_file_feature_created` (`feature`,`created_at`),
  KEY `idx_generated_file_outlet_created` (`outlet_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


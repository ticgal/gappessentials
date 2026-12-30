CREATE TABLE IF NOT EXISTS `glpi_plugin_gappessentials_configs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `requesttypes_id` int unsigned NOT NULL DEFAULT '0',
  `oauthclients_id` int unsigned NOT NULL DEFAULT '0',
  `login_mode` varchar(16) NOT NULL DEFAULT 'browser',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

<?php
/**
 * Application configuration.
 *
 * XAMPP (Windows) default: user "root", empty password, port 3306.
 * MAMP (Apple Silicon Mac) default: user "root", password "root", port 8889.
 * Change the four DB_* values below to match your local environment.
 */

define('DB_HOST', getenv('WMS_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('WMS_DB_PORT') ?: '3306');
define('DB_NAME', getenv('WMS_DB_NAME') ?: 'drygoods_wms');
define('DB_USER', getenv('WMS_DB_USER') ?: 'root');
define('DB_PASS', getenv('WMS_DB_PASS') !== false ? getenv('WMS_DB_PASS') : '');

define('APP_NAME', 'HK Dried Seafood WMS');

/** 1 Hong Kong catty (斤) = 604.78982 g, so 1 kg = 1.6535 jin. */
define('KG_PER_JIN', 0.60478982);

/** Shared secret for the simulated sensor upload endpoint (api/humidity.php). */
define('INGEST_TOKEN', getenv('WMS_INGEST_TOKEN') !== false ? getenv('WMS_INGEST_TOKEN') : 'drygoods-sensor-2026');

/** Where humidity alert e-mails are sent; leave empty to only log them. */
define('ALERT_EMAIL', getenv('WMS_ALERT_EMAIL') !== false ? getenv('WMS_ALERT_EMAIL') : '');

/** Automatically lift the isolation when a later reading is back under the threshold. */
define('AUTO_RELEASE_ON_RECOVERY', true);

/** Days before expiry that trigger an alert / FEFO warning. */
define('EXPIRY_ALERT_DAYS', 7);

define('APP_TIMEZONE', 'Asia/Hong_Kong');
date_default_timezone_set(APP_TIMEZONE);

define('PRODUCT_CATEGORIES', ['Dried Shellfish', 'Fish Maw & Sea Cucumber', 'Dried Fish & Shrimp', 'Mushroom', 'Seasoning', 'Other']);
define('REJECTION_REASONS', ['Damaged packaging', 'Wet or mouldy goods', 'Wrong item delivered', 'Short quantity', 'Past expiry date', 'Customer refused']);

/** Set to false when the prototype is deployed outside the classroom. */
define('DEBUG', getenv('WMS_DEBUG') === '1');

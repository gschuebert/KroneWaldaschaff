<?php
define( 'WP_CACHE', true ); // WP-Optimize Cache
//Begin Really Simple Security key
define('RSSSL_KEY', 'vpaks5BSJ4j8KRq6Sn1ol2v2clHj7QhnbbmXJMVdN8L8is44Sq5mG8p996qNQPow');
//END Really Simple Security key
//Begin Really Simple SSL session cookie settings
@ini_set('session.cookie_httponly', true);
@ini_set('session.cookie_secure', true);
@ini_set('session.use_only_cookies', true);
//END Really Simple SSL cookie settings
/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the web site, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * ABSPATH
 *
 * @link https://wordpress.org/documentation/article/editing-wp-config-php/
 *
 * @package WordPress
 */
// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define( 'DB_NAME', "local" );
/** Database username */
define( 'DB_USER', "root" );
/** Database password */
define( 'DB_PASSWORD', "root" );
/** Database hostname */
define( 'DB_HOST', "localhost" );
/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8' );
/** The database collate type. Don't change this if in doubt. */
define( 'DB_COLLATE', '' );
/**#@+
 * Authentication unique keys and salts.
 *
 * Change these to different unique phrases! You can generate these using
 * the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}.
 *
 * You can change these at any point in time to invalidate all existing cookies.
 * This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define('AUTH_KEY',         'RiWu6BEXtI5uMZ2yTMDTXQeHNGCtLXmnH1ZAHN9oA92B267JJpMPGgN4wNx5PfoP');
define('SECURE_AUTH_KEY',  'Nsxhl5kwE97aqTEy9nf9iFCANOHDtRUT1IVHvblQtTHfFsqYluQqNuZ0IWlukBBM');
define('LOGGED_IN_KEY',    'vsjo3WYEwedV7f6pVSZHntQ8iv8jIffD0XpkgY7WCkl6yzcu6XHLtBlPVnRDMHrJ');
define('NONCE_KEY',        'JoWvsh8B4S2AW64p3Wl5hHV7paNo73S31dzXt8vYKNGvdqrHsFuXxFNvXHXyN033');
define('AUTH_SALT',        'IQhE7b9jd57qpMWVh7Wr0yVjcjM7shFNLQjsNFjaZQGO8iW0RoCnEsUi9gmj6ojK');
define('SECURE_AUTH_SALT', '1g4ywUjj50DQl02p5Dpx5Q76BoPsYWjugOLoH5xh7tRI4E7HbUHEr1bxHBjJkBnd');
define('LOGGED_IN_SALT',   'eLe0aNl8qJ7H0PBiXZhLMF1zUj1xobTnnWlIUZx71PvkuMIC1EUmupX7YfR7vDhm');
define('NONCE_SALT',       'f1b5IJyTpaBmv5rEdiK13XqGy8Vr3BOyKKMMGkSMbgBWpZICpo22uivpJcmLpA2I');
/**
 * Other customizations.
 */
define( 'WP_TEMP_DIR', 'D:/dev/kronelocal/app/public/wp-content/uploads' );
/**#@-*/
/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix = 'ntwc_';
/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the documentation.
 *
 * @link https://wordpress.org/documentation/article/debugging-in-wordpress/
 */
define( 'WP_DEBUG', false );
/* Add any custom values between this line and the "stop editing" line. */
define( 'DUPLICATOR_AUTH_KEY', 'D@98:H^W1+O-fSXc@<5jd{E8P3!eBJ[Wl6I.kH2CK]F?j7vThNB@#{_P-a1(Sq%[' );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_HOME', 'https://krone-local.local' );
define( 'WP_SITEURL', 'https://krone-local.local' );
define( 'FORCE_SSL_ADMIN', true );
define( 'DISABLE_WP_CRON', true );
// Krone Accounting: explicit isolation for this LocalWP installation only.
if ( WP_ENVIRONMENT_TYPE === 'local' && DISABLE_WP_CRON && ! defined( 'KRONE_ACCOUNTING_ISOLATED_TEST' ) ) {
    define( 'KRONE_ACCOUNTING_ISOLATED_TEST', true );
}
/* That's all, stop editing! Happy publishing. */
/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';

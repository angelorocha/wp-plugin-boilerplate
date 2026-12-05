<?php
/** Bootstrap the standalone unit suite without executing WordPress hooks. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
require_once dirname( __DIR__ ) . '/vendor/autoload.php';
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/wordpress-unit-double/' ); }
if ( ! defined( 'BOILERPLATE_DIR_PATH' ) ) { define( 'BOILERPLATE_DIR_PATH', dirname( __DIR__ ) . '/' ); }
if ( ! defined( 'BOILERPLATE_DIR_URL' ) ) { define( 'BOILERPLATE_DIR_URL', 'https://example.test/wp-content/plugins/plugin-name/' ); }
if ( ! defined( 'BOILERPLATE_MAIN_FILE' ) ) { define( 'BOILERPLATE_MAIN_FILE', dirname( __DIR__ ) . '/plugin-name.php' ); }
require_once dirname( __DIR__ ) . '/autoload.php';
boilerplate_autoload( dirname( __DIR__ ) );

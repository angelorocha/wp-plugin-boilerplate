<?php
/** Test-only fixture for real WordPress rendering. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wpbb-smoke" onclick="alert(1)"><?php echo esc_html( $template['args']['title'] ); ?></div>

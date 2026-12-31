<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Orders keep their payment references. Only the keys are removed.
delete_option( 'woocommerce_paymish_settings' );

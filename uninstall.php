<?php
/**
 * Uninstall WP Auto Internal Links — remove the settings option.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'wail_settings' );

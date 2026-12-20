<?php
/**
 * Default uninstall retains reversible design data. Admins may explicitly
 * delete it on the Health screen before removing the plugin.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
// Interface state only. Design data stays unless the owner deleted it on the Health screen.
delete_option( 'pplay_quickstart' );
delete_option( 'pplay_tutorial_seen' );
delete_transient( 'pplay_tutorial_armed' );
delete_transient( 'pplay_activation_redirect' );
delete_metadata( 'user', 0, 'pplay_review', '', true );

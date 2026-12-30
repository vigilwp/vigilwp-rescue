<?php
/**
 * Leaves nothing behind: no copies, no keys, no settings.
 *
 * @package VigilWP_Rescue
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/lib/session.php';
VigilWP_Rescue_Session::erase( VigilWP_Rescue_Session::dir() );
delete_option( 'vigilwp_rescue_gone' );

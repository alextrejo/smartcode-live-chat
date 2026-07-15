<?php
/**
 * Uninstall Smart Chat.
 *
 * Runs when the plugin is deleted from the WordPress admin.
 *
 * @package SmartChat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop tables.
$smartchat_tables = array(
	'smart_chat_details',
	'smart_chat_log',
	'smart_chat_queue',
	'smart_chat_agent_status',
	'smart_chat_emails',
	'smart_chat_users',
	'smart_chat_departments',
	'smart_chat_canned_messages',
);

foreach ( $smartchat_tables as $smartchat_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned custom tables are removed during uninstall.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$smartchat_table}" );
}

// Remove options.
delete_option( 'smartchat_settings' );
delete_option( 'smartchat_db_version' );

// Remove roles.
remove_role( 'chat_agent' );
remove_role( 'chat_manager' );

// Remove capabilities from admins.
$smartchat_admin = get_role( 'administrator' );
if ( $smartchat_admin ) {
	$smartchat_admin->remove_cap( 'smartchat_agent' );
	$smartchat_admin->remove_cap( 'smartchat_manager' );
}

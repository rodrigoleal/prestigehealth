<?php
/**
 * Plugin Name: Mail Queue Migrator & Direct Dispatch
 * Description: Flushes legacy queued emails and restores direct immediate mail dispatch without async blocking.
 * Version: 2.0
 * Author: Antigravity
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Global flag to prevent infinite loops (if any background task still tries to call wp_mail)
$GLOBALS['sending_async_email_now'] = false;

// 1. Flush any remaining queued emails once on init
add_action( 'init', 'flush_legacy_async_email_queue', 1 );
function flush_legacy_async_email_queue() {
	$queue = get_option( 'async_email_queue', array() );
	if ( empty( $queue ) || ! is_array( $queue ) ) {
		return;
	}

	$log_dir = WP_CONTENT_DIR . '/uploads';
	if ( ! is_dir( $log_dir ) ) {
		@mkdir( $log_dir, 0755, true );
	}

	$GLOBALS['sending_async_email_now'] = true;

	foreach ( $queue as $email_id => $email ) {
		$prev_override = $GLOBALS['_prestige_email_domain_override'] ?? null;
		if ( ! empty( $email['store_override'] ) ) {
			$GLOBALS['_prestige_email_domain_override'] = $email['store_override'];
		}

		$sent = wp_mail(
			$email['to'],
			$email['subject'],
			$email['message'],
			$email['headers'],
			$email['attachments']
		);

		if ( $prev_override !== null ) {
			$GLOBALS['_prestige_email_domain_override'] = $prev_override;
		} else {
			unset( $GLOBALS['_prestige_email_domain_override'] );
		}

		$to_str = is_array( $email['to'] ) ? implode( ',', $email['to'] ) : $email['to'];
		if ( $sent ) {
			@file_put_contents( $log_dir . '/sent-emails.log', "[" . date('Y-m-d H:i:s') . "] Flush SUCCESS to: $to_str (Subject: {$email['subject']})\n", FILE_APPEND );
		} else {
			@file_put_contents( $log_dir . '/sent-emails.log', "[" . date('Y-m-d H:i:s') . "] Flush FAILED to: $to_str (Subject: {$email['subject']})\n", FILE_APPEND );
		}
	}

	$GLOBALS['sending_async_email_now'] = false;

	// Queue is completely processed, clear the option permanently
	delete_option( 'async_email_queue' );
}

// 2. Keep the legacy Action Scheduler action defined in case any pending job is processed, so it doesn't trigger fatal error
add_action( 'send_async_queued_email', 'process_async_queued_email' );
function process_async_queued_email( $email_id ) {
	// No-op or already flushed
}

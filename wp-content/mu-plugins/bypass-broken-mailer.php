<?php
/**
 * Plugin Name: Mail Queue Migrator & Direct Dispatch
 * Description: Safely flushes legacy queued emails in small batches and restores direct immediate mail dispatch without async blocking.
 * Version: 2.1
 * Author: Antigravity
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Global flag to prevent infinite loops
$GLOBALS['sending_async_email_now'] = false;

// 1. Drain legacy queue in small batches (max 5 per request) to prevent any execution timeout
add_action( 'init', 'flush_legacy_async_email_queue', 1 );
function flush_legacy_async_email_queue() {
	$queue = get_option( 'async_email_queue', array() );
	if ( empty( $queue ) || ! is_array( $queue ) ) {
		return;
	}

	$private_logs = dirname( untrailingslashit( ABSPATH ) ) . '/logs';
	$log_file     = ( is_dir( $private_logs ) && is_writable( $private_logs ) ) ? $private_logs . '/sent-emails.log' : null;

	$GLOBALS['sending_async_email_now'] = true;

	$count = 0;
	foreach ( $queue as $email_id => $email ) {
		// Immediately remove from queue to prevent infinite retry loops
		unset( $queue[ $email_id ] );
		update_option( 'async_email_queue', $queue, false );

		$to = $email['to'];
		$to_str = is_array( $to ) ? implode( ',', $to ) : (string) $to;

		// Skip known dead/rejected mailboxes
		if ( stripos( $to_str, 'admin@prestigehealth.pt' ) !== false ) {
			if ( $log_file ) {
				@file_put_contents( $log_file, "[" . date('Y-m-d H:i:s') . "] Flush SKIPPED invalid address: $to_str\n", FILE_APPEND );
			}
			continue;
		}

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

		if ( $log_file ) {
			if ( $sent ) {
				@file_put_contents( $log_file, "[" . date('Y-m-d H:i:s') . "] Flush SUCCESS to: $to_str (Subject: {$email['subject']})\n", FILE_APPEND );
			} else {
				@file_put_contents( $log_file, "[" . date('Y-m-d H:i:s') . "] Flush FAILED to: $to_str (Subject: {$email['subject']})\n", FILE_APPEND );
			}
		}

		$count++;
		if ( $count >= 5 ) {
			break; // Process maximum 5 per request so page loads stay fast
		}
	}

	$GLOBALS['sending_async_email_now'] = false;

	if ( empty( $queue ) ) {
		delete_option( 'async_email_queue' );
		if ( $log_file ) {
			@file_put_contents( $log_file, "[" . date('Y-m-d H:i:s') . "] Legacy mail queue is now completely EMPTY and removed.\n", FILE_APPEND );
		}
	}
}

// 2. Keep the legacy Action Scheduler action defined in case any pending job is processed, so it doesn't trigger fatal error
add_action( 'send_async_queued_email', 'process_async_queued_email' );
function process_async_queued_email( $email_id ) {
	// No-op - emails are dispatched directly via native wp_mail
}

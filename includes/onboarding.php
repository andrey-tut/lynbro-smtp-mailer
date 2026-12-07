<?php
/**
 * Install time and the review-answer migration.
 *
 * Guideline 11 says a plugin must not hijack the dashboard: there is no
 * `admin_notices` here and no redirect after activation. The one review
 * request comes from the shared Lynbro core, on this plugin's own screen.
 *
 * @package LynbroSMTP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remember when the plugin was first activated. Called from activation.
 *
 * @return void
 */
function lynbro_smtp_record_install_time() {
	if ( ! get_option( 'lynbro_smtp_installed_at' ) ) {
		add_option( 'lynbro_smtp_installed_at', time(), '', false );
	}
}

/**
 * Carry an old "don't ask again" answer over to the shared review prompt.
 *
 * Earlier versions drew their own review request and stored the answer in
 * lynbro_smtp_review_dismissed. The one review request now comes from the shared Lynbro
 * core, so a user who said "no" before is recorded as "never" in the core's
 * per-user state and is not asked again.
 *
 * @return void
 */
function lynbro_smtp_migrate_review_dismissal() {
	$user_id = get_current_user_id();
	if ( ! $user_id || ! class_exists( 'Lynbro_Core_Feedback' ) ) {
		return;
	}
	if ( ! get_user_meta( $user_id, 'lynbro_smtp_review_dismissed', true ) ) {
		return;
	}
	$state = get_user_meta( $user_id, Lynbro_Core_Feedback::USER_META, true );
	$state = Lynbro_Core_Feedback::apply_answer( $state, 'lynbro-smtp-mailer', 'never', time() );
	update_user_meta( $user_id, Lynbro_Core_Feedback::USER_META, $state );
	delete_user_meta( $user_id, 'lynbro_smtp_review_dismissed' );
}
add_action( 'admin_init', 'lynbro_smtp_migrate_review_dismissal' );

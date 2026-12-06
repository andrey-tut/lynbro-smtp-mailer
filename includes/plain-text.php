<?php
/**
 * Plain-text alternative for HTML mail.
 *
 * An HTML-only message (no text/plain part) is a spam signal: rspamd scores it
 * as MIME_HTML_ONLY, and mailboxes like Gmail lean towards Spam for it. wp_mail()
 * never builds the text part itself, so most HTML mail from WordPress (plugins,
 * WooCommerce, …) goes out HTML-only. When an HTML message reaches PHPMailer
 * with no AltBody, this fills it from the HTML body: readable text, no markup,
 * links as plain addresses. A sender that set its own text part is left alone.
 * Off with: add_filter( 'lynbro_smtp_text_part', '__return_false' );
 *
 * @package LynbroSMTP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turn an HTML mail body into readable plain text.
 *
 * @param string $html HTML body (a full document or a fragment).
 * @return string
 */
function lynbro_smtp_html_to_text( $html ) {
	$t = (string) $html;
	$t = (string) preg_replace( '#<(head|style|script|title)\b[^>]*>.*?</\1>#is', '', $t );
	$t = (string) preg_replace( '#<!--.*?-->#s', '', $t );
	// Line breaks in HTML source are not layout; the tags below are.
	$t = (string) preg_replace( '/\s*[\r\n]+\s*/', ' ', $t );
	$t = (string) preg_replace_callback( '#<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is', 'lynbro_smtp_plain_link', $t );
	$t = (string) preg_replace( '#<br\s*/?>#i', "\n", $t );
	$t = (string) preg_replace( '#</th>\s*<td\b[^>]*>#i', ': ', $t );
	$t = (string) preg_replace( '#</t[hd]>\s*<t[hd]\b[^>]*>#i', ' | ', $t );
	$t = (string) preg_replace( '#</tr>#i', "\n", $t );
	$t = (string) preg_replace( '#<li\b[^>]*>#i', "\n- ", $t );
	$t = (string) preg_replace( '#<hr\b[^>]*>#i', "\n\n----\n\n", $t );
	$t = (string) preg_replace( '#</?(?:p|div|h[1-6]|table|ul|ol|blockquote|section|article|header|footer|pre)\b[^>]*>#i', "\n\n", $t );
	$t = wp_strip_all_tags( $t );
	$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$t = str_replace( "\xC2\xA0", ' ', $t );
	$t = (string) preg_replace( '/[ \t]+/', ' ', $t );
	$t = (string) preg_replace( '/ *\n */', "\n", $t );
	$t = (string) preg_replace( "/\n{3,}/", "\n\n", $t );
	return trim( $t );
}

/**
 * One link as text: "text (address)", or the address alone when the text
 * already says it. mailto: and tel: lose their scheme.
 *
 * @param array<int,string> $m Match: 2 = href, 3 = inner HTML.
 * @return string Still HTML-encoded; decoded with the rest of the body.
 */
function lynbro_smtp_plain_link( $m ) {
	$href = trim( (string) $m[2] );
	$addr = (string) preg_replace( '#^(?:mailto|tel):#i', '', $href );
	$text = trim( html_entity_decode( wp_strip_all_tags( (string) $m[3] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	$plain = html_entity_decode( $addr, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$short = rtrim( (string) preg_replace( '#^https?://#i', '', $plain ), '/' );
	if ( '' === $addr || '#' === $addr[0] ) {
		return (string) $m[3];
	}
	if ( '' === $text || $text === $plain || rtrim( $text, '/' ) === $short ) {
		return $addr;
	}
	return (string) $m[3] . ' (' . $addr . ')';
}

/**
 * Give an HTML message without a text part one. Runs after every other
 * phpmailer_init hook of ours, so a sender's own AltBody always wins.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer.
 * @return void
 */
function lynbro_smtp_add_text_part( $phpmailer ) {
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer API.
	if ( 'text/html' !== strtolower( (string) $phpmailer->ContentType ) || '' !== trim( (string) $phpmailer->AltBody ) || '' === trim( (string) $phpmailer->Body ) ) {
		return;
	}
	/**
	 * Whether to add a text/plain part to HTML mail that has none.
	 *
	 * @param bool $add Default true.
	 */
	if ( ! apply_filters( 'lynbro_smtp_text_part', true ) ) {
		return;
	}
	$phpmailer->AltBody = lynbro_smtp_html_to_text( (string) $phpmailer->Body );
	// phpcs:enable
}
add_action( 'phpmailer_init', 'lynbro_smtp_add_text_part', 1001 );

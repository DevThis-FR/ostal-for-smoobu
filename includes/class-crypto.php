<?php
/**
 * Symmetric encryption for secrets stored in the database.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts secrets with libsodium (bundled with PHP 7.2+, polyfilled by WordPress).
 * The key is derived from the site's authentication salts, so a database dump
 * alone does not reveal API secrets.
 */
class Crypto {

	const PREFIX = 'ostal1:';

	/**
	 * Derives the encryption key.
	 *
	 * @return string 32 raw bytes.
	 */
	private static function key() {
		$material = wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		if ( defined( 'OSTAL_ENCRYPTION_KEY' ) && '' !== (string) OSTAL_ENCRYPTION_KEY ) {
			$material = (string) OSTAL_ENCRYPTION_KEY;
		}
		return hash( 'sha256', 'ostal-secret|' . $material, true );
	}

	/**
	 * Encrypts a value.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			return '';
		}
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, self::key() );
		return self::PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary-safe storage of ciphertext.
	}

	/**
	 * Decrypts a value. Returns an empty string on failure.
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored || 0 !== strpos( $stored, self::PREFIX ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary-safe storage of ciphertext.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );
		} catch ( \Throwable $e ) {
			return '';
		}
		return false === $plain ? '' : $plain;
	}

	/**
	 * Returns a masked version of a secret for display.
	 *
	 * @param string $value Secret.
	 * @return string
	 */
	public static function mask( $value ) {
		$value = (string) $value;
		if ( strlen( $value ) <= 4 ) {
			return '' === $value ? '' : '••••';
		}
		return str_repeat( '•', 8 ) . substr( $value, -4 );
	}
}

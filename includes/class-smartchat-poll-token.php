<?php
/**
 * Poll token — lightweight HMAC authentication for frequent polling actions.
 *
 * The full WordPress boot issues a signed token which is embedded in the
 * page. Polling actions verify this token separately from the standard
 * WordPress nonce used by mutating chat actions.
 *
 * Token format  :  base64url( json( { sub, scope, exp } ) ) . '.' . HMAC-SHA256
 * Secret source :  WordPress auth salt.
 * Lifetime      :  12 hours (refreshed on every full-WP page load)
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Poll_Token
 */
class SmartChat_Poll_Token {

	/**
	 * Token lifetime in seconds (12 hours).
	 */
	const TTL = 43200;

	/**
	 * Issue a signed token.
	 *
	 * Called from the full WordPress context (admin-ajax.php).
	 *
	 * @param string $scope    'customer' or 'agent'.
	 * @param int    $subject  Customer ID or agent user ID.
	 * @return string Signed token string.
	 */
	public static function issue( string $scope, int $subject ): string {
		$payload = self::encode_payload( $scope, $subject );
		return $payload . '.' . self::sign( $payload );
	}

	/**
	 * Verify a token.
	 *
	 * @param string $scope    Expected scope ('customer' or 'agent').
	 * @param int    $subject  Expected subject ID.
	 * @param string $token    Token string to verify.
	 * @return bool
	 */
	public static function verify( string $scope, int $subject, string $token ): bool {
		$parts = explode( '.', $token, 2 );
		if ( count( $parts ) !== 2 ) {
			return false;
		}

		[ $payload, $provided_sig ] = $parts;

		// Constant-time comparison prevents timing attacks.
		if ( ! hash_equals( self::sign( $payload ), $provided_sig ) ) {
			return false;
		}

		$data = self::decode_payload( $payload );
		if ( ! $data ) {
			return false;
		}

		if ( time() > (int) $data['exp'] ) {
			return false;
		}

		if ( $data['scope'] !== $scope || (int) $data['sub'] !== $subject ) {
			return false;
		}

		return true;
	}

	/* -------------------------------------------------------------------------
	 * Private helpers
	 * ---------------------------------------------------------------------- */

	/**
	 * Build and base64url-encode the payload JSON.
	 *
	 * @param string $scope   Scope string.
	 * @param int    $subject Subject ID.
	 * @return string
	 */
	private static function encode_payload( string $scope, int $subject ): string {
		$json = wp_json_encode(
			array(
				'sub'   => $subject,
				'scope' => $scope,
				'exp'   => time() + self::TTL,
			)
		);
		return self::base64url_encode( $json );
	}

	/**
	 * Decode a base64url payload back to an array, or null on failure.
	 *
	 * @param string $payload Encoded payload.
	 * @return array|null
	 */
	private static function decode_payload( string $payload ): ?array {
		$json = self::base64url_decode( $payload );
		if ( false === $json ) {
			return null;
		}
		$data = json_decode( $json, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Sign a payload with HMAC-SHA256.
	 *
	 * @param string $payload Payload to sign.
	 * @return string Hex digest.
	 */
	private static function sign( string $payload ): string {
		return hash_hmac( 'sha256', $payload, self::secret() );
	}

	/**
	 * Derive the signing secret.
	 *
	 * @return string
	 */
	private static function secret(): string {
		static $secret = null;

		if ( null !== $secret ) {
			return $secret;
		}

		$raw = wp_salt( 'auth' );

		// Mix in a plugin-specific string so this secret is unique to Smart Chat
		// even if the same keys are used elsewhere.
		$secret = hash_hmac( 'sha256', 'smartchat-poll-v1', $raw );

		return $secret;
	}

	/**
	 * Base64url encode — RFC 4648 §5, no padding.
	 *
	 * @param string $data Raw bytes.
	 * @return string
	 */
	private static function base64url_encode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * Base64url decode.
	 *
	 * @param string $data Encoded string.
	 * @return string|false
	 */
	private static function base64url_decode( string $data ) {
		$pad = str_repeat( '=', 3 - ( 3 + strlen( $data ) ) % 4 );
		return base64_decode( strtr( $data, '-_', '+/' ) . $pad );
	}
}

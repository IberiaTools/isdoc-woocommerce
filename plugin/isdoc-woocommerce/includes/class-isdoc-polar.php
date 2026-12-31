<?php
/**
 * ISDOC WooCommerce — Optional Polar.sh Pro License Client.
 *
 * Strictly opt-in: outbound HTTP requests to api.polar.sh occur ONLY when an
 * administrator explicitly provides and saves a Pro license key.
 * Responses are cached via WordPress transients for 24 hours.
 */

defined( 'ABSPATH' ) || exit;

class ISDOC_WC_Polar {

	public const POLAR_ORG_ID     = '64b00d54-f5e2-4965-8573-1ea974c40cda';
	public const VALIDATE_URL     = 'https://api.polar.sh/v1/customer-portal/license-keys/validate';
	public const OPTION_KEY       = 'isdoc_wc_license_key';
	public const TRANSIENT_KEY    = 'isdoc_wc_polar_license_status';
	public const CACHE_TTL_SEC    = DAY_IN_SECONDS; // 24 hours.

	/**
	 * Return saved license key (trimmed) or empty string.
	 */
	public function get_saved_license_key(): string {
		$val = get_option( self::OPTION_KEY, '' );
		return is_string( $val ) ? trim( $val ) : '';
	}

	/**
	 * Validate a Polar.sh license key server-side with 24h transient cache.
	 *
	 * @param string $license_key License key provided by site admin.
	 * @param bool   $force       Bypass transient cache when true.
	 */
	public function validate_license( string $license_key, bool $force = false ): array {
		$trimmed = trim( $license_key );
		if ( '' === $trimmed ) {
			delete_transient( self::TRANSIENT_KEY );
			return array(
				'active' => false,
				'plan'   => 'free',
				'status' => 'none',
				'cached' => false,
			);
		}

		$key_hash = hash( 'sha256', $trimmed );
		if ( ! $force ) {
			$cached = get_transient( self::TRANSIENT_KEY );
			if ( is_array( $cached ) && ( $cached['key_hash'] ?? '' ) === $key_hash ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		$response = wp_remote_post(
			self::VALIDATE_URL,
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'key'             => $trimmed,
						'organization_id' => self::POLAR_ORG_ID,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'active' => false,
				'plan'   => 'free',
				'status' => 'unreachable',
				'cached' => false,
				'error'  => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		$raw_status = is_array( $body ) ? strtolower( (string) ( $body['status'] ?? '' ) ) : '';
		$is_active  = $code >= 200 && $code < 300 && in_array( $raw_status, array( 'granted', 'active' ), true );

		$verdict = array(
			'active'   => $is_active,
			'plan'     => $is_active ? 'pro' : 'free',
			'status'   => $is_active ? 'active' : ( '' !== $raw_status ? $raw_status : 'invalid' ),
			'key_hash' => $key_hash,
			'cached'   => false,
		);

		set_transient( self::TRANSIENT_KEY, $verdict, self::CACHE_TTL_SEC );

		return $verdict;
	}

	/**
	 * Check whether Pro features are currently unlocked.
	 */
	public function is_pro_active(): bool {
		$key = $this->get_saved_license_key();
		if ( '' === $key ) {
			return false;
		}
		$status = $this->validate_license( $key, false );
		return ! empty( $status['active'] );
	}

	/**
	 * Return current license summary without triggering outbound calls if no key is configured.
	 */
	public function get_status(): array {
		$key = $this->get_saved_license_key();
		if ( '' === $key ) {
			return array(
				'active' => false,
				'plan'   => 'free',
				'status' => 'none',
				'cached' => false,
			);
		}
		return $this->validate_license( $key, false );
	}

	/**
	 * Feature gates for upcoming Pro capabilities ($19/mo via Polar.sh MoR).
	 */
	public function supports_batch_zip(): bool {
		return $this->is_pro_active();
	}

	public function supports_credit_notes(): bool {
		return $this->is_pro_active();
	}

	public function supports_ares_lookup(): bool {
		return $this->is_pro_active();
	}

	/**
	 * Clear cached validation state.
	 */
	public function clear_cache(): void {
		delete_transient( self::TRANSIENT_KEY );
	}
}

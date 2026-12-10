<?php
/**
 * Checks one URL and classifies the result.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTTP checks with false-alarm protection.
 *
 * A link is only called "broken" when the answer is unambiguous (404, 410,
 * a domain that does not exist on two checks, or repeated server errors).
 * Sites that block automated requests (401, 403, 429, 999) or time out are
 * put under "Needs review" instead, because they usually work in a browser.
 */
class Steady_LC_Checker {

	/**
	 * Status codes that mean "the site refused an automated request".
	 *
	 * @var int[]
	 */
	const BLOCKED_CODES = array( 401, 403, 429, 451, 999 );

	/**
	 * Honest user agent naming the plugin.
	 *
	 * @return string
	 */
	public static function user_agent() {
		return sprintf( 'SteadyLinkChecker/%s (WordPress link checker; +https://wordpress.org/plugins/steady-link-checker/)', STEADY_LC_VERSION );
	}

	/**
	 * Request a URL: HEAD first, then a small GET if HEAD fails.
	 *
	 * @param string $url URL.
	 * @return array ['code' => int, 'final_url' => string, 'error' => string]
	 */
	public static function request( $url ) {
		$args = array(
			'timeout'     => (int) Steady_LC_Settings::get( 'timeout' ),
			'redirection' => 5,
			'user-agent'  => self::user_agent(),
			'headers'     => array( 'Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8' ),
		);

		/**
		 * Filters the HTTP arguments used for link checks.
		 *
		 * @param array  $args Arguments for wp_safe_remote_*().
		 * @param string $url  URL being checked.
		 */
		$args = apply_filters( 'steady_lc_request_args', $args, $url );

		$result = self::read( wp_safe_remote_head( $url, $args ), $url );
		if ( '' !== $result['error'] || $result['code'] >= 400 ) {
			// Many servers reject HEAD; confirm with a GET that stops after 32 KB.
			$args['limit_response_size'] = 32768;
			$result                      = self::read( wp_safe_remote_get( $url, $args ), $url );
		}
		return $result;
	}

	/**
	 * Read a response.
	 *
	 * @param array|WP_Error $response Response.
	 * @param string         $url      Requested URL.
	 * @return array
	 */
	private static function read( $response, $url ) {
		if ( is_wp_error( $response ) ) {
			return array(
				'code'      => 0,
				'final_url' => $url,
				'error'     => $response->get_error_message(),
			);
		}
		$final = $url;
		if ( isset( $response['http_response'] ) && $response['http_response'] instanceof WP_HTTP_Requests_Response ) {
			$object = $response['http_response']->get_response_object();
			if ( ! empty( $object->url ) ) {
				$final = (string) $object->url;
			}
		}
		return array(
			'code'      => (int) wp_remote_retrieve_response_code( $response ),
			'final_url' => $final,
			'error'     => '',
		);
	}

	/**
	 * Turn a request result into the fields to save.
	 *
	 * @param object $link   Link row.
	 * @param array  $result Result of request().
	 * @return array Column => value.
	 */
	public static function classify( $link, array $result ) {
		$code    = (int) $result['code'];
		$fails   = (int) $link->fail_count;
		$recheck = max( 1, (int) Steady_LC_Settings::get( 'recheck_days' ) ) * DAY_IN_SECONDS;
		$status  = 'review';
		$message = '';
		$next    = 3 * DAY_IN_SECONDS;
		$final   = '';

		if ( $code >= 200 && $code < 400 ) {
			$fails = 0;
			$next  = $recheck;
			if ( self::same_url( $link->url, $result['final_url'] ) ) {
				$status = 'ok';
			} else {
				$status = 'redirect';
				$final  = $result['final_url'];
				/* translators: %s: final URL. */
				$message = sprintf( __( 'Redirects to %s', 'steady-link-checker' ), $final );
			}
		} elseif ( 404 === $code || 410 === $code ) {
			++$fails;
			$status  = 'broken';
			$next    = DAY_IN_SECONDS;
			$message = 404 === $code ? __( 'Page not found', 'steady-link-checker' ) : __( 'Page removed permanently', 'steady-link-checker' );
		} elseif ( in_array( $code, self::BLOCKED_CODES, true ) ) {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'The site refused an automated check (HTTP %d). It probably works in a browser: open it to confirm.', 'steady-link-checker' ), $code );
		} elseif ( $code >= 500 ) {
			++$fails;
			$status = $fails >= 3 ? 'broken' : 'review';
			$next   = 6 * HOUR_IN_SECONDS;
			/* translators: 1: HTTP status code, 2: number of failed checks. */
			$message = sprintf( __( 'Server error (HTTP %1$d) on %2$d check(s) in a row.', 'steady-link-checker' ), $code, $fails );
		} elseif ( $code >= 400 ) {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'Unusual response (HTTP %d). Open it in a browser to confirm.', 'steady-link-checker' ), $code );
		} else {
			$error = (string) $result['error'];
			++$fails;
			if ( preg_match( '/resolve host|cURL error 6\b|getaddrinfo|not known/i', $error ) ) {
				$status  = $fails >= 2 ? 'broken' : 'review';
				$next    = $fails >= 2 ? DAY_IN_SECONDS : 2 * HOUR_IN_SECONDS;
				$message = __( 'Domain not found.', 'steady-link-checker' );
			} elseif ( preg_match( '/timed out|cURL error 28\b/i', $error ) ) {
				$status = $fails >= 3 ? 'broken' : 'review';
				$next   = 6 * HOUR_IN_SECONDS;
				/* translators: %d: number of failed checks. */
				$message = sprintf( __( 'No answer before the timeout on %d check(s) in a row.', 'steady-link-checker' ), $fails );
			} elseif ( preg_match( '/SSL|certificate|cURL error (35|51|58|60)\b/i', $error ) ) {
				$message = __( 'Security certificate problem. Visitors may see a warning.', 'steady-link-checker' );
			} elseif ( false !== stripos( $error, 'valid URL' ) ) {
				$next    = 30 * DAY_IN_SECONDS;
				$message = __( 'Not checked: the address points to a private network.', 'steady-link-checker' );
			} else {
				$message = $error;
			}
		}

		return array(
			'status'     => $status,
			'http_code'  => $code,
			'final_url'  => $final,
			'message'    => mb_substr( wp_strip_all_tags( $message ), 0, 250 ),
			'fail_count' => $fails,
			'next_check' => gmdate( 'Y-m-d H:i:s', time() + $next ),
		);
	}

	/**
	 * Compare URLs ignoring a trailing slash.
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	private static function same_url( $a, $b ) {
		return untrailingslashit( $a ) === untrailingslashit( $b );
	}
}

<?php
/**
 * HTML helpers: find, replace and remove links in post content.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Link extraction and editing on HTML strings.
 */
class Steady_LC_Html {

	const ANCHOR_PATTERN = '#<a\b[^>]*>(.*?)</a>#is';

	/**
	 * Turn an href/src value into an absolute http(s) URL, or '' to skip it.
	 *
	 * @param string $url  Raw attribute value.
	 * @param string $base URL of the page the value appears on.
	 * @return string
	 */
	public static function normalize( $url, $base = '' ) {
		$url = trim( (string) $url );
		if ( '' === $url || '#' === $url[0] ) {
			return '';
		}
		if ( preg_match( '#^(mailto|tel|sms|javascript|data|ftp|file|skype|callto|fax|whatsapp):#i', $url ) ) {
			return '';
		}

		$home   = wp_parse_url( home_url( '/' ) );
		$scheme = isset( $home['scheme'] ) ? $home['scheme'] : 'https';
		$origin = $scheme . '://' . ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		if ( 0 === strpos( $url, '//' ) ) {
			$url = $scheme . ':' . $url;
		} elseif ( '/' === $url[0] ) {
			$url = $origin . $url;
		} elseif ( ! preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $url ) ) {
			$base     = '' !== $base ? $base : home_url( '/' );
			$base     = preg_replace( '/[?#].*$/', '', $base );
			$base_dir = preg_replace( '#[^/]*$#', '', $base );
			$url      = $base_dir . $url;
		}

		if ( ! preg_match( '#^https?://[^/\s]+#i', $url ) ) {
			return '';
		}

		$fragment = strpos( $url, '#' );
		if ( false !== $fragment ) {
			$url = substr( $url, 0, $fragment );
		}

		return str_replace( ' ', '%20', self::remove_dot_segments( $url ) );
	}

	/**
	 * Resolve "./" and "../" in the path of an absolute URL.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	private static function remove_dot_segments( $url ) {
		if ( ! preg_match( '#^(https?://[^/?\#]+)(/[^?\#]*)(.*)$#i', $url, $parts ) || ! preg_match( '#/\.\.?(/|$)#', $parts[2] ) ) {
			return $url;
		}
		$segments = explode( '/', $parts[2] );
		$out      = array();
		foreach ( $segments as $segment ) {
			if ( '..' === $segment ) {
				if ( count( $out ) > 1 ) {
					array_pop( $out );
				}
			} elseif ( '.' !== $segment ) {
				$out[] = $segment;
			}
		}
		$last = end( $segments );
		if ( '.' === $last || '..' === $last ) {
			$out[] = '';
		}
		$path = implode( '/', $out );
		return $parts[1] . ( '' === $path ? '/' : $path ) . $parts[3];
	}

	/**
	 * Is the URL excluded by the user's patterns?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_excluded( $url ) {
		// Links into the dashboard or login screen only work when logged in.
		foreach ( array( admin_url(), site_url( 'wp-login.php' ) ) as $private ) {
			if ( 0 === stripos( $url, $private ) ) {
				return true;
			}
		}
		foreach ( Steady_LC_Settings::exclusions() as $pattern ) {
			if ( false !== stripos( $url, $pattern ) ) {
				return true;
			}
		}
		/**
		 * Filters whether a URL is skipped.
		 *
		 * @param bool   $excluded Whether the URL is skipped.
		 * @param string $url      The URL.
		 */
		return (bool) apply_filters( 'steady_lc_is_excluded', false, $url );
	}

	/**
	 * Find links and images in HTML.
	 *
	 * @param string $html   HTML.
	 * @param string $base   Page URL for relative links.
	 * @param bool   $images Include <img> sources.
	 * @return array List of ['url' => , 'element' => 'a'|'img', 'text' => ].
	 */
	public static function extract( $html, $base = '', $images = true ) {
		$found = array();
		$seen  = array();
		$html  = (string) $html;

		if ( preg_match_all( self::ANCHOR_PATTERN, $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$url = self::normalize( self::attribute( $match[0], 'A', 'href' ), $base );
				if ( '' === $url || self::is_excluded( $url ) || isset( $seen[ 'a' . $url ] ) ) {
					continue;
				}
				$seen[ 'a' . $url ] = true;
				$found[]            = array(
					'url'     => $url,
					'element' => 'a',
					'text'    => self::anchor_text( $match[1] ),
				);
			}
		}

		if ( $images ) {
			$processor = new WP_HTML_Tag_Processor( $html );
			while ( $processor->next_tag( 'img' ) ) {
				$url = self::normalize( (string) $processor->get_attribute( 'src' ), $base );
				if ( '' === $url || self::is_excluded( $url ) || isset( $seen[ 'img' . $url ] ) ) {
					continue;
				}
				$seen[ 'img' . $url ] = true;
				$alt                  = $processor->get_attribute( 'alt' );
				$found[]              = array(
					'url'     => $url,
					'element' => 'img',
					'text'    => is_string( $alt ) ? $alt : '',
				);
			}
		}

		return $found;
	}

	/**
	 * Replace a URL in every matching href and src.
	 *
	 * @param string $html    HTML.
	 * @param string $old_url Normalized old URL.
	 * @param string $new_url New URL.
	 * @param string $base    Page URL.
	 * @return string Updated HTML.
	 */
	public static function replace_url( $html, $old_url, $new_url, $base = '' ) {
		$processor = new WP_HTML_Tag_Processor( (string) $html );
		while ( $processor->next_tag() ) {
			$tag  = $processor->get_tag();
			$attr = 'A' === $tag ? 'href' : ( 'IMG' === $tag ? 'src' : '' );
			if ( '' === $attr ) {
				continue;
			}
			$value = $processor->get_attribute( $attr );
			if ( is_string( $value ) && self::normalize( $value, $base ) === $old_url ) {
				$processor->set_attribute( $attr, $new_url );
				if ( 'IMG' === $tag ) {
					$processor->remove_attribute( 'srcset' );
				}
			}
		}
		return $processor->get_updated_html();
	}

	/**
	 * Remove <a> tags pointing at a URL, keeping their inner content.
	 *
	 * @param string $html    HTML.
	 * @param string $old_url Normalized URL.
	 * @param string $base    Page URL.
	 * @return string Updated HTML.
	 */
	public static function unlink( $html, $old_url, $base = '' ) {
		return preg_replace_callback(
			self::ANCHOR_PATTERN,
			static function ( $found ) use ( $old_url, $base ) {
				$url = self::normalize( self::attribute( $found[0], 'A', 'href' ), $base );
				return $url === $old_url ? $found[1] : $found[0];
			},
			(string) $html
		);
	}

	/**
	 * Read one attribute of the first tag in a snippet.
	 *
	 * @param string $snippet HTML snippet.
	 * @param string $tag     Tag name.
	 * @param string $name    Attribute.
	 * @return string
	 */
	private static function attribute( $snippet, $tag, $name ) {
		$processor = new WP_HTML_Tag_Processor( $snippet );
		if ( ! $processor->next_tag( $tag ) ) {
			return '';
		}
		$value = $processor->get_attribute( $name );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Plain anchor text.
	 *
	 * @param string $inner Inner HTML of the link.
	 * @return string
	 */
	private static function anchor_text( $inner ) {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $inner ) ) );
		if ( '' === $text && false !== stripos( $inner, '<img' ) ) {
			$text = __( '[image]', 'steady-link-checker' );
		}
		return $text;
	}
}

<?php
/**
 * Page audit: fetches a page of this site and measures what it loads.
 * Everything reported is measured from the real HTML response and local files.
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMDocument properties.

/**
 * Page audit.
 */
class PageLean_Audit {

	/**
	 * Create a short-lived token that lets one request see the page with
	 * PageLean optimisations applied (used for before/after comparison).
	 *
	 * @return string
	 */
	public static function create_preview_token() {
		$token = wp_generate_password( 32, false, false );
		set_transient( 'pagelean_preview_' . $token, 1, 5 * MINUTE_IN_SECONDS );
		return $token;
	}

	/**
	 * Is the current front-end request a valid preview request?
	 *
	 * @return bool
	 */
	public static function is_preview_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only token check, the token itself is the secret.
		if ( empty( $_GET['pagelean_preview'] ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
		$token = sanitize_key( wp_unslash( $_GET['pagelean_preview'] ) );
		return '' !== $token && (bool) get_transient( 'pagelean_preview_' . $token );
	}

	/**
	 * Only URLs on this site may be audited.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_local_url( $url ) {
		$home = wp_parse_url( home_url() );
		$test = wp_parse_url( $url );
		if ( empty( $test['host'] ) || empty( $home['host'] ) ) {
			return false;
		}
		return strtolower( $test['host'] ) === strtolower( $home['host'] );
	}

	/**
	 * Audit one URL.
	 *
	 * @param string $url       URL on this site.
	 * @param bool   $optimized Apply PageLean optimisations for this request.
	 * @return array|WP_Error
	 */
	public static function run( $url, $optimized = false ) {
		$url = esc_url_raw( $url );
		if ( ! $url || ! self::is_local_url( $url ) ) {
			return new WP_Error( 'pagelean_url', __( 'Only pages of this site can be audited.', 'pagelean' ) );
		}

		$args = array( 'pagelean_nocache' => wp_rand( 1000, 999999 ) );
		if ( $optimized ) {
			$args['pagelean_preview'] = self::create_preview_token();
		}
		$fetch = add_query_arg( $args, $url );

		$start    = microtime( true );
		$response = wp_remote_get(
			$fetch,
			array(
				'timeout'     => 30,
				'redirection' => 3,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'user-agent'  => 'PageLean/' . PAGELEAN_VERSION . '; ' . home_url(),
			)
		);
		$ms       = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'pagelean_fetch',
				/* translators: %s: error message. */
				sprintf( __( 'The page could not be loaded from the server (loopback request failed): %s', 'pagelean' ), $response->get_error_message() )
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$html = (string) wp_remote_retrieve_body( $response );
		if ( $code >= 400 || '' === $html ) {
			return new WP_Error(
				'pagelean_status',
				/* translators: %d: HTTP status code. */
				sprintf( __( 'The page returned HTTP status %d, so it cannot be measured.', 'pagelean' ), $code )
			);
		}

		$result                = self::analyze_html( $html );
		$result['url']         = $url;
		$result['status']      = $code;
		$result['response_ms'] = $ms;
		$result['optimized']   = (bool) $optimized;
		$result['measured_at'] = time();
		$result['findings']    = self::findings( $result );
		return $result;
	}

	/**
	 * Analyse HTML.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	public static function analyze_html( $html ) {
		$data = array(
			'html_bytes'          => strlen( $html ),
			'dom_nodes'           => 0,
			'max_depth'           => 0,
			'elementor_elements'  => 0,
			'widgets'             => array(),
			'styles'              => array(),
			'scripts'             => array(),
			'inline_style_bytes'  => 0,
			'inline_script_bytes' => 0,
			'render_blocking_js'  => 0,
			'google_fonts'        => 0,
			'icon_fonts'          => array(),
			'images'              => 0,
			'images_no_size'      => 0,
			'images_no_lazy'      => 0,
			'local_asset_bytes'   => 0,
			'elementor_assets'    => 0,
			'elementor_bytes'     => 0,
		);

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $data;
		}

		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		// DOM size and depth (elements only, like Lighthouse).
		$root = $doc->documentElement;
		if ( $root ) {
			$stack = array( array( $root, 1 ) );
			while ( $stack ) {
				list( $node, $depth ) = array_pop( $stack );
				++$data['dom_nodes'];
				if ( $depth > $data['max_depth'] ) {
					$data['max_depth'] = $depth;
				}
				$class = $node->getAttribute( 'class' );
				if ( $class && preg_match( '/(^|\s)elementor-element(\s|$)/', $class ) ) {
					++$data['elementor_elements'];
				}
				$widget = $node->getAttribute( 'data-widget_type' );
				if ( $widget ) {
					$name = sanitize_key( strtok( $widget, '.' ) );
					if ( ! isset( $data['widgets'][ $name ] ) ) {
						$data['widgets'][ $name ] = 0;
					}
					++$data['widgets'][ $name ];
				}
				foreach ( $node->childNodes as $child ) {
					if ( XML_ELEMENT_NODE === $child->nodeType ) {
						$stack[] = array( $child, $depth + 1 );
					}
				}
			}
		}
		arsort( $data['widgets'] );

		$elementor_markers = self::elementor_url_markers();

		// Stylesheets.
		foreach ( $doc->getElementsByTagName( 'link' ) as $link ) {
			$rel = strtolower( (string) $link->getAttribute( 'rel' ) );
			if ( false === strpos( $rel, 'stylesheet' ) ) {
				continue;
			}
			$href             = (string) $link->getAttribute( 'href' );
			$handle           = preg_replace( '/-css$/', '', (string) $link->getAttribute( 'id' ) );
			$data['styles'][] = self::asset_row( $href, $handle, $elementor_markers, $data );
			if ( 0 === strpos( $handle, 'google-fonts-' ) || 0 === strpos( $handle, 'elementor-gf-' ) ) {
				++$data['google_fonts'];
			}
			if ( preg_match( '/^(elementor-icons|font-awesome|fontawesome)/', $handle ) ) {
				$data['icon_fonts'][] = $handle;
			}
		}

		// Inline styles.
		foreach ( $doc->getElementsByTagName( 'style' ) as $style ) {
			$data['inline_style_bytes'] += strlen( $style->textContent );
		}

		// Scripts.
		$head = $doc->getElementsByTagName( 'head' )->item( 0 );
		foreach ( $doc->getElementsByTagName( 'script' ) as $script ) {
			$src = (string) $script->getAttribute( 'src' );
			if ( '' === $src ) {
				$type = strtolower( (string) $script->getAttribute( 'type' ) );
				if ( '' === $type || false !== strpos( $type, 'javascript' ) || 'module' === $type ) {
					$data['inline_script_bytes'] += strlen( $script->textContent );
				}
				continue;
			}
			$handle            = preg_replace( '/-js$/', '', (string) $script->getAttribute( 'id' ) );
			$row               = self::asset_row( $src, $handle, $elementor_markers, $data );
			$in_head           = $head && self::is_inside( $script, $head );
			$row['blocking']   = $in_head && ! $script->hasAttribute( 'defer' ) && ! $script->hasAttribute( 'async' ) && 'module' !== strtolower( (string) $script->getAttribute( 'type' ) );
			$data['scripts'][] = $row;
			if ( $row['blocking'] ) {
				++$data['render_blocking_js'];
			}
		}

		// Images.
		$index = 0;
		foreach ( $doc->getElementsByTagName( 'img' ) as $img ) {
			++$data['images'];
			++$index;
			if ( ! $img->hasAttribute( 'width' ) || ! $img->hasAttribute( 'height' ) ) {
				++$data['images_no_size'];
			}
			if ( $index > 3 && 'lazy' !== strtolower( (string) $img->getAttribute( 'loading' ) ) ) {
				++$data['images_no_lazy'];
			}
		}

		return $data;
	}

	/**
	 * Is $node inside $ancestor?
	 *
	 * @param DOMNode $node     Node.
	 * @param DOMNode $ancestor Ancestor.
	 * @return bool
	 */
	private static function is_inside( $node, $ancestor ) {
		$parent = $node->parentNode;
		while ( $parent ) {
			if ( $parent->isSameNode( $ancestor ) ) {
				return true;
			}
			$parent = $parent->parentNode;
		}
		return false;
	}

	/**
	 * URL fragments that identify Elementor assets.
	 *
	 * @return string[]
	 */
	public static function elementor_url_markers() {
		$markers = array( '/plugins/elementor/', '/plugins/elementor-pro/' );
		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['baseurl'] ) ) {
			$path = wp_parse_url( trailingslashit( $uploads['baseurl'] ) . 'elementor/', PHP_URL_PATH );
			if ( $path ) {
				$markers[] = $path;
			}
		}
		return $markers;
	}

	/**
	 * Does this URL belong to Elementor?
	 *
	 * @param string   $url     URL.
	 * @param string[] $markers Markers.
	 * @return bool
	 */
	public static function is_elementor_url( $url, $markers = null ) {
		if ( null === $markers ) {
			$markers = self::elementor_url_markers();
		}
		foreach ( $markers as $marker ) {
			if ( false !== strpos( (string) $url, $marker ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build an asset row with local file size when the file is on this server.
	 *
	 * @param string $url     URL.
	 * @param string $handle  Handle guessed from id attribute.
	 * @param array  $markers Elementor markers.
	 * @param array  $data    Totals (by reference).
	 * @return array
	 */
	private static function asset_row( $url, $handle, $markers, &$data ) {
		$url   = html_entity_decode( $url, ENT_QUOTES );
		$local = self::is_local_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url ) || ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) );
		$size  = $local ? self::local_file_size( $url ) : null;
		$elem  = self::is_elementor_url( $url, $markers );
		if ( null !== $size ) {
			$data['local_asset_bytes'] += $size;
		}
		if ( $elem ) {
			++$data['elementor_assets'];
			$data['elementor_bytes'] += (int) $size;
		}
		return array(
			'handle'    => sanitize_text_field( $handle ),
			'url'       => esc_url_raw( $url ),
			'local'     => $local,
			'bytes'     => $size,
			'elementor' => $elem,
		);
	}

	/**
	 * Map a local asset URL to a file and return its size.
	 *
	 * @param string $url URL.
	 * @return int|null Null when the file cannot be found.
	 */
	public static function local_file_size( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! $path ) {
			return null;
		}
		$path = rawurldecode( $path );
		if ( false !== strpos( $path, '..' ) ) {
			return null;
		}

		$map = array(
			wp_parse_url( content_url(), PHP_URL_PATH )   => WP_CONTENT_DIR,
			wp_parse_url( includes_url(), PHP_URL_PATH )  => ABSPATH . WPINC,
			wp_parse_url( site_url( '/' ), PHP_URL_PATH ) => untrailingslashit( ABSPATH ),
		);
		foreach ( $map as $prefix => $dir ) {
			$prefix = untrailingslashit( (string) $prefix );
			if ( '' === $prefix || 0 === strpos( $path, $prefix . '/' ) ) {
				$file = $dir . substr( $path, strlen( $prefix ) );
				if ( is_file( $file ) && is_readable( $file ) ) {
					return (int) filesize( $file );
				}
			}
		}
		return null;
	}

	/**
	 * Turn measurements into findings.
	 *
	 * @param array $r Result.
	 * @return array[]
	 */
	public static function findings( $r ) {
		$f = array();

		if ( $r['dom_nodes'] > 1400 ) {
			$f[] = array(
				'level' => 'bad',
				/* translators: %s: number of DOM elements. */
				'text'  => sprintf( __( 'Very large DOM: %s elements. Google recommends fewer than 1,400. Remove unneeded sections, inner sections and wrapper containers, or enable Elementor "Optimized Markup".', 'pagelean' ), number_format_i18n( $r['dom_nodes'] ) ),
			);
		} elseif ( $r['dom_nodes'] > 800 ) {
			$f[] = array(
				'level' => 'warn',
				/* translators: %s: number of DOM elements. */
				'text'  => sprintf( __( 'Large DOM: %s elements (warning starts at about 800).', 'pagelean' ), number_format_i18n( $r['dom_nodes'] ) ),
			);
		}
		if ( $r['max_depth'] > 32 ) {
			$f[] = array(
				'level' => 'warn',
				/* translators: %d: nesting depth. */
				'text'  => sprintf( __( 'Deep nesting: %d levels. Flatten nested sections and containers.', 'pagelean' ), $r['max_depth'] ),
			);
		}
		$css = count( $r['styles'] );
		if ( $css > 15 ) {
			$f[] = array(
				'level' => 'warn',
				/* translators: %d: number of stylesheets. */
				'text'  => sprintf( __( '%d stylesheet files are loaded. Each one delays rendering.', 'pagelean' ), $css ),
			);
		}
		if ( $r['render_blocking_js'] > 0 ) {
			$f[] = array(
				'level' => 'warn',
				/* translators: %d: number of scripts. */
				'text'  => sprintf( _n( '%d script in the page head blocks rendering (no defer/async).', '%d scripts in the page head block rendering (no defer/async).', $r['render_blocking_js'], 'pagelean' ), $r['render_blocking_js'] ),
			);
		}
		if ( $r['google_fonts'] > 0 ) {
			$f[] = array(
				'level' => 'warn',
				/* translators: %d: number of font stylesheets. */
				'text'  => sprintf( __( 'Elementor loads %d Google Fonts stylesheet(s). Turn them off if your theme provides fonts, or load them locally.', 'pagelean' ), $r['google_fonts'] ),
			);
		}
		if ( ! empty( $r['icon_fonts'] ) ) {
			$f[] = array(
				'level' => 'info',
				/* translators: %s: list of icon font handles. */
				'text'  => sprintf( __( 'Icon fonts loaded: %s. Elementor "Inline Font Icons" renders icons as SVG instead.', 'pagelean' ), implode( ', ', $r['icon_fonts'] ) ),
			);
		}
		if ( $r['images_no_size'] > 0 ) {
			$f[] = array(
				'level' => 'warn',
				/* translators: %d: number of images. */
				'text'  => sprintf( _n( '%d image has no width/height (causes layout shift).', '%d images have no width/height (causes layout shift).', $r['images_no_size'], 'pagelean' ), $r['images_no_size'] ),
			);
		}
		if ( $r['images_no_lazy'] > 0 ) {
			$f[] = array(
				'level' => 'info',
				/* translators: %d: number of images. */
				'text'  => sprintf( _n( '%d image below the first three is not lazy-loaded.', '%d images below the first three are not lazy-loaded.', $r['images_no_lazy'], 'pagelean' ), $r['images_no_lazy'] ),
			);
		}
		if ( $r['local_asset_bytes'] > 1024 * 1024 ) {
			$f[] = array(
				'level' => 'warn',
				/* translators: %s: size. */
				'text'  => sprintf( __( 'CSS and JavaScript files from this server weigh %s in total (uncompressed).', 'pagelean' ), size_format( $r['local_asset_bytes'], 1 ) ),
			);
		}
		if ( 0 === $r['elementor_elements'] && $r['elementor_assets'] > 0 ) {
			$f[] = array(
				'level' => 'bad',
				/* translators: %d: number of files. */
				'text'  => sprintf( __( 'This page has no Elementor content but loads %d Elementor files. Turn on "Unload Elementor where it is not used".', 'pagelean' ), $r['elementor_assets'] ),
			);
		}
		if ( $r['response_ms'] > 1500 ) {
			$f[] = array(
				'level' => 'warn',
				/* translators: %s: milliseconds. */
				'text'  => sprintf( __( 'The server needed %s ms to return the HTML. Consider page caching.', 'pagelean' ), number_format_i18n( $r['response_ms'] ) ),
			);
		}
		if ( empty( $f ) ) {
			$f[] = array(
				'level' => 'good',
				'text'  => __( 'No major problems found on this page.', 'pagelean' ),
			);
		}
		return $f;
	}
}

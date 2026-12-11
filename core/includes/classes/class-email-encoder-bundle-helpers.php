<?php

namespace Legacy\EmailEncoderBundle;

class Email_Encoder_Helpers {

	/**
	 * Checks if the parsed param is available on the current site
	 *
	 * @param $param
	 * @return bool
	 */
	public function is_page( ?string $param ): bool {
		if( empty( $param ) ){
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compares the admin page slug; nothing is changed.
		if( isset( $_GET['page'] ) && is_string( $_GET['page'] ) && sanitize_text_field( wp_unslash( $_GET['page'] ) ) === $param ) {
			return true;
		}

		return false;
	}

	/**
	 * Creates a formatted admin notice
	 *
	 * @param string|array< string > $content - notice content
	 * @param string $type - Status of the specified notice
	 * @param bool $is_dismissible - If the message should be dismissible
	 * @return string - The formatted admin notice
	 */
	public function create_admin_notice( $content, $type = 'info', $is_dismissible = true ) {
		if( empty( $content ) )
			return '';

		/**
		 * Block an admin notice based onn the specified values
		 */
		$throwit = apply_filters( 'eeb/helpers/throw_admin_notice', true, $content, $type, $is_dismissible );
		if( ! $throwit )
			return '';

		if( $is_dismissible !== true ) {
			$isit = '';
		} else {
			$isit = 'is-dismissible';
		}


		switch( $type ) {
			case 'info':
				$notice = 'notice-info';
				break;
			case 'success':
				$notice = 'notice-success';
				break;
			case 'warning':
				$notice = 'notice-warning';
				break;
			case 'error':
				$notice = 'notice-error';
				break;
			default:
				$notice = 'notice-info';
				break;
		}

		if( is_array( $content ) ) {
			$validated_content = sprintf( $content[0], $content[1] );
        } else {
			$validated_content = $content;
        }

		ob_start();
		?>
		<div class="notice <?php echo esc_attr( $notice ); ?> <?php echo esc_attr( $isit ); ?>">
			<p><?php echo wp_kses_post( $validated_content ); ?></p>
		</div>
		<?php
		$res = ob_get_clean();

		return (string) $res;
	}

	/**
	 * Formats a specific date to datetime
	 *
	 * @param non-empty-string $date
	 * @return \DateTime
	 */
	public function get_datetime( $date ) {
		$date_new = gmdate( 'Y-m-d H:i:s', (int) strtotime( $date ) );
		$date_new_formatted = new \DateTime( $date_new );

		return $date_new_formatted;
	}

	/**
	 * Builds an url out of the mai values
	 *
	 * @param string $url - the default url to set the params to
	 * @param array< string, string > $args - the available args
	 * @return string - the url
	 */
	public function built_url( string $url, array $args = [] ): string {
		if( ! empty( $args ) ) {
			$url .= '?' . http_build_query( $args );
		}

		return $url;
	}

	/**
	 * Get Parameters from URL string
	 *
	 * @param string $url - the url
	 * @return array< mixed > - the parameters of the url
	 */
	public function get_parameters_from_url( $url ) {

		$parts = wp_parse_url( $url );
        $url_parameter = [];

        if ( ! empty( $parts['query'] ) ) {
            parse_str( $parts['query'], $url_parameter );
        }

		return empty( $url_parameter ) ? [] : $url_parameter;
	}

	/**
	 * Builds an url out of the main values
	 *
	 * @param bool $with_args
	 * @return string
	 */
	public function get_current_url( $with_args = true ) {

		$current_url = is_ssl() ? 'https://' : 'http://';

		$host_part   = isset( $_SERVER['SERVER_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_NAME'] ) ) : '';
		$http_host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		if( $http_host !== '' && strpos( $host_part, $http_host ) === false ) {

		    //Validate against HTTP_HOST in case SERVER_NAME has no "www" set
			if( strpos( $http_host, '://www.' ) !== false && strpos( $host_part, '://www.' ) === false ) {
				$host_part = str_replace( '://', '://www.', $host_part );
			}

		}

		$current_url .= $host_part . $request_uri;

	    if( $with_args ) {
	        return $current_url;
        } else {
	        return strtok( $current_url, '?' );
        }
	}

	/**
     * This is the opponent of JavaScripts decodeURIComponent()
     * @link http://stackoverflow.com/questions/1734250/what-is-the-equivalent-of-javascripts-encodeuricomponent-in-php
     * @param string $content
     * @return string
     */
    public function encode_uri_components( $content ) {
        $revert = array( '%21'=>'!', '%2A'=>'*', '%27'=>"'", '%28'=>'(', '%29'=>')' );
        return strtr( rawurlencode( $content ), $revert );
	}

	/**
	 * Generate a random bool value
	 *
	 * @return bool
	 */
	public function get_random_bool() {
		return ( wp_rand( 0, 1 ) == 1 ) ? true : false;
	}

	/**
	 * Better attribute parsing for HTML strings
	 *
	 * @since 2.1.4
     * @param string $text
	 * @return mixed Array of attributes (empty when none are found), as filtered by eeb/helpers/parse_html_attributes
	 */
	public function parse_html_attributes( string $text ) {

		$attributes = $this->parse_atts_literal( $text );

		// An attribute name with an @ (Alpine's @click="...") is not matched by
		// shortcode_parse_atts(), which returns it as an unnamed value: split it back into
		// name and value. Unnamed values only: a named attribute whose value starts with "@"
		// (title="@handle") is just text, and expanding it let a visitor turn the title of a
		// link in a comment into a new attribute such as @click.
		$ident = '@';
		foreach( $attributes as $ak => $av ){

			if( ! is_int( $ak ) || substr( $av, 0, strlen( $ident ) ) !== $ident ){
				continue;
			}

			$new_attr = $this->parse_atts_literal( substr( $av, strlen( $ident ) ) );

			// Put the parsed attributes where the unnamed value was.
			$new_array = [];
			foreach( $attributes as $key => $value ) {
				if( $key === $ak ) {
					foreach( $new_attr as $nak => $nav ){
						$new_array[ $ident . $nak ] = $nav;
					}
				} else {
					$new_array[ $key ] = $value;
				}
			}

			$attributes = $new_array;
		}

		return apply_filters( 'eeb/helpers/parse_html_attributes', $attributes, $text );
	}

	/**
	 * Split a string of HTML attributes without decoding the values
	 *
	 * The same tokenizer as shortcode_parse_atts() (get_shortcode_atts_regex()), without its
	 * stripcslashes() step. That step decoded C-style escapes in every value, so the text
	 * \x22 in page HTML, which KSES keeps in comments, came back as a real double quote
	 * (CVE-2026-111803, CVE-2026-131691). Values are returned exactly as written in the
	 * page; they must be escaped when they are printed again.
	 *
	 * @param string $text
	 * @return array<int|string, string>
	 */
	private function parse_atts_literal( string $text ) {
		$attributes = [];

		// As shortcode_parse_atts(): no-break and zero-width spaces separate attributes too.
		$text = (string) preg_replace( "/[\x{00a0}\x{200b}]+/u", ' ', $text );

		if ( ! preg_match_all( get_shortcode_atts_regex(), $text, $matches, PREG_SET_ORDER ) ) {
			return $attributes;
		}

		foreach ( $matches as $m ) {
			if ( ! empty( $m[1] ) ) {
				$attributes[ strtolower( $m[1] ) ] = $m[2];
			} elseif ( ! empty( $m[3] ) ) {
				$attributes[ strtolower( $m[3] ) ] = $m[4];
			} elseif ( ! empty( $m[5] ) ) {
				$attributes[ strtolower( $m[5] ) ] = $m[6];
			} elseif ( isset( $m[7] ) && strlen( $m[7] ) ) {
				$attributes[] = $m[7];
			} elseif ( isset( $m[8] ) && strlen( $m[8] ) ) {
				$attributes[] = $m[8];
			} elseif ( isset( $m[9] ) ) {
				$attributes[] = $m[9];
			}
		}

		return $attributes;
	}

	/**
	 * Sanitize a string of HTML attributes
	 *
	 * @since 2.1.9
	 * @param string $extra_attrs
	 * @return string
	 */
	public function sanitize_html_attributes( $extra_attrs ){

		$allowed_attrs = [ 'href', 'title', 'rel', 'class', 'id', 'style', 'target' ];

		// Use a regular expression to match attributes and their values
		preg_match_all('/(\w+)=("[^"]*"|\'[^\']*\')/', $extra_attrs, $matches, PREG_SET_ORDER);

		$sanitized_attrs = [];

		foreach ( $matches as $match ) {

			//Skip undefined arguments
			if( ! in_array( $match[1], $allowed_attrs ) ){
				continue;
			}

			// $match[1] is the attribute name, $match[2] is the attribute value including quotes
			$sanitized_name = sanitize_key( $match[1] ); // Sanitize the attribute name
			$sanitized_value = esc_attr( trim( $match[2], '"\'' ) ); // Remove quotes and escape the value

			// Reconstruct the attribute
			$sanitized_attrs[] = $sanitized_name . '="' . $sanitized_value . '"';
		}

		// Join the sanitized attributes back into a string
		$sanitized_extra_attrs = implode( ' ', $sanitized_attrs );

		return apply_filters( 'eeb/helpers/sanitize_html_attributes', $sanitized_extra_attrs, $sanitized_attrs, $extra_attrs );
	}

}

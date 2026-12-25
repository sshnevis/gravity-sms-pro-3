<?php
/*
 * Class Name : GFHANNANSMS_Pro_{strtoupper( php file name) }
 * Faraz SMS gateway — https://farazsms.com
 * API docs: https://docs.farazsms.com
 */
class GFHANNANSMS_Pro_FARAZSMS {

	const API_BASE = 'https://api.farazsms.com';

	/*
	* Gateway title
	*/
	public static function name( $gateways ) {

		$name = __( 'فراز اس‌ام‌اس (Faraz SMS)', 'GF_SMS' );

		$gateway = array( strtolower( str_replace( 'GFHANNANSMS_Pro_', '', get_called_class() ) ) => $name );
		return array_unique( array_merge( $gateways, $gateway ) );
	}


	/*
	* Gateway parameters
	*/
	public static function options() {
		return array(
			'api_key'     => __( 'API Key', 'GF_SMS' ),
			'line_number' => __( 'شماره خط پیش‌فرض', 'GF_SMS' ),
		);
	}

	/*
	* Gateway credit
	*/
	public static function credit() {
		return true;
	}


	/*
	* Gateway action
	*/
	public static function process( $options, $action, $from, $to, $messages ) {

		if ( $action == 'credit' && ! self::credit() ) {
			return false;
		}

		$api_key = isset( $options['api_key'] ) ? trim( (string) $options['api_key'] ) : '';
		if ( $api_key === '' ) {
			return __( 'کلید API فراز اس‌ام‌اس وارد نشده است.', 'GF_SMS' );
		}

		if ( $action == 'credit' ) {
			return self::get_credit( $api_key );
		}

		if ( $action == 'send' ) {
			$line_number = self::resolve_line_number( $from, $options );
			if ( $line_number === '' ) {
				return __( 'شماره خط ارسال فراز اس‌ام‌اس مشخص نشده است.', 'GF_SMS' );
			}

			$recipients = self::normalize_recipients( $to );
			if ( empty( $recipients ) ) {
				return __( 'شماره گیرنده معتبر نیست.', 'GF_SMS' );
			}

			$pattern = self::parse_pattern_message( $messages );
			if ( is_array( $pattern ) ) {
				return self::send_pattern( $api_key, $line_number, $recipients, $pattern );
			}

			return self::send_simple( $api_key, $line_number, $recipients, $messages );
		}

		if ( $action == 'range' ) {
			return array(
				'min' => 100,
				'max' => 500,
			);
		}

		return false;
	}


	/**
	 * Build JSON payload for a simple SMS request.
	 *
	 * @param string $text
	 * @param array  $recipients
	 * @param string $line_number
	 * @return array
	 */
	public static function build_simple_payload( $text, $recipients, $line_number ) {
		return array(
			'text'          => (string) $text,
			'recipients'    => array_values( (array) $recipients ),
			'line_number'   => (string) $line_number,
			'number_format' => 'english',
		);
	}


	/**
	 * Build JSON payload for a pattern/OTP SMS request.
	 *
	 * @param string $code
	 * @param array  $attributes
	 * @param string $recipient
	 * @param string $line_number
	 * @return array
	 */
	public static function build_pattern_payload( $code, $attributes, $recipient, $line_number ) {
		return array(
			'code'          => (string) $code,
			'attributes'    => self::stringify_attributes( $attributes ),
			'recipient'     => (string) $recipient,
			'line_number'   => (string) $line_number,
			'number_format' => 'english',
		);
	}


	/**
	 * Detect and parse pattern/OTP message formats used by this plugin.
	 *
	 * Supported prefixes: pcode, pid, pattern_code, patterncode.
	 *
	 * @param string $messages
	 * @return array|null
	 */
	public static function parse_pattern_message( $messages ) {
		$text = trim( (string) $messages );
		if ( $text === '' ) {
			return null;
		}

		if ( isset( $text[0] ) && $text[0] === '{' ) {
			$decoded = json_decode( $text, true );
			if ( is_array( $decoded ) ) {
				$code = '';
				if ( ! empty( $decoded['pattern_code'] ) ) {
					$code = $decoded['pattern_code'];
				} elseif ( ! empty( $decoded['pcode'] ) ) {
					$code = $decoded['pcode'];
				} elseif ( ! empty( $decoded['code'] ) && ( isset( $decoded['attributes'] ) || isset( $decoded['params'] ) ) ) {
					$code = $decoded['code'];
				}

				if ( $code !== '' ) {
					$attributes = array();
					if ( isset( $decoded['attributes'] ) && is_array( $decoded['attributes'] ) ) {
						$attributes = $decoded['attributes'];
					} elseif ( isset( $decoded['params'] ) && is_array( $decoded['params'] ) ) {
						$attributes = $decoded['params'];
					}

					return array(
						'code'       => trim( (string) $code ),
						'attributes' => self::stringify_attributes( $attributes ),
					);
				}
			}
		}

		if ( ! preg_match( '/^(?:pcode|pid|pattern_code|patterncode)\s*[:=]\s*([^\s;,&\n\r]+)/i', $text, $matches ) ) {
			return null;
		}

		$code = trim( $matches[1] );
		$rest = trim( substr( $text, strlen( $matches[0] ) ) );
		$rest = ltrim( $rest, ";,& \t\n\r" );

		return array(
			'code'       => $code,
			'attributes' => self::parse_pattern_attributes( $rest ),
		);
	}


	/**
	 * Normalize destination numbers to 09xxxxxxxxx when possible.
	 *
	 * @param string|array $to
	 * @return array
	 */
	public static function normalize_recipients( $to ) {
		$raw = is_array( $to ) ? $to : explode( ',', (string) $to );
		$out = array();

		foreach ( $raw as $number ) {
			$normalized = self::normalize_mobile( $number );
			if ( $normalized !== '' ) {
				$out[] = $normalized;
			}
		}

		return array_values( array_unique( $out ) );
	}


	protected static function get_credit( $api_key ) {
		$result = self::request( 'GET', '/ws/v1/account/balance', $api_key );
		if ( ! is_array( $result ) ) {
			return $result;
		}

		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		if ( isset( $data['balanceAmount'] ) ) {
			return $data['balanceAmount'];
		}
		if ( isset( $data['balanceCount'] ) ) {
			return $data['balanceCount'];
		}

		return __( 'پاسخ موجودی فراز اس‌ام‌اس نامعتبر است.', 'GF_SMS' );
	}


	protected static function send_simple( $api_key, $line_number, $recipients, $messages ) {
		$payload = self::build_simple_payload( $messages, $recipients, $line_number );
		$result  = self::request( 'POST', '/ws/v1/sms/simple', $api_key, $payload );

		if ( ! is_array( $result ) ) {
			return $result;
		}

		return 'OK';
	}


	protected static function send_pattern( $api_key, $line_number, $recipients, $pattern ) {
		$code       = isset( $pattern['code'] ) ? $pattern['code'] : '';
		$attributes = isset( $pattern['attributes'] ) ? $pattern['attributes'] : array();

		if ( $code === '' ) {
			return __( 'کد الگوی فراز اس‌ام‌اس نامعتبر است.', 'GF_SMS' );
		}

		foreach ( $recipients as $recipient ) {
			$payload = self::build_pattern_payload( $code, $attributes, $recipient, $line_number );
			$result  = self::request( 'POST', '/ws/v1/sms/pattern', $api_key, $payload );
			if ( ! is_array( $result ) ) {
				return $result;
			}
		}

		return 'OK';
	}


	protected static function request( $method, $path, $api_key, $payload = null ) {
		if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'wp_remote_post' ) ) {
			return __( 'توابع HTTP وردپرس در دسترس نیستند.', 'GF_SMS' );
		}

		$url  = self::API_BASE . $path;
		$args = array(
			'timeout' => 30,
			'headers' => array(
				'Api-Key'      => $api_key,
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
		);

		if ( strtoupper( $method ) === 'POST' ) {
			$args['body'] = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload );
			$response     = wp_remote_post( $url, $args );
		} else {
			$response = wp_remote_get( $url, $args );
		}

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return $response->get_error_message();
		}

		$status_code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
		$body        = function_exists( 'wp_remote_retrieve_body' ) ? wp_remote_retrieve_body( $response ) : '';

		if ( is_array( $response ) ) {
			if ( $status_code === 0 && isset( $response['response']['code'] ) ) {
				$status_code = (int) $response['response']['code'];
			}
			if ( $body === '' && isset( $response['body'] ) ) {
				$body = $response['body'];
			}
		}

		$decoded = json_decode( (string) $body, true );

		if ( $status_code < 200 || $status_code >= 300 ) {
			if ( is_array( $decoded ) && ! empty( $decoded['message'] ) ) {
				return $decoded['message'];
			}
			return sprintf( __( 'خطای HTTP فراز اس‌ام‌اس: %s', 'GF_SMS' ), $status_code ? $status_code : 'unknown' );
		}

		if ( ! is_array( $decoded ) ) {
			return __( 'پاسخ JSON فراز اس‌ام‌اس نامعتبر است.', 'GF_SMS' );
		}

		if ( isset( $decoded['status'] ) && $decoded['status'] === 'error' ) {
			if ( ! empty( $decoded['message'] ) ) {
				return $decoded['message'];
			}
			return __( 'درخواست فراز اس‌ام‌اس با خطا مواجه شد.', 'GF_SMS' );
		}

		return $decoded;
	}


	protected static function resolve_line_number( $from, $options ) {
		$from = trim( (string) $from );
		if ( $from !== '' ) {
			return $from;
		}

		if ( ! empty( $options['line_number'] ) ) {
			return trim( (string) $options['line_number'] );
		}

		if ( ! empty( $options['from'] ) ) {
			return trim( (string) $options['from'] );
		}

		return '';
	}


	protected static function normalize_mobile( $number ) {
		$number = trim( (string) $number );
		if ( $number === '' ) {
			return '';
		}

		$number = str_ireplace( '%2B', '+', $number );
		$digits = preg_replace( '/\D+/', '', $number );
		if ( $digits === '' ) {
			return '';
		}

		if ( strpos( $digits, '00' ) === 0 ) {
			$digits = substr( $digits, 2 );
		}

		if ( strpos( $digits, '98' ) === 0 && strlen( $digits ) >= 12 ) {
			$digits = substr( $digits, 2 );
		}

		if ( strpos( $digits, '0' ) !== 0 ) {
			$digits = '0' . $digits;
		}

		return $digits;
	}


	protected static function parse_pattern_attributes( $rest ) {
		$attributes = array();
		if ( $rest === '' ) {
			return $attributes;
		}

		$normalized = str_replace( array( "\r\n", "\n", "\r", ',', '&' ), ';', $rest );
		$pairs      = explode( ';', $normalized );

		foreach ( $pairs as $pair ) {
			$pair = trim( $pair );
			if ( $pair === '' ) {
				continue;
			}

			if ( strpos( $pair, '=' ) !== false ) {
				list( $key, $value ) = explode( '=', $pair, 2 );
			} elseif ( strpos( $pair, ':' ) !== false ) {
				list( $key, $value ) = explode( ':', $pair, 2 );
			} else {
				continue;
			}

			$key = trim( $key );
			if ( $key === '' || preg_match( '/^(?:pcode|pid|pattern_code|patterncode)$/i', $key ) ) {
				continue;
			}

			$attributes[ $key ] = trim( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) );
		}

		return self::stringify_attributes( $attributes );
	}


	protected static function stringify_attributes( $attributes ) {
		$out = array();
		foreach ( (array) $attributes as $key => $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				continue;
			}
			$out[ (string) $key ] = (string) $value;
		}
		return $out;
	}
}

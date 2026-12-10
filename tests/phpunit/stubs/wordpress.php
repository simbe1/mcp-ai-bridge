<?php
/**
 * Minimal WordPress function stubs for the unit suite.
 *
 * Only the functions actually reached by the classes under test are defined.
 * PHP raises an Error for anything else, so a test that starts depending on a
 * new WordPress function fails loudly instead of quietly getting null back.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace {

	use McpAiBridge\Tests\Stubs\State;

	require_once __DIR__ . '/state.php';

	if ( ! function_exists( '__' ) ) {
		/**
		 * Translation passthrough.
		 *
		 * @param string $text   Text to translate.
		 * @param string $domain Text domain.
		 * @return string
		 */
		function __( string $text, string $domain = 'default' ): string {
			return $text;
		}
	}

	if ( ! function_exists( 'esc_html__' ) ) {
		/**
		 * Escaped translation passthrough.
		 *
		 * @param string $text   Text to translate.
		 * @param string $domain Text domain.
		 * @return string
		 */
		function esc_html__( string $text, string $domain = 'default' ): string {
			return $text;
		}
	}

	if ( ! function_exists( 'esc_html' ) ) {
		/**
		 * Escapes for HTML output.
		 *
		 * @param string $text Text to escape.
		 * @return string
		 */
		function esc_html( string $text ): string {
			return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
		}
	}

	if ( ! function_exists( 'sanitize_text_field' ) ) {
		/**
		 * Strips tags and collapses whitespace, as core does.
		 *
		 * @param string $value Raw value.
		 * @return string
		 */
		function sanitize_text_field( string $value ): string {
			$value = strip_tags( $value ); // phpcs:ignore WordPressVIPMinimum.Functions.StripTags.StripTagsOneParameter -- Stub approximates core closely enough for sanitisation assertions.

			return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', $value ) );
		}
	}

	if ( ! function_exists( 'sanitize_key' ) ) {
		/**
		 * Reduces a value to a lowercase key.
		 *
		 * @param string $key Raw key.
		 * @return string
		 */
		function sanitize_key( string $key ): string {
			return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
		}
	}

	if ( ! function_exists( 'wp_unslash' ) ) {
		/**
		 * Strips one level of slashes.
		 *
		 * @param mixed $value Value to unslash.
		 * @return mixed
		 */
		function wp_unslash( $value ) {
			return is_string( $value ) ? stripslashes( $value ) : $value;
		}
	}

	if ( ! function_exists( 'get_option' ) ) {
		/**
		 * Reads a stubbed option.
		 *
		 * @param string $name          Option name.
		 * @param mixed  $default_value Value returned when absent.
		 * @return mixed
		 */
		function get_option( string $name, $default_value = false ) {
			return array_key_exists( $name, State::$options )
				? State::$options[ $name ]
				: $default_value;
		}
	}

	if ( ! function_exists( 'update_option' ) ) {
		/**
		 * Writes a stubbed option.
		 *
		 * @param string $name  Option name.
		 * @param mixed  $value Value to store.
		 * @param bool   $autoload Whether the option is autoloaded.
		 * @return bool
		 */
		function update_option( string $name, $value, ?bool $autoload = null ): bool {
			State::$options[ $name ]  = $value;
			State::$written_options[] = $name;

			return true;
		}
	}

	if ( ! function_exists( 'get_bloginfo' ) ) {
		/**
		 * Returns a fixed site name.
		 *
		 * @param string $show Field to return.
		 * @return string
		 */
		function get_bloginfo( string $show = '' ): string {
			return 'name' === $show ? 'Test Site' : '';
		}
	}

	if ( ! function_exists( 'home_url' ) ) {
		/**
		 * Returns a fixed site URL.
		 *
		 * @param string $path Path to append.
		 * @return string
		 */
		function home_url( string $path = '' ): string {
			return 'https://example.test' . $path;
		}
	}

	if ( ! function_exists( 'site_url' ) ) {
		/**
		 * Alias of home_url() for the stubs.
		 *
		 * @param string $path Path to append.
		 * @return string
		 */
		function site_url( string $path = '' ): string {
			return home_url( $path );
		}
	}

	if ( ! function_exists( 'admin_url' ) ) {
		/**
		 * Returns a fixed admin URL.
		 *
		 * @param string $path Path to append.
		 * @return string
		 */
		function admin_url( string $path = '' ): string {
			return home_url( '/wp-admin/' . $path );
		}
	}

	if ( ! function_exists( 'esc_url_raw' ) ) {
		/**
		 * Returns a URL that is safe to store, or an empty string.
		 *
		 * @param string $url Raw URL.
		 * @return string
		 */
		function esc_url_raw( string $url ): string {
			$url = trim( $url );

			if ( '' === $url ) {
				return '';
			}

			$scheme = wp_parse_url( $url, PHP_URL_SCHEME );

			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				return '';
			}

			return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '';
		}
	}

	if ( ! function_exists( 'wp_parse_url' ) ) {
		/**
		 * Parses a URL.
		 *
		 * @param string $url       URL to parse.
		 * @param int    $component Component to return.
		 * @return mixed
		 */
		function wp_parse_url( string $url, int $component = -1 ) {
			return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This is the implementation of wp_parse_url().
		}
	}

	if ( ! function_exists( 'untrailingslashit' ) ) {
		/**
		 * Removes trailing slashes.
		 *
		 * @param string $value Value to trim.
		 * @return string
		 */
		function untrailingslashit( string $value ): string {
			return rtrim( $value, '/\\' );
		}
	}

	if ( ! function_exists( 'get_role' ) ) {
		/**
		 * Looks up a stubbed role.
		 *
		 * @param string $slug Role slug.
		 * @return object|null
		 */
		function get_role( string $slug ) {
			return State::roles()[ $slug ] ?? null;
		}
	}

	if ( ! function_exists( 'current_user_can' ) ) {
		/**
		 * Reports whether the fake user holds a capability.
		 *
		 * @param string $capability Capability to test.
		 * @param mixed  ...$args    Object ID, when the capability is a meta cap.
		 * @return bool
		 */
		function current_user_can( string $capability, ...$args ): bool {
			return ! empty( State::$capabilities[ $capability ] );
		}
	}

	if ( ! function_exists( 'is_user_logged_in' ) ) {
		/**
		 * Reports whether the fake user is authenticated.
		 *
		 * @return bool
		 */
		function is_user_logged_in(): bool {
			return array() !== State::$capabilities;
		}
	}

	if ( ! function_exists( 'rest_url' ) ) {
		/**
		 * Builds a REST URL.
		 *
		 * @param string $path Route relative to the REST root.
		 * @return string
		 */
		function rest_url( string $path = '' ): string {
			return home_url( '/wp-json/' . ltrim( $path, '/' ) );
		}
	}

	if ( ! function_exists( 'rest_get_url_prefix' ) ) {
		/**
		 * Returns the REST URL prefix.
		 *
		 * @return string
		 */
		function rest_get_url_prefix(): string {
			return 'wp-json';
		}
	}

	if ( ! function_exists( 'wp_create_nonce' ) ) {
		/**
		 * Returns a fixed nonce.
		 *
		 * @param string $action Nonce action.
		 * @return string
		 */
		function wp_create_nonce( string $action = '-1' ): string {
			return 'test-nonce';
		}
	}

	if ( ! function_exists( 'wp_json_encode' ) ) {
		/**
		 * Encodes a value as JSON.
		 *
		 * @param mixed $data    Value to encode.
		 * @param int   $options Encoding options.
		 * @param int   $depth   Maximum depth.
		 * @return string|false
		 */
		function wp_json_encode( $data, int $options = 0, int $depth = 512 ) {
			return json_encode( $data, $options, $depth ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This is the implementation of wp_json_encode().
		}
	}

	if ( ! function_exists( 'wp_get_current_user' ) ) {
		/**
		 * Returns a fixed user object.
		 *
		 * @return object
		 */
		function wp_get_current_user() {
			return (object) array(
				'ID'         => 1,
				'user_login' => 'admin',
			);
		}
	}

	if ( ! function_exists( 'add_action' ) ) {
		/**
		 * Records a hooked action.
		 *
		 * @param string   $hook     Hook name.
		 * @param callable $callback Callback.
		 * @param int      $priority Priority.
		 * @param int      $args     Accepted args.
		 * @return bool
		 */
		function add_action( string $hook, $callback, int $priority = 10, int $args = 1 ): bool {
			State::$actions[ $hook ][] = $callback;

			return true;
		}
	}

	if ( ! function_exists( 'add_filter' ) ) {
		/**
		 * Records a hooked filter.
		 *
		 * @param string   $hook     Hook name.
		 * @param callable $callback Callback.
		 * @param int      $priority Priority.
		 * @param int      $args     Accepted args.
		 * @return bool
		 */
		function add_filter( string $hook, $callback, int $priority = 10, int $args = 1 ): bool {
			State::$filters[ $hook ][] = $callback;

			return true;
		}
	}

	if ( ! function_exists( 'apply_filters' ) ) {
		/**
		 * Runs the recorded filters for a hook.
		 *
		 * @param string $hook  Hook name.
		 * @param mixed  $value Value to filter.
		 * @param mixed  ...$args Extra arguments.
		 * @return mixed
		 */
		function apply_filters( string $hook, $value, ...$args ) {
			foreach ( State::$filters[ $hook ] ?? array() as $callback ) {
				$value = $callback( $value, ...$args );
			}

			return $value;
		}
	}

	if ( ! function_exists( 'do_action' ) ) {
		/**
		 * Runs the recorded actions for a hook.
		 *
		 * @param string $hook    Hook name.
		 * @param mixed  ...$args Arguments.
		 * @return void
		 */
		function do_action( string $hook, ...$args ): void {
			foreach ( State::$actions[ $hook ] ?? array() as $callback ) {
				$callback( ...$args );
			}
		}
	}

	if ( ! function_exists( 'is_wp_error' ) ) {
		/**
		 * Reports whether a value is a WP_Error.
		 *
		 * @param mixed $thing Value to test.
		 * @return bool
		 */
		function is_wp_error( $thing ): bool {
			return $thing instanceof \WP_Error;
		}
	}

	if ( ! function_exists( 'wp_die' ) ) {
		/**
		 * Aborts the current test.
		 *
		 * @param string $message Message.
		 * @return never
		 */
		function wp_die( $message = '' ) {
			throw new \RuntimeException( is_string( $message ) ? $message : 'wp_die()' );
		}
	}

	if ( ! class_exists( 'WP_Error' ) ) {
		/**
		 * Stand-in for WordPress's error object.
		 */
		// phpcs:disable Squiz.Classes.ValidClassName.NotCamelCaps
		class WP_Error {
			// phpcs:enable Squiz.Classes.ValidClassName.NotCamelCaps

			/**
			 * Messages keyed by error code.
			 *
			 * @var array<string,string[]>
			 */
			protected array $errors = array();

			/**
			 * Data keyed by error code.
			 *
			 * @var array<string,mixed>
			 */
			protected array $error_data = array();

			/**
			 * Constructor.
			 *
			 * @param string|int $code    Error code.
			 * @param string     $message Error message.
			 * @param mixed      $data    Error data.
			 */
			public function __construct( $code = '', string $message = '', $data = '' ) {
				if ( '' === $code || null === $code ) {
					return;
				}

				$this->errors[ $code ][] = $message;

				if ( '' !== $data && array() !== $data ) {
					$this->error_data[ $code ] = $data;
				}
			}

			/**
			 * Returns the first error code.
			 *
			 * @return string|int
			 */
			public function get_error_code() {
				return array_keys( $this->errors )[0] ?? '';
			}

			/**
			 * Returns the first message for a code.
			 *
			 * @param string|int $code Error code, or an empty string for the first.
			 * @return string
			 */
			public function get_error_message( $code = '' ) {
				$code = '' === $code ? $this->get_error_code() : $code;

				return $this->errors[ $code ][0] ?? '';
			}

			/**
			 * Returns the data for a code.
			 *
			 * @param string|int $code Error code, or an empty string for the first.
			 * @return mixed
			 */
			public function get_error_data( $code = '' ) {
				$code = '' === $code ? $this->get_error_code() : $code;

				return $this->error_data[ $code ] ?? null;
			}
		}
	}

	if ( ! class_exists( 'WP_Ability' ) ) {
		/**
		 * Stand-in exposing only the accessors the plugin uses.
		 */
		// phpcs:disable Squiz.Classes.ValidClassName.NotCamelCaps
		class WP_Ability {
			// phpcs:enable Squiz.Classes.ValidClassName.NotCamelCaps

			/**
			 * Ability name.
			 *
			 * @var string
			 */
			private string $name;

			/**
			 * Ability arguments.
			 *
			 * @var array<string,mixed>
			 */
			private array $args;

			/**
			 * Constructor.
			 *
			 * @param string              $name  Ability name.
			 * @param array<string,mixed> $args Ability arguments.
			 */
			public function __construct( string $name, array $args = array() ) {
				$this->name = $name;
				$this->args = $args;
			}

			/**
			 * Returns the ability name.
			 *
			 * @return string
			 */
			public function get_name(): string {
				return $this->name;
			}

			/**
			 * Returns the ability arguments.
			 *
			 * @return array<string,mixed>
			 */
			public function get_args(): array {
				return $this->args;
			}

			/**
			 * Returns the ability meta.
			 *
			 * @return array<string,mixed>
			 */
			public function get_meta(): array {
				return (array) ( $this->args['meta'] ?? array() );
			}
		}
	}
}

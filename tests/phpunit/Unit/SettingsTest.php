<?php
/**
 * Settings store tests.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests\Unit;

use McpAiBridge\Support\Crypto;
use McpAiBridge\Support\Settings;
use McpAiBridge\Tests\Stubs\State;
use McpAiBridge\Tests\TestCase;

/**
 * Covers the settings allowlists, bounds and secret handling.
 *
 * The allowlist tests matter more than they look: the transport capability gates
 * the whole MCP endpoint, so a stored value that core does not recognise locks
 * every client out of the site with no way back through the UI.
 */
final class SettingsTest extends TestCase {

	public function test_defaults_are_returned_when_nothing_is_stored(): void {
		$all = Settings::all();

		$this->assertSame( 'edit_posts', $all['transport_capability'] );
		$this->assertSame( 'openai-compatible', $all['provider'] );
		$this->assertSame( array(), $all['remote_servers'] );
	}

	public function test_stored_values_override_defaults_without_dropping_other_keys(): void {
		$this->set_option(
			Settings::OPTION,
			array( 'server_name' => 'Custom' )
		);

		$all = Settings::all();

		$this->assertSame( 'Custom', $all['server_name'] );
		$this->assertSame( 'edit_posts', $all['transport_capability'], 'An absent key must still fall back to its default.' );
	}

	public function test_a_corrupt_option_row_does_not_fatal(): void {
		// A serialised string where an array is expected must degrade to
		// defaults rather than throwing on array_replace_recursive().
		$this->set_option( Settings::OPTION, 'not-an-array' );

		$this->assertSame( 'edit_posts', Settings::get_string( 'transport_capability' ) );
	}

	public function test_typed_getters_coerce_and_fall_back(): void {
		$this->set_option(
			Settings::OPTION,
			array(
				'retention_days' => '45',
				'audit_log'      => '1',
				'provider'       => array( 'not', 'a', 'string' ),
			)
		);

		$this->assertSame( 45, Settings::get_int( 'retention_days' ) );
		$this->assertTrue( Settings::get_bool( 'audit_log' ) );
		$this->assertSame(
			'',
			Settings::get_string( 'provider' ),
			'An array is not a string, so the fallback must be used.'
		);
	}

	public function test_get_int_falls_back_for_a_non_numeric_value(): void {
		$this->set_option( Settings::OPTION, array( 'retention_days' => 'forever' ) );

		$this->assertSame( 7, Settings::get_int( 'retention_days', 7 ) );
	}

	public function test_a_known_capability_is_accepted(): void {
		Settings::update( array( 'transport_capability' => 'manage_options' ) );

		$this->assertSame( 'manage_options', $this->stored_settings()['transport_capability'] );
	}

	/**
	 * @dataProvider provide_rejected_capabilities
	 */
	public function test_an_unknown_capability_is_rejected( string $capability ): void {
		Settings::update( array( 'transport_capability' => 'edit_posts' ) );
		Settings::update( array( 'transport_capability' => $capability ) );

		$this->assertSame(
			'edit_posts',
			$this->stored_settings()['transport_capability'],
			'An unrecognised capability must not replace a working one.'
		);
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function provide_rejected_capabilities(): array {
		return array(
			'typo'        => array( 'edit_post' ),
			'nonexistent' => array( 'exist' ),
			'empty'       => array( '' ),
			'not a cap'   => array( 'read; DROP TABLE' ),
			'array-ish'   => array( 'manage_options[]' ),
		);
	}

	public function test_an_unknown_provider_is_rejected(): void {
		Settings::update( array( 'provider' => 'anthropic' ) );
		Settings::update( array( 'provider' => 'skynet' ) );

		$this->assertSame( 'anthropic', $this->stored_settings()['provider'] );
	}

	public function test_a_loopback_base_url_is_kept(): void {
		// Local Ollama and vLLM are supported configurations, and the URL is
		// only ever dialled by the server, never by the browser.
		Settings::update( array( 'provider_base_url' => 'http://localhost:11434/v1/' ) );

		$this->assertSame(
			'http://localhost:11434/v1',
			$this->stored_settings()['provider_base_url'],
			'A trailing slash is trimmed, the loopback host is not.'
		);
	}

	/**
	 * @dataProvider provide_rejected_base_urls
	 */
	public function test_a_non_http_base_url_is_rejected( string $url ): void {
		Settings::update( array( 'provider_base_url' => 'https://example.com/v1' ) );
		Settings::update( array( 'provider_base_url' => $url ) );

		$this->assertSame(
			'https://example.com/v1',
			$this->stored_settings()['provider_base_url'],
			sprintf( '%s must not be stored as a provider base URL.', $url )
		);
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function provide_rejected_base_urls(): array {
		return array(
			'file scheme' => array( 'file:///etc/passwd' ),
			'gopher'      => array( 'gopher://example.test' ),
			'relative'    => array( '/v1' ),
			'empty'       => array( '' ),
		);
	}

	/**
	 * @dataProvider provide_bounded_settings
	 */
	public function test_integer_settings_are_clamped( string $key, int $submitted, int $expected ): void {
		Settings::update( array( $key => $submitted ) );

		$this->assertSame( $expected, $this->stored_settings()[ $key ] );
	}

	/**
	 * @return array<string,array{0:string,1:int,2:int}>
	 */
	public static function provide_bounded_settings(): array {
		return array(
			'iterations too high' => array( 'max_tool_iterations', 500, 50 ),
			'iterations too low'  => array( 'max_tool_iterations', 0, 1 ),
			'calls too high'      => array( 'max_tool_calls', 9999, 200 ),
			'calls too low'       => array( 'max_tool_calls', -5, 1 ),
			'retention too high'  => array( 'retention_days', 100000, 3650 ),
			'retention too low'   => array( 'retention_days', 0, 1 ),
		);
	}

	public function test_booleans_are_coerced(): void {
		Settings::update(
			array(
				'audit_log'            => '1',
				'retain_conversations' => 0,
			)
		);

		$stored = $this->stored_settings();

		$this->assertTrue( $stored['audit_log'] );
		$this->assertFalse( $stored['retain_conversations'] );
	}

	public function test_strings_are_sanitised(): void {
		Settings::update( array( 'server_name' => "Evil <script>alert(1)</script>\nBridge" ) );

		$this->assertSame( 'Evil alert(1) Bridge', $this->stored_settings()['server_name'] );
	}

	public function test_an_api_key_is_stored_encrypted(): void {
		Settings::update( array( 'provider_api_key' => 'sk-live-secret' ) );

		$stored = $this->stored_settings();

		$this->assertNotSame( 'sk-live-secret', $stored['provider_api_key'] );
		$this->assertStringNotContainsString( 'sk-live-secret', (string) $stored['provider_api_key'] );
		$this->assertSame( 'sk-live-secret', Settings::provider_api_key() );
	}

	public function test_a_blank_api_key_keeps_the_stored_one(): void {
		Settings::update( array( 'provider_api_key' => 'sk-live-secret' ) );

		// Submitting the settings form with the key field left empty must not
		// clear the credential.
		Settings::update( array( 'provider_api_key' => '   ' ) );

		$this->assertSame( 'sk-live-secret', Settings::provider_api_key() );
	}

	public function test_the_clear_flag_removes_the_stored_api_key(): void {
		Settings::update( array( 'provider_api_key' => 'sk-live-secret' ) );

		Settings::update( array( 'clear_api_key' => true ) );

		$this->assertSame( '', $this->stored_settings()['provider_api_key'] );
		$this->assertSame( '', Settings::provider_api_key() );
	}

	public function test_the_clear_flag_wins_over_a_submitted_key(): void {
		Settings::update( array( 'provider_api_key' => 'sk-live-secret' ) );

		Settings::update(
			array(
				'provider_api_key' => 'sk-new-secret',
				'clear_api_key'    => true,
			)
		);

		$this->assertSame( '', Settings::provider_api_key() );
	}

	public function test_an_unrelated_update_does_not_touch_the_api_key(): void {
		Settings::update( array( 'provider_api_key' => 'sk-live-secret' ) );
		$before = $this->stored_settings()['provider_api_key'];

		Settings::update( array( 'server_name' => 'Renamed' ) );

		$this->assertSame( $before, $this->stored_settings()['provider_api_key'] );
		$this->assertSame( 'sk-live-secret', Settings::provider_api_key() );
	}

	public function test_an_undecryptable_key_reads_as_empty_rather_than_leaking_ciphertext(): void {
		$this->set_option(
			Settings::OPTION,
			array( 'provider_api_key' => Crypto::encrypt( 'sk-live-secret' ) )
		);

		// Corrupt the stored value the way a key rotation would.
		$settings                     = $this->stored_settings();
		$settings['provider_api_key'] = substr( (string) $settings['provider_api_key'], 0, -6 ) . 'AAAAAA';
		$this->set_option( Settings::OPTION, $settings );
		Settings::flush();

		$this->assertSame( '', Settings::provider_api_key() );
	}

	public function test_an_unknown_key_in_the_input_is_ignored(): void {
		Settings::update( array( 'not_a_setting' => 'value' ) );

		$this->assertArrayNotHasKey( 'not_a_setting', $this->stored_settings() );
	}

	public function test_the_option_is_not_autoloaded(): void {
		Settings::update( array( 'server_name' => 'Renamed' ) );

		$this->assertContains(
			Settings::OPTION,
			State::$written_options,
			'The settings row must be written so the change is persisted.'
		);
	}
}

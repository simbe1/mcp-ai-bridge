<?php
/**
 * Configuration option-write tests.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests\Unit;

use McpAiBridge\Abilities\Configuration;
use McpAiBridge\Tests\Stubs\State;
use McpAiBridge\Tests\TestCase;

/**
 * Covers the option values the configuration ability is allowed to store.
 */
final class ConfigurationTest extends TestCase {

	public function test_a_date_format_is_stored_verbatim(): void {
		Configuration::update_option(
			array(
				'name'  => 'date_format',
				'value' => 'j. F Y',
			)
		);

		$this->assertSame( 'j. F Y', State::$options['date_format'] );
	}

	public function test_a_time_format_is_stored_verbatim(): void {
		Configuration::update_option(
			array(
				'name'  => 'time_format',
				'value' => 'H:i',
			)
		);

		$this->assertSame( 'H:i', State::$options['time_format'] );
	}

	public function test_an_empty_format_keeps_the_existing_value(): void {
		State::$options['date_format'] = 'F j, Y';

		Configuration::update_option(
			array(
				'name'  => 'date_format',
				'value' => '',
			)
		);

		$this->assertSame( 'F j, Y', State::$options['date_format'] );
	}

	public function test_an_unset_format_falls_back_to_the_wordpress_default(): void {
		Configuration::update_option(
			array(
				'name'  => 'time_format',
				'value' => '   ',
			)
		);

		// sanitize_text_field() trims the value to an empty string, so the
		// WordPress default is returned rather than an empty option.
		$this->assertSame( 'g:i a', State::$options['time_format'] );
	}

	public function test_an_overlong_format_is_rejected(): void {
		State::$options['date_format'] = 'Y-m-d';

		Configuration::update_option(
			array(
				'name'  => 'date_format',
				'value' => str_repeat( 'Y', 120 ),
			)
		);

		$this->assertSame( 'Y-m-d', State::$options['date_format'] );
	}

	public function test_an_administrative_default_role_is_rejected(): void {
		State::$options['default_role'] = 'subscriber';

		Configuration::update_option(
			array(
				'name'  => 'default_role',
				'value' => 'administrator',
			)
		);

		$this->assertSame(
			'subscriber',
			State::$options['default_role'],
			'Open registration must never default to a role that can manage the site.'
		);
	}

	public function test_an_administrative_stored_default_is_repaired_to_subscriber(): void {
		// A site that already has default_role=administrator must not have that
		// value echoed back by a rejected update.
		State::$options['default_role'] = 'administrator';

		Configuration::update_option(
			array(
				'name'  => 'default_role',
				'value' => 'administrator',
			)
		);

		$this->assertSame( 'subscriber', State::$options['default_role'] );
	}

	public function test_a_non_administrative_role_is_accepted(): void {
		Configuration::update_option(
			array(
				'name'  => 'default_role',
				'value' => 'editor',
			)
		);

		$this->assertSame( 'editor', State::$options['default_role'] );
	}

	public function test_an_unknown_role_is_rejected(): void {
		State::$options['default_role'] = 'contributor';

		Configuration::update_option(
			array(
				'name'  => 'default_role',
				'value' => 'superuser',
			)
		);

		$this->assertSame( 'contributor', State::$options['default_role'] );
	}

	public function test_an_option_outside_the_allowlist_is_refused(): void {
		$result = Configuration::update_option(
			array(
				'name'  => 'siteurl',
				'value' => 'https://evil.test',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayNotHasKey( 'siteurl', State::$options );
	}
}

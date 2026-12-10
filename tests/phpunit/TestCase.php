<?php
/**
 * Shared test case.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests;

use McpAiBridge\Support\Settings;
use McpAiBridge\Tests\Stubs\State;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * Resets the stub layer and the plugin's static caches around every test.
 *
 * Both hold state that would otherwise leak between tests: the stub layer keeps
 * options and capabilities in globals, and Settings memoises the merged settings
 * for the whole request.
 */
abstract class TestCase extends PHPUnitTestCase {

	/**
	 * Clears stub state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		State::reset();
		Settings::flush();
	}

	/**
	 * Clears stub state after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		State::reset();
		Settings::flush();

		parent::tearDown();
	}

	/**
	 * Grants capabilities to the fake current user.
	 *
	 * @param string ...$capabilities Capabilities to grant.
	 * @return void
	 */
	protected function grant( string ...$capabilities ): void {
		foreach ( $capabilities as $capability ) {
			State::$capabilities[ $capability ] = true;
		}
	}

	/**
	 * Writes an option directly, bypassing the plugin.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value to store.
	 * @return void
	 */
	protected function set_option( string $name, $value ): void {
		State::$options[ $name ] = $value;
	}

	/**
	 * Returns the option array the plugin last wrote.
	 *
	 * @return array<string,mixed>
	 */
	protected function stored_settings(): array {
		$stored = State::$options[ Settings::OPTION ] ?? array();

		return is_array( $stored ) ? $stored : array();
	}
}

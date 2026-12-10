<?php
/**
 * Ability exposure tests.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests\Unit;

use McpAiBridge\Abilities\Registrar;
use McpAiBridge\Tests\TestCase;
use WP_Ability;

/**
 * Covers which abilities an MCP client can see.
 *
 * The adapter's `McpAbilityExposure` is present in vendor/, so the fallback
 * branch below is only reachable when the adapter is absent. It is still
 * tested, because the fallback is what runs on a partially built install and it
 * has to fail closed rather than expose everything.
 */
final class RegistrarTest extends TestCase {

	/**
	 * Builds an ability object carrying the given meta.
	 *
	 * @param array<string,mixed> $meta Ability meta.
	 * @return WP_Ability
	 */
	private function ability( array $meta ): WP_Ability {
		return new WP_Ability(
			Registrar::ABILITY_NAMESPACE . '/test',
			array( 'meta' => $meta )
		);
	}

	public function test_the_namespace_matches_the_documented_pattern(): void {
		$this->assertMatchesRegularExpression(
			'/^[a-z0-9-]+$/',
			Registrar::ABILITY_NAMESPACE,
			'A namespace with an underscore or dot is rejected by wp_register_ability().'
		);
	}

	public function test_categories_are_unique_and_do_not_collide_with_core(): void {
		$categories = Registrar::categories();
		$slugs      = array_keys( $categories );

		$this->assertSame( $slugs, array_unique( $slugs ) );

		foreach ( array( 'site', 'user' ) as $core ) {
			$this->assertArrayNotHasKey(
				$core,
				$categories,
				sprintf( 'The %s category is registered by core; reusing it returns null.', $core )
			);
		}
	}

	public function test_every_category_has_a_label_and_description(): void {
		foreach ( Registrar::categories() as $slug => $args ) {
			$this->assertNotEmpty( $args['label'], $slug . ' needs a label.' );
			$this->assertNotEmpty( $args['description'], $slug . ' needs a description.' );
		}
	}

	public function test_public_ability_names_are_empty_without_registrations(): void {
		$this->assertSame( array(), Registrar::public_ability_names() );
	}

	public function test_a_non_public_ability_is_not_listed(): void {
		$ability = $this->ability( array( 'public' => false ) );

		$this->assertFalse( Registrar::is_public( $ability ) );
	}

	public function test_a_public_ability_is_listed(): void {
		$ability = $this->ability( array( 'public' => true ) );

		$this->assertTrue( Registrar::is_public( $ability ) );
	}

	public function test_ability_type_defaults_to_tool(): void {
		$this->assertSame( 'tool', Registrar::mcp_type( $this->ability( array( 'public' => true ) ) ) );
	}

	public function test_ability_type_is_read_from_mcp_meta(): void {
		$ability = $this->ability(
			array(
				'public' => true,
				'mcp'    => array( 'type' => 'resource' ),
			)
		);

		$this->assertSame( 'resource', Registrar::mcp_type( $ability ) );
	}

	/**
	 * @dataProvider provide_invalid_types
	 */
	public function test_an_invalid_ability_type_falls_back_to_tool( $type ): void {
		$ability = $this->ability(
			array(
				'public' => true,
				'mcp'    => array( 'type' => $type ),
			)
		);

		$this->assertSame( 'tool', Registrar::mcp_type( $ability ) );
	}

	/**
	 * @return array<string,array{0:mixed}>
	 */
	public static function provide_invalid_types(): array {
		return array(
			'empty string' => array( '' ),
			'array'        => array( array( 'tool' ) ),
			'null'         => array( null ),
		);
	}

	public function test_the_transport_gate_is_enforced_on_abilities(): void {
		$this->set_option(
			\McpAiBridge\Support\Settings::OPTION,
			array( 'transport_capability' => 'manage_options' )
		);
		\McpAiBridge\Support\Settings::flush();

		$ability = $this->ability( array( 'public' => true ) );

		$this->assertFalse(
			Registrar::is_ability_permitted( $ability ),
			'Without the capability the ability must not be advertised.'
		);

		$this->grant( 'manage_options' );

		$this->assertTrue( Registrar::is_ability_permitted( $ability ) );
	}

	public function test_a_non_ability_is_never_permitted(): void {
		$this->grant( 'edit_posts' );

		$this->assertFalse( Registrar::is_ability_permitted( null ) );
	}
}

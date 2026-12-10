<?php
/**
 * Ability permission-callback regression tests.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests\Unit;

use McpAiBridge\Abilities\Comment;
use McpAiBridge\Abilities\Configuration;
use McpAiBridge\Abilities\Content;
use McpAiBridge\Abilities\Media;
use McpAiBridge\Abilities\Taxonomy;
use McpAiBridge\Abilities\User;
use McpAiBridge\Tests\TestCase;
use ReflectionMethod;

/**
 * Covers the permission-callback contract with wp-abilities-api.
 *
 * The API invokes a permission callback with zero arguments when the ability
 * declares no input schema (as get-site-info and get-mcp-status do), so every
 * callback must tolerate being called with no arguments at all.
 */
final class AbilitiesTest extends TestCase {

	/**
	 * Lists every permission callback, keyed by class.
	 *
	 * @return array<string,string[]>
	 */
	private function callbacks(): array {
		return array(
			Comment::class       => array( 'can_read', 'can_reply', 'can_moderate' ),
			Configuration::class => array( 'can_read_site', 'can_read_options', 'can_write_options', 'can_read_plugins' ),
			Content::class       => array( 'can_read', 'can_create', 'can_edit_post', 'can_delete_post' ),
			Media::class         => array( 'can_read', 'can_delete' ),
			Taxonomy::class      => array( 'can_read', 'can_manage', 'can_assign' ),
			User::class          => array( 'can_list', 'can_update' ),
		);
	}

	public function test_every_permission_callback_can_be_called_with_zero_arguments(): void {
		foreach ( $this->callbacks() as $class => $methods ) {
			foreach ( $methods as $method ) {
				$reflection = new ReflectionMethod( $class, $method );
				$parameter  = $reflection->getParameters()[0] ?? null;

				$this->assertNotNull(
					$parameter,
					"$class::$method() must keep a single \$input parameter."
				);
				$this->assertTrue(
					$parameter->isDefaultValueAvailable(),
					"$class::$method() must declare \$input = null so wp-abilities-api can call it with no arguments."
				);
				$this->assertNull(
					$parameter->getDefaultValue(),
					"$class::$method() must default \$input to null."
				);
			}
		}
	}

	public function test_argument_free_abilities_permit_with_zero_arguments(): void {
		$this->grant( 'manage_options', 'moderate_comments', 'upload_files', 'list_users', 'edit_posts', 'activate_plugins', 'edit_users' );

		$this->assertTrue( Configuration::can_read_site() );
		$this->assertTrue( Configuration::can_read_options() );
		$this->assertTrue( Configuration::can_write_options() );
		$this->assertTrue( Configuration::can_read_plugins() );
		$this->assertTrue( Comment::can_read() );
		$this->assertTrue( Comment::can_reply() );
		$this->assertTrue( Comment::can_moderate() );
		$this->assertTrue( Media::can_read() );
		$this->assertTrue( User::can_list() );
		$this->assertTrue( User::can_update() );
	}

	public function test_id_based_permissions_deny_with_zero_arguments(): void {
		$this->assertFalse( Media::can_delete() );
		$this->assertFalse( Content::can_edit_post() );
		$this->assertFalse( Content::can_delete_post() );
		$this->assertFalse( Taxonomy::can_assign() );
	}
}

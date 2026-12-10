<?php
/**
 * PHPUnit bootstrap.
 *
 * The plugin targets the WordPress Abilities API, which is only available
 * inside a WordPress install. `wp-phpunit/wp-phpunit` is deliberately not a
 * dependency here: it pins an exact WordPress version, which would make the
 * suite fail to install on every release but one.
 *
 * What is tested is therefore the part that does not need WordPress — the
 * settings store, the secret cipher, and the registration helpers that make the
 * security decisions. Those are exactly the places where a silent mistake is
 * most expensive: a bad allowlist locks every client out of the site, and a bad
 * cipher leaks an API key.
 *
 * A thin stub layer below provides just enough WordPress for those classes,
 * and is deliberately strict: an unstubbed function raises an error rather than
 * silently returning null, so a test cannot pass by accident against a missing
 * dependency.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Tests;

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
define( 'MCP_AI_BRIDGE_KEY', 'test-key-not-a-real-secret' );
define( 'AUTH_KEY', 'test-auth-key' );
define( 'SECURE_AUTH_KEY', 'test-secure-auth-key' );
define( 'LOGGED_IN_SALT', 'test-logged-in-salt' );
define( 'NONCE_SALT', 'test-nonce-salt' );

require_once __DIR__ . '/stubs/wordpress.php';
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require_once __DIR__ . '/TestCase.php';

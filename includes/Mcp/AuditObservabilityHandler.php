<?php
/**
 * Adapter observability bridge that feeds the audit log.
 *
 * @package McpAiBridge
 */

declare( strict_types = 1 );

namespace McpAiBridge\Mcp;

use McpAiBridge\Support\AuditLog;
use WP\MCP\Infrastructure\Observability\Contracts\McpObservabilityHandlerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Persists MCP request events into the plugin's audit table.
 *
 * The bundled adapter calls its observability handler for several event kinds
 * (request routing, component registration, server creation). Only the
 * per-request event carries "who called what and did it succeed", which is what
 * the audit trail exists for; the other events would add rows on every page
 * load without saying anything about client activity.
 */
final class AuditObservabilityHandler implements McpObservabilityHandlerInterface {

	/**
	 * Handles an adapter observability event.
	 *
	 * @param string       $event       Event name.
	 * @param array<mixed> $tags        Event tags.
	 * @param float|null   $duration_ms Event duration in milliseconds.
	 * @return void
	 */
	public function record_event( string $event, array $tags = array(), ?float $duration_ms = null ): void {
		if ( AuditLog::REQUEST_EVENT !== $event ) {
			return;
		}

		AuditLog::record_event( $tags, $duration_ms );
	}
}

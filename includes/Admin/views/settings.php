<?php
/**
 * Settings screen view.
 *
 * @package McpAiBridge
 *
 * @var string $endpoint         Public MCP endpoint URL.
 * @var array  $checks           Diagnostic results keyed by slug.
 * @var array  $public_abilities Names of abilities exposed to MCP clients.
 * @var bool   $audit_available  Whether the audit table is installed and enabled.
 * @var array  $recent_audit     Most recent audit rows.
 * @var int    $requests_recent  MCP requests in the last seven days.
 */

declare( strict_types = 1 );

use McpAiBridge\Support\Settings;

/*
 * These variables are local to SettingsPage::render(), which includes this
 * template. PHPCS cannot see that scope, so it treats each assignment below
 * as a global; suppressing only that sniff keeps the template readable.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

defined( 'ABSPATH' ) || exit;

$settings = Settings::all();

$status_labels = array(
	'ok'      => __( 'OK', 'mcp-ai-bridge' ),
	'warning' => __( 'Warning', 'mcp-ai-bridge' ),
	'error'   => __( 'Error', 'mcp-ai-bridge' ),
);

$capabilities = array(
	'edit_posts'        => __( 'Contributors and above (edit_posts)', 'mcp-ai-bridge' ),
	'edit_others_posts' => __( 'Editors and above (edit_others_posts)', 'mcp-ai-bridge' ),
	'publish_posts'     => __( 'Authors and above (publish_posts)', 'mcp-ai-bridge' ),
	'manage_options'    => __( 'Administrators only (manage_options)', 'mcp-ai-bridge' ),
);

$providers = array(
	'openai-compatible' => __( 'OpenAI compatible (OpenAI, OpenRouter, Groq, DeepSeek, Mistral, vLLM, LM Studio, Ollama, Azure)', 'mcp-ai-bridge' ),
	'anthropic'         => __( 'Anthropic Claude', 'mcp-ai-bridge' ),
	'gemini'            => __( 'Google Gemini', 'mcp-ai-bridge' ),
);

$ability_count = count( (array) $public_abilities );

$error_count   = 0;
$warning_count = 0;

foreach ( $checks as $check ) {
	if ( 'error' === $check['status'] ) {
		++$error_count;
	} elseif ( 'warning' === $check['status'] ) {
		++$warning_count;
	}
}

$overall_status = 'ok';

if ( $error_count > 0 ) {
	$overall_status = 'error';
} elseif ( $warning_count > 0 ) {
	$overall_status = 'warning';
}

$overall_labels = array(
	'ok'      => __( 'Connected and ready', 'mcp-ai-bridge' ),
	'warning' => __( 'Running, needs attention', 'mcp-ai-bridge' ),
	'error'   => __( 'Blocking problems found', 'mcp-ai-bridge' ),
);

$retention_days = Settings::get_int( 'retention_days', 90 );
?>
<div class="wrap mcp-ai-bridge">

	<header class="mcp-ai-bridge__hero">
		<div class="mcp-ai-bridge__hero-main">
			<span class="mcp-ai-bridge__eyebrow"><?php esc_html_e( 'Model Context Protocol', 'mcp-ai-bridge' ); ?></span>
			<h1><?php esc_html_e( 'MCP AI Bridge', 'mcp-ai-bridge' ); ?></h1>
			<p class="mcp-ai-bridge__lede">
				<?php esc_html_e( 'Connect any MCP-compatible AI client to this site, and connect this site to any AI model.', 'mcp-ai-bridge' ); ?>
			</p>
			<p class="mcp-ai-bridge__hero-meta">
				<span class="mcp-ai-bridge__pill mcp-ai-bridge__pill--<?php echo esc_attr( $overall_status ); ?>">
					<?php echo esc_html( $overall_labels[ $overall_status ] ); ?>
				</span>
				<span class="mcp-ai-bridge__hero-version">
					<?php
					printf(
						/* translators: 1: plugin version, 2: minimum WordPress version, 3: newest tested WordPress version. */
						esc_html__( 'Version %1$s · WordPress %2$s–%3$s', 'mcp-ai-bridge' ),
						esc_html( \McpAiBridge\VERSION ),
						esc_html( \McpAiBridge\MIN_WP_VERSION ),
						esc_html( \McpAiBridge\TESTED_WP_VERSION )
					);
					?>
				</span>
			</p>
		</div>

		<div class="mcp-ai-bridge__hero-aside">
			<span class="mcp-ai-bridge__hero-aside-label"><?php esc_html_e( 'MCP endpoint', 'mcp-ai-bridge' ); ?></span>
			<code class="mcp-ai-bridge__endpoint"><?php echo esc_html( $endpoint ); ?></code>
			<span class="mcp-ai-bridge__hero-hint"><?php esc_html_e( 'Click to copy. Clients authenticate with an Application Password.', 'mcp-ai-bridge' ); ?></span>
		</div>
	</header>

	<?php settings_errors( 'mcp-ai-bridge' ); ?>

	<section class="mcp-ai-bridge__tiles" aria-label="<?php esc_attr_e( 'At a glance', 'mcp-ai-bridge' ); ?>">
		<div class="mcp-ai-bridge__tile">
			<span class="mcp-ai-bridge__tile-label"><?php esc_html_e( 'Exposed abilities', 'mcp-ai-bridge' ); ?></span>
			<span class="mcp-ai-bridge__tile-value"><?php echo esc_html( number_format_i18n( $ability_count ) ); ?></span>
			<span class="mcp-ai-bridge__tile-meta"><?php esc_html_e( 'Tools, resources and prompts served to clients', 'mcp-ai-bridge' ); ?></span>
		</div>
		<div class="mcp-ai-bridge__tile">
			<span class="mcp-ai-bridge__tile-label"><?php esc_html_e( 'Requests this week', 'mcp-ai-bridge' ); ?></span>
			<span class="mcp-ai-bridge__tile-value">
				<?php echo $audit_available ? esc_html( number_format_i18n( (int) $requests_recent ) ) : '&mdash;'; ?>
			</span>
			<span class="mcp-ai-bridge__tile-meta">
				<?php
				echo $audit_available
					? esc_html__( 'MCP calls recorded in the last 7 days', 'mcp-ai-bridge' )
					: esc_html__( 'Enable the audit log to count requests', 'mcp-ai-bridge' );
				?>
			</span>
		</div>
		<div class="mcp-ai-bridge__tile">
			<span class="mcp-ai-bridge__tile-label"><?php esc_html_e( 'Audit log', 'mcp-ai-bridge' ); ?></span>
			<span class="mcp-ai-bridge__tile-value">
				<?php echo Settings::get_bool( 'audit_log', true ) ? esc_html__( 'Recording', 'mcp-ai-bridge' ) : esc_html__( 'Paused', 'mcp-ai-bridge' ); ?>
			</span>
			<span class="mcp-ai-bridge__tile-meta">
				<?php
				printf(
					/* translators: %d: number of days audit rows are kept. */
					esc_html__( 'Entries older than %d days are pruned daily', 'mcp-ai-bridge' ),
					(int) $retention_days
				);
				?>
			</span>
		</div>
		<div class="mcp-ai-bridge__tile">
			<span class="mcp-ai-bridge__tile-label"><?php esc_html_e( 'Health checks', 'mcp-ai-bridge' ); ?></span>
			<span class="mcp-ai-bridge__tile-value">
				<?php
				if ( 0 === $error_count && 0 === $warning_count ) {
					esc_html_e( 'All clear', 'mcp-ai-bridge' );
				} else {
					printf(
						/* translators: 1: number of failing checks, 2: number of warnings. */
						esc_html__( '%1$d failing · %2$d warning', 'mcp-ai-bridge' ),
						(int) $error_count,
						(int) $warning_count
					);
				}
				?>
			</span>
			<span class="mcp-ai-bridge__tile-meta"><?php esc_html_e( 'Environment, HTTPS, dependencies and registration', 'mcp-ai-bridge' ); ?></span>
		</div>
	</section>

	<div class="mcp-ai-bridge__columns">
		<div class="mcp-ai-bridge__column mcp-ai-bridge__column--main">

			<section class="mcp-ai-bridge__card" id="mcp-ai-bridge-connect">
				<header class="mcp-ai-bridge__card-head">
					<h2><?php esc_html_e( 'Connect an AI client', 'mcp-ai-bridge' ); ?></h2>
					<p class="mcp-ai-bridge__card-sub">
						<?php esc_html_e( 'Give the client the endpoint above and an Application Password, created under Users → Profile → Application Passwords.', 'mcp-ai-bridge' ); ?>
					</p>
				</header>

				<p class="mcp-ai-bridge__code-label"><?php esc_html_e( 'Authorization header', 'mcp-ai-bridge' ); ?></p>
				<pre class="mcp-ai-bridge__snippet"><code>Authorization: Bearer &lt;username&gt;:&lt;application-password&gt;</code></pre>

				<p class="mcp-ai-bridge__small-note">
					<?php esc_html_e( 'Application Passwords are shown in space-separated groups; paste the whole value, including the spaces.', 'mcp-ai-bridge' ); ?>
				</p>

				<details class="mcp-ai-bridge__client">
					<summary><?php esc_html_e( 'Claude Code', 'mcp-ai-bridge' ); ?></summary>
					<pre class="mcp-ai-bridge__snippet"><code>
					<?php
					echo esc_html(
						'claude mcp add --transport http my-site ' . $endpoint . " \\\n" .
						'  --header "Authorization: Bearer <username>:<application-password>"'
					);
					?>
					</code></pre>
				</details>

				<details class="mcp-ai-bridge__client">
					<summary><?php esc_html_e( 'Claude Desktop, Cursor and generic clients (JSON)', 'mcp-ai-bridge' ); ?></summary>
					<pre class="mcp-ai-bridge__snippet"><code>
					<?php
					echo esc_html(
						"{\n" .
						'  "mcpServers": {' . "\n" .
						'    "my-site": {' . "\n" .
						'      "url": "' . $endpoint . '",' . "\n" .
						'      "headers": {' . "\n" .
						'        "Authorization": "Bearer <username>:<application-password>"' . "\n" .
						'      }' . "\n" .
						'    }' . "\n" .
						'  }' . "\n" .
						'}'
					);
					?>
					</code></pre>
				</details>

				<details class="mcp-ai-bridge__client">
					<summary><?php esc_html_e( 'Codex CLI', 'mcp-ai-bridge' ); ?></summary>
					<pre class="mcp-ai-bridge__snippet"><code>
					<?php
					echo esc_html(
						"export COWORD_MCP_TOKEN=\"<username>:<application-password>\"\n" .
						'codex mcp add my-site --url ' . $endpoint . ' --bearer-token-env-var COWORD_MCP_TOKEN'
					);
					?>
					</code></pre>
				</details>

				<details class="mcp-ai-bridge__client">
					<summary><?php esc_html_e( 'OpenCode', 'mcp-ai-bridge' ); ?></summary>
					<pre class="mcp-ai-bridge__snippet"><code>
					<?php
					echo esc_html(
						"{\n" .
						'  "$schema": "https://opencode.ai/config.json",' . "\n" .
						'  "mcp": {' . "\n" .
						'    "my-site": {' . "\n" .
						'      "type": "remote",' . "\n" .
						'      "url": "' . $endpoint . '",' . "\n" .
						'      "enabled": true,' . "\n" .
						'      "oauth": false,' . "\n" .
						'      "headers": {' . "\n" .
						'        "Authorization": "Bearer <username>:<application-password>"' . "\n" .
						'      }' . "\n" .
						'    }' . "\n" .
						'  }' . "\n" .
						'}'
					);
					?>
					</code></pre>
				</details>

				<details class="mcp-ai-bridge__client">
					<summary><?php esc_html_e( 'Gemini CLI', 'mcp-ai-bridge' ); ?></summary>
					<pre class="mcp-ai-bridge__snippet"><code>
					<?php
					echo esc_html(
						'gemini mcp add --transport http my-site ' . $endpoint . " \\\n" .
						'  --header "Authorization: Bearer <username>:<application-password>"'
					);
					?>
					</code></pre>
				</details>

				<details class="mcp-ai-bridge__client">
					<summary><?php esc_html_e( 'MCP Inspector', 'mcp-ai-bridge' ); ?></summary>
					<pre class="mcp-ai-bridge__snippet"><code>
					<?php
					echo esc_html(
						"npx @modelcontextprotocol/inspector\n" .
						"# then add a Streamable HTTP server pointing at:\n" .
						'# ' . $endpoint . "\n" .
						'# Header: Authorization: Bearer <username>:<application-password>'
					);
					?>
					</code></pre>
				</details>
			</section>

			<form method="post" action="" class="mcp-ai-bridge__form">
				<?php wp_nonce_field( 'mcp_ai_bridge_save_settings', 'mcp_ai_bridge_settings_nonce' ); ?>

				<section class="mcp-ai-bridge__card">
					<header class="mcp-ai-bridge__card-head">
						<h2><?php esc_html_e( 'Inbound MCP server', 'mcp-ai-bridge' ); ?></h2>
						<p class="mcp-ai-bridge__card-sub"><?php esc_html_e( 'How this site presents itself to AI clients.', 'mcp-ai-bridge' ); ?></p>
					</header>

					<div class="mcp-ai-bridge__fields">
						<div class="mcp-ai-bridge__field">
							<label for="server_name"><?php esc_html_e( 'Server name', 'mcp-ai-bridge' ); ?></label>
							<input type="text" class="regular-text" id="server_name" name="server_name"
								value="<?php echo esc_attr( (string) $settings['server_name'] ); ?>">
							<p class="description"><?php esc_html_e( 'The name an AI client shows for this site.', 'mcp-ai-bridge' ); ?></p>
						</div>
						<div class="mcp-ai-bridge__field">
							<label for="server_description"><?php esc_html_e( 'Server description', 'mcp-ai-bridge' ); ?></label>
							<input type="text" class="regular-text" id="server_description" name="server_description"
								value="<?php echo esc_attr( (string) $settings['server_description'] ); ?>">
							<p class="description"><?php esc_html_e( 'Shown to the AI client alongside the server name, so it knows what this site is for.', 'mcp-ai-bridge' ); ?></p>
						</div>
						<div class="mcp-ai-bridge__field">
							<label for="transport_capability"><?php esc_html_e( 'Minimum capability', 'mcp-ai-bridge' ); ?></label>
							<select id="transport_capability" name="transport_capability">
								<?php foreach ( $capabilities as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $settings['transport_capability'], $value ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php esc_html_e( 'The broadest capability any user needs to reach this endpoint. Individual abilities still enforce their own checks, and publishing or making content private always requires the post type\'s publish capability.', 'mcp-ai-bridge' ); ?>
							</p>
						</div>
						<div class="mcp-ai-bridge__field">
							<span class="mcp-ai-bridge__field-label"><?php esc_html_e( 'Discovery server', 'mcp-ai-bridge' ); ?></span>
							<label class="mcp-ai-bridge__switch">
								<input type="checkbox" name="enable_discovery" value="1" <?php checked( (bool) $settings['enable_discovery'] ); ?>>
								<span><?php esc_html_e( 'Also expose the adapter\'s discovery server, so clients can find abilities registered by other plugins.', 'mcp-ai-bridge' ); ?></span>
							</label>
						</div>
					</div>
				</section>

				<section class="mcp-ai-bridge__card">
					<header class="mcp-ai-bridge__card-head">
						<h2><?php esc_html_e( 'Outbound AI provider', 'mcp-ai-bridge' ); ?></h2>
						<p class="mcp-ai-bridge__card-sub"><?php esc_html_e( 'Optional. Used when this site acts as an MCP client towards a model.', 'mcp-ai-bridge' ); ?></p>
					</header>

					<div class="notice notice-info inline">
						<p>
							<?php esc_html_e( 'Not in use yet. These settings are stored and encrypted, but this plugin does not contact an AI provider yet. Nothing here affects the MCP endpoint above.', 'mcp-ai-bridge' ); ?>
						</p>
					</div>

					<div class="mcp-ai-bridge__fields">
						<div class="mcp-ai-bridge__field">
							<label for="provider"><?php esc_html_e( 'Provider', 'mcp-ai-bridge' ); ?></label>
							<select id="provider" name="provider">
								<?php foreach ( $providers as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $settings['provider'], $value ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="mcp-ai-bridge__field">
							<label for="provider_base_url"><?php esc_html_e( 'Base URL', 'mcp-ai-bridge' ); ?></label>
							<input type="url" class="regular-text code" id="provider_base_url" name="provider_base_url"
								value="<?php echo esc_attr( (string) $settings['provider_base_url'] ); ?>">
							<p class="description"><?php esc_html_e( 'For self-hosted providers, point this at your own server, for example http://localhost:11434/v1 for Ollama.', 'mcp-ai-bridge' ); ?></p>
						</div>
						<div class="mcp-ai-bridge__field">
							<label for="provider_model"><?php esc_html_e( 'Model', 'mcp-ai-bridge' ); ?></label>
							<input type="text" class="regular-text code" id="provider_model" name="provider_model"
								value="<?php echo esc_attr( (string) $settings['provider_model'] ); ?>">
							<p class="description"><?php esc_html_e( 'Any model identifier your provider accepts.', 'mcp-ai-bridge' ); ?></p>
						</div>
						<div class="mcp-ai-bridge__field">
							<label for="provider_api_key"><?php esc_html_e( 'API key', 'mcp-ai-bridge' ); ?></label>
							<input type="password" class="regular-text" id="provider_api_key" name="provider_api_key"
								autocomplete="off" placeholder="<?php esc_attr_e( 'Leave blank to keep the stored key', 'mcp-ai-bridge' ); ?>">
							<p class="description"><?php esc_html_e( 'Stored encrypted at rest. Leave blank to keep the current key.', 'mcp-ai-bridge' ); ?></p>
							<label class="mcp-ai-bridge__switch mcp-ai-bridge__switch--danger">
								<input type="checkbox" name="clear_api_key" value="1">
								<span><?php esc_html_e( 'Delete the stored API key when saving.', 'mcp-ai-bridge' ); ?></span>
							</label>
						</div>
					</div>
				</section>

				<section class="mcp-ai-bridge__card">
					<header class="mcp-ai-bridge__card-head">
						<h2><?php esc_html_e( 'Safety and retention', 'mcp-ai-bridge' ); ?></h2>
						<p class="mcp-ai-bridge__card-sub"><?php esc_html_e( 'Loop guardrails for outbound agent runs, and how long audit records are kept.', 'mcp-ai-bridge' ); ?></p>
					</header>

					<div class="mcp-ai-bridge__fields">
						<div class="mcp-ai-bridge__field">
							<label for="max_tool_iterations"><?php esc_html_e( 'Tool call rounds', 'mcp-ai-bridge' ); ?></label>
							<input type="number" min="1" max="50" id="max_tool_iterations" name="max_tool_iterations"
								value="<?php echo esc_attr( (string) $settings['max_tool_iterations'] ); ?>">
							<p class="description"><?php esc_html_e( 'How many times an AI model may request tools in a single turn before its answer is returned as-is.', 'mcp-ai-bridge' ); ?></p>
						</div>
						<div class="mcp-ai-bridge__field">
							<label for="max_tool_calls"><?php esc_html_e( 'Tool calls per turn', 'mcp-ai-bridge' ); ?></label>
							<input type="number" min="1" max="200" id="max_tool_calls" name="max_tool_calls"
								value="<?php echo esc_attr( (string) $settings['max_tool_calls'] ); ?>">
							<p class="description"><?php esc_html_e( 'A hard ceiling on tool calls in one turn, across all rounds.', 'mcp-ai-bridge' ); ?></p>
						</div>
						<div class="mcp-ai-bridge__field">
							<label for="retention_days"><?php esc_html_e( 'Retention period', 'mcp-ai-bridge' ); ?></label>
							<div class="mcp-ai-bridge__inline-input">
								<input type="number" min="1" max="3650" id="retention_days" name="retention_days"
									value="<?php echo esc_attr( (string) $settings['retention_days'] ); ?>">
								<span><?php esc_html_e( 'days', 'mcp-ai-bridge' ); ?></span>
							</div>
							<p class="description"><?php esc_html_e( 'Audit rows older than this are deleted by the daily maintenance job.', 'mcp-ai-bridge' ); ?></p>
						</div>
						<div class="mcp-ai-bridge__field">
							<span class="mcp-ai-bridge__field-label"><?php esc_html_e( 'Recording', 'mcp-ai-bridge' ); ?></span>
							<label class="mcp-ai-bridge__switch">
								<input type="checkbox" name="audit_log" value="1" <?php checked( (bool) $settings['audit_log'] ); ?>>
								<span><?php esc_html_e( 'Record every MCP request with the acting user, method, target and outcome.', 'mcp-ai-bridge' ); ?></span>
							</label>
							<label class="mcp-ai-bridge__switch">
								<input type="checkbox" name="retain_conversations" value="1" <?php checked( (bool) $settings['retain_conversations'] ); ?>>
								<span><?php esc_html_e( 'Keep chat history so conversations continue across visits.', 'mcp-ai-bridge' ); ?></span>
							</label>
						</div>
					</div>

					<div class="mcp-ai-bridge__savebar">
						<?php submit_button( __( 'Save settings', 'mcp-ai-bridge' ), 'primary', 'submit', false ); ?>
						<span class="mcp-ai-bridge__savebar-note"><?php esc_html_e( 'Changes take effect immediately for new MCP requests.', 'mcp-ai-bridge' ); ?></span>
					</div>
				</section>
			</form>
		</div>

		<div class="mcp-ai-bridge__column mcp-ai-bridge__column--side">

			<section class="mcp-ai-bridge__card">
				<header class="mcp-ai-bridge__card-head">
					<h2><?php esc_html_e( 'Site health', 'mcp-ai-bridge' ); ?></h2>
					<p class="mcp-ai-bridge__card-sub"><?php esc_html_e( 'Everything that has to be true before a client can connect.', 'mcp-ai-bridge' ); ?></p>
				</header>

				<ul class="mcp-ai-bridge__checks">
					<?php foreach ( $checks as $check ) : ?>
						<li class="mcp-ai-bridge__check mcp-ai-bridge__check--<?php echo esc_attr( $check['status'] ); ?>">
							<span class="mcp-ai-bridge__dot" aria-hidden="true"></span>
							<span class="mcp-ai-bridge__check-body">
								<span class="mcp-ai-bridge__check-head">
									<strong><?php echo esc_html( $check['label'] ); ?></strong>
									<span class="mcp-ai-bridge__badge mcp-ai-bridge__badge--<?php echo esc_attr( $check['status'] ); ?>">
										<?php echo esc_html( $status_labels[ $check['status'] ] ?? $check['status'] ); ?>
									</span>
								</span>
								<span class="mcp-ai-bridge__check-detail"><?php echo esc_html( $check['detail'] ); ?></span>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>

			<section class="mcp-ai-bridge__card">
				<header class="mcp-ai-bridge__card-head">
					<h2><?php esc_html_e( 'Recent MCP activity', 'mcp-ai-bridge' ); ?></h2>
					<p class="mcp-ai-bridge__card-sub"><?php esc_html_e( 'The latest requests, newest first.', 'mcp-ai-bridge' ); ?></p>
				</header>

				<?php if ( array() === $recent_audit ) : ?>
					<p class="mcp-ai-bridge__empty">
						<?php esc_html_e( 'No MCP requests recorded yet. Connect a client and call a tool to see activity here.', 'mcp-ai-bridge' ); ?>
					</p>
				<?php else : ?>
					<div class="mcp-ai-bridge__table-scroll">
						<table class="mcp-ai-bridge__activity">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'When', 'mcp-ai-bridge' ); ?></th>
									<th scope="col"><?php esc_html_e( 'User', 'mcp-ai-bridge' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Request', 'mcp-ai-bridge' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Status', 'mcp-ai-bridge' ); ?></th>
								</tr>
							</thead>
							<tbody>
							<?php
							foreach ( $recent_audit as $row ) :
								$row_user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
								$row_user    = $row_user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $row_user_id ) : null;
								$row_who     = $row_user ? (string) $row_user->display_name : __( 'System', 'mcp-ai-bridge' );

								$row_created = isset( $row['created_at'] ) ? (string) $row['created_at'] : '';
								$row_when    = $row_created;

								if ( '' !== $row_created && function_exists( 'get_date_from_gmt' ) ) {
									$row_when = get_date_from_gmt( $row_created, (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ) );
								}

								$row_method = isset( $row['method'] ) ? (string) $row['method'] : '';
								$row_target = isset( $row['target'] ) ? (string) $row['target'] : '';
								$row_status = isset( $row['status'] ) ? (string) $row['status'] : '';

								$status_class = 'success' === $row_status ? 'ok' : 'error';
								?>
								<tr>
									<td class="mcp-ai-bridge__activity-when"><?php echo esc_html( (string) $row_when ); ?></td>
									<td><?php echo esc_html( $row_who ); ?></td>
									<td>
										<code><?php echo esc_html( $row_method ); ?></code>
										<?php if ( '' !== $row_target ) : ?>
											<span class="mcp-ai-bridge__activity-target"><?php echo esc_html( $row_target ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<span class="mcp-ai-bridge__badge mcp-ai-bridge__badge--<?php echo esc_attr( $status_class ); ?>">
											<?php echo esc_html( '' === $row_status ? __( 'Unknown', 'mcp-ai-bridge' ) : $row_status ); ?>
										</span>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>
		</div>
	</div>

	<footer class="mcp-ai-bridge__footer">
		<span>
			<?php
			printf(
				/* translators: 1: plugin version, 2: minimum WordPress version, 3: newest tested WordPress version. */
				esc_html__( 'MCP AI Bridge %1$s · requires WordPress %2$s or newer · tested up to %3$s', 'mcp-ai-bridge' ),
				esc_html( \McpAiBridge\VERSION ),
				esc_html( \McpAiBridge\MIN_WP_VERSION ),
				esc_html( \McpAiBridge\TESTED_WP_VERSION )
			);
			?>
		</span>
		<span class="mcp-ai-bridge__footer-credit">
			<?php esc_html_e( 'by', 'mcp-ai-bridge' ); ?>
			<a href="https://profiles.wordpress.org/simbe1/" target="_blank" rel="noopener noreferrer">simbe1</a>
		</span>
	</footer>
</div>
<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

# MCP AI Bridge

Manage your WordPress site from the AI chat you already use.

This plugin is the **inbound** half of a bidirectional AI bridge: it exposes
WordPress Abilities as MCP tools, so an AI client can read and manage site
content through a secure, capability-checked endpoint. The **outbound** half —
talking to an AI provider from the admin, and connecting to remote MCP servers
— is not implemented yet. The provider settings it will use are already stored
and validated, and are harmless in the meantime.

## Requirements

- WordPress 7.1 or newer (tested through 7.2)
- PHP 8.1 or newer, with the `json` extension
- The `sodium` extension is optional. Without it the plugin runs normally, but
  saving an AI provider API key is refused rather than stored in plaintext.
- Composer dependencies in `vendor/` (shipped in a release build; run
  `composer install --no-dev` from source)

WordPress 7.1 is the real floor, not 6.9. The Abilities API landed in 6.9, but
`meta.public` — the flag that marks an ability as intended for AI clients — is
7.1. WordPress 7.2 makes the `category` argument optional; every ability here
still sets one, so the same code runs on both releases. The plugin refuses to
boot on older core versions and says which version it found.

## Install

1. Copy the plugin directory into `wp-content/plugins/mcp-ai-bridge`.
2. Activate it. Activation does not change any site setting; it creates the
   audit-log table and schedules the daily pruning event.
3. Open **MCP AI Bridge** in the admin menu and read the status card at the top.
   Every check must be green before a client will connect.

## Connect a client

The endpoint is shown on the settings screen. It is
`https://your-site.example/wp-json/mcp-ai-bridge/v1/mcp`, or the `?rest_route=`
form if pretty permalinks are off — both work.

Authenticate with a WordPress **Application Password**, created under
*Users → Profile → Application Passwords*. The plugin accepts it in either form:

```
Authorization: Bearer <username>:<application-password>
```

```
Authorization: Basic <base64(username:application-password)>
```

Core parses `Basic` itself; the plugin's `Auth` class handles the `Bearer` form,
which is what most MCP clients send, and which core ignores because PHP does not
expose that header as `PHP_AUTH_USER` on every server configuration.

### Claude Code

```bash
claude mcp add --transport http my-site https://your-site.example/wp-json/mcp-ai-bridge/v1/mcp \
  --header "Authorization: Bearer <username>:<application-password>"
```

### Claude Desktop, Cursor, and other JSON-config clients

```json
{
  "mcpServers": {
    "my-site": {
      "url": "https://your-site.example/wp-json/mcp-ai-bridge/v1/mcp",
      "headers": {
        "Authorization": "Bearer <username>:<application-password>"
      }
    }
  }
}
```

### Codex CLI

```bash
export COWORD_MCP_TOKEN="<username>:<application-password>"
codex mcp add my-site --url https://your-site.example/wp-json/mcp-ai-bridge/v1/mcp --bearer-token-env-var COWORD_MCP_TOKEN
```

### OpenCode

Add this to `opencode.json` in your project root, or to
`~/.config/opencode/opencode.json` for a global entry:

```json
{
  "$schema": "https://opencode.ai/config.json",
  "mcp": {
    "my-site": {
      "type": "remote",
      "url": "https://your-site.example/wp-json/mcp-ai-bridge/v1/mcp",
      "enabled": true,
      "oauth": false,
      "headers": {
        "Authorization": "Bearer <username>:<application-password>"
      }
    }
  }
}
```

`oauth: false` keeps OpenCode on the `Authorization` header instead of
attempting OAuth discovery.

### Gemini CLI

```bash
gemini mcp add --transport http my-site https://your-site.example/wp-json/mcp-ai-bridge/v1/mcp \
  --header "Authorization: Bearer <username>:<application-password>"
```

### MCP Inspector

```bash
npx @modelcontextprotocol/inspector
# Add a Streamable HTTP server pointing at the endpoint above, with the
# Authorization header set.
```

### Discovery

The plugin also registers the bundled adapter's default server at
`/wp-json/mcp/mcp-adapter-default-server`, which lets a client discover
abilities registered by *other* plugins. Disable it under *Settings → Discovery
server* if you want this plugin's endpoint to be the only one exposed.

## What AI clients can do

Abilities are grouped into six categories, and every one of them carries its own
permission callback. A client sees a tool only if the connected user could
already do that thing in wp-admin.

| Category | Abilities |
| --- | --- |
| Content | list, get, create, update and delete posts, pages and custom post types |
| Taxonomies | list, create and assign terms in any taxonomy |
| Media | list, get and delete attachments |
| Users | list, get, and update profile fields and roles |
| Comments | list, reply, and approve, spam or trash |
| Configuration | site information, allowlisted options, installed plugins, MCP status |

### Deliberate limits

These are choices, not gaps:

- **No media upload.** An upload endpoint reachable by an AI client is a much
  larger attack surface than the rest of this plugin combined.
- **Reads are scoped per object.** `get-post` uses WordPress's own `read_post`
  capability, so a client cannot read a private post or someone else's draft by
  guessing an ID. Listing with `include_drafts` restricts a non-editor to their
  own unpublished content.
- **Deletes go to the trash by default.** A client must pass `force` to delete
  permanently.
- **Publishing needs the publish capability.** Creating or updating content with
  status `publish` or `private` requires the post type's `publish_posts`
  capability, exactly as in wp-admin. A contributor cannot publish through MCP.
- **New comments are held for moderation.** Reading the comment list requires
  `moderate_comments`, because it includes author email addresses and
  unapproved, spam and trashed items.
- **Options are an allowlist.** `home` and `siteurl` are excluded on purpose:
  changing them redirects every visitor and invalidates the endpoint URL the
  client is currently connected to.
- **Role changes need `promote_users`,** and the last administrator cannot be
  demoted.
- **Every ability sets `show_in_rest => false`.** An ability exposed to MCP must
  not silently become a public unauthenticated REST route.

## Security model

- **Transport gate.** The whole endpoint requires the broadest capability any
  ability needs (default `edit_posts`). This is a coarse pre-filter; per-object
  authorisation lives in each ability's `permission_callback`, which core
  evaluates on execution.
- **Sessions are capped** at 8 concurrent sessions per user, because AI clients
  tend to leak sessions when a request is interrupted rather than closed.
- **Provider API keys are encrypted** at rest with libsodium, keyed from
  `MCP_AI_BRIDGE_KEY` if defined, otherwise from the site's salts. This is
  obfuscation against database exports and plaintext backups — an attacker with
  filesystem and database access can still decrypt the values. Define a dedicated
  `MCP_AI_BRIDGE_KEY` if you need stronger separation. When libsodium is missing,
  saving a key is refused rather than downgrading to plaintext.
- **The API key is never rendered back** into the settings form. Leaving the
  field blank keeps the stored key; ticking *Delete the stored API key* clears it.
- **MCP requests are audited.** When the audit log is enabled, every routed
  request is written to the plugin's own table with the acting user, MCP method,
  targeted tool or resource, outcome and duration. Rows older than the configured
  retention period are pruned daily, and the dashboard shows the latest entries.
- **New registrations cannot default to an administrator.** Writing
  `default_role=administrator` through the configuration ability is rejected,
  and a site already holding that value is repaired to `subscriber`.

## The bundled adapter

`wordpress/mcp-adapter` v0.6.1 is a Composer dependency, not a second plugin.

Do **not** also install or activate the standalone MCP adapter plugin alongside
this one. Its v0.6.1 entry point calls `WP\MCP\Plugin::instance()`, which fatals
on an uninitialised typed static property, before this plugin gets a chance to
intervene. This plugin bootstraps the adapter directly through
`WP\MCP\Core\McpAdapter::instance()` for exactly that reason.

## Development

```bash
composer install

composer lint      # WordPress Coding Standards, incl. VIP rules
composer format    # auto-fix
composer phpstan   # static analysis, level 6
composer test      # PHPUnit unit suite
```

### Unit tests

`wp-phpunit/wp-phpunit` is deliberately not a dependency: it pins one exact
WordPress version, so the suite would fail to install on every release but one.
Instead, `tests/phpunit/stubs/wordpress.php` provides the small slice of WordPress
the pure-logic classes touch, and the suite covers the parts where a silent
mistake is most expensive — the settings allowlists, the secret cipher, the
route matching that gates authentication, the Authorization header parser and
the option-value sanitizers.

### Smoke test

Static analysis cannot tell you that a route is registered or that an
Application Password works. `tests/e2e/smoke.sh` exercises the live endpoint; it
needs only `curl`.

```bash
MCP_URL=https://your-site.example/wp-json/mcp-ai-bridge/v1/mcp \
MCP_USER=some-editor \
MCP_APP_PASSWORD=xxxx xxxx xxxx \
bash tests/e2e/smoke.sh
```

It checks that an unauthenticated request is refused, that `initialize` returns a
protocol version, that `tools/list` includes this plugin's abilities, that a
read-only ability responds, and that a write is refused for a low-privilege
user.

## Uninstall

Deleting the plugin removes its options, its scheduled events and its audit
table. **Deactivating** it does not, so the site can be brought back without
losing configuration or audit history. On multisite, every blog in the network
is swept.

## License

MCP AI Bridge is licensed under the [GPL-2.0-or-later](LICENSE).

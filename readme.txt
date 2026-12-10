=== MCP AI Bridge ===
Contributors: simbe1
Tags: mcp, ai, abilities, rest api, ai client
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage your WordPress site from the AI chat you already use.

== Description ==

MCP AI Bridge connects any Model Context Protocol (MCP) client to your WordPress site. It exposes WordPress Abilities as MCP tools, so an AI client can list, read, create, update and delete content through a secure, capability-checked endpoint.

Every ability carries its own permission callback: a client sees a tool only if the connected user could already perform that action in wp-admin. Publishing requires the publish capability, deletes go to the trash by default, and options are restricted to an allowlist.

The outbound half of the bridge — contacting an AI provider from the admin and connecting to remote MCP servers — is not implemented yet. The provider settings are stored and validated, but no outbound request is made.

== Installation ==

1. Upload the `mcp-ai-bridge` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen.
3. Open MCP AI Bridge in the admin menu and confirm every status check is green.

== Frequently Asked Questions ==

= How do clients authenticate? =

Create an Application Password under Users → Profile → Application Passwords and send it as `Authorization: Bearer <username>:<application-password>`.

= Which WordPress version is required? =

WordPress 7.1 or newer, because the plugin relies on the Abilities API and its `public` meta flag.

== Changelog ==

= 1.2.6 =
* Updated the tagline across the admin screen, plugin header, and documentation.

= 1.2.5 =
* Added OpenCode to the client connection examples.

= 1.2.4 =
* Removed hardcoded third-party AI provider endpoints.
* Removed the Tested up to and Domain Path plugin headers; added a WordPress.org readme.
* Removed the manual load_plugin_textdomain() call, which WordPress no longer needs.
* Resolved Plugin Check naming warnings.

= 1.2.3 =
* Provider allowlist no longer embeds endpoint URLs.

= 1.2.2 =
* Fixed admin asset URLs.

== Upgrade Notice ==

= 1.2.6 =
Tagline and documentation update; no settings changes required.

= 1.2.5 =
Documentation update; no settings changes required.

= 1.2.4 =
Compatibility and Plugin Check fixes; no settings changes required.

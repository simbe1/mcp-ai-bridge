#!/usr/bin/env bash
#
# End-to-end smoke test for the MCP endpoint.
#
# Static analysis cannot tell you that a route is registered, that an
# Application Password authenticates, or that the adapter actually hands back a
# tool list. This script exercises all three against a live site.
#
# Usage:
#   MCP_URL=https://site.test MCP_USER=admin MCP_APP_PASSWORD=xxxx ./smoke.sh
#
# For WordPress's built-in test suite, see wp-phpunit. This is deliberately a
# separate, dependency-free script: it needs curl and nothing else, so it can be
# pointed at staging from a laptop.
#
# @package McpAiBridge

set -uo pipefail

MCP_URL="${MCP_URL:-}"
MCP_USER="${MCP_USER:-}"
MCP_APP_PASSWORD="${MCP_APP_PASSWORD:-}"
MCP_BEARER="${MCP_BEARER:-${MCP_USER}:${MCP_APP_PASSWORD}}"

PASS=0
FAIL=0
PROTOCOL_VERSION="2025-06-18"

red() { printf '\033[31m%s\033[0m\n' "$1"; }
green() { printf '\033[32m%s\033[0m\n' "$1"; }

pass() {
	green "  PASS  $1"
	PASS=$((PASS + 1))
}

fail() {
	red "  FAIL  $1"
	[ -n "${2:-}" ] && printf '        %s\n' "$2"
	FAIL=$((FAIL + 1))
}

require_env() {
	if [ -z "${!1:-}" ]; then
		red "Missing required environment variable: $1"
		exit 2
	fi
}

require_cmd() {
	if ! command -v "$1" >/dev/null 2>&1; then
		red "Missing required command: $1"
		exit 2
	fi
}

# Sends an MCP JSON-RPC request and prints the response body.
#
# The streamable HTTP transport answers with either application/json or an SSE
# stream, so the Accept header has to offer both.
mcp_request() {
	local method="$1"
	local params="${2:-{\}}"
	local session="${3:-}"
	local headers=(
		-H 'Content-Type: application/json'
		-H 'Accept: application/json, text/event-stream'
		-H "Authorization: Bearer ${MCP_BEARER}"
	)

	if [ -n "$session" ]; then
		headers+=( -H "Mcp-Session-Id: ${session}" )
	fi

	curl --silent --show-error --max-time 30 \
		--write-out '\n%{http_code}' \
		--request POST "$MCP_URL" \
		"${headers[@]}" \
		--data "$(cat <<JSON
{"jsonrpc":"2.0","id":1,"method":"${method}","params":${params}}
JSON
)"
}

# Extracts the Mcp-Session-Id response header.
session_id() {
	printf '%s' "$1" | tr -d '\r' | awk 'tolower($1) == "mcp-session-id:" { print $2 }'
}

# Extracts the trailing status code emitted by mcp_request().
status_of() {
	printf '%s' "$1" | tail -n 1
}

# Everything before the trailing status code.
body_of() {
	printf '%s' "$1" | sed '$d'
}

# Pulls a field out of a JSON body without needing jq.
json_field() {
	printf '%s' "$1" | sed -n "s/.*\"$2\"[[:space:]]*:[[:space:]]*\"\{0,1\}\([^\",}]*\)\"\{0,1\}.*/\1/p" | head -n 1
}

printf '\nMCP AI Bridge smoke test\n'
printf 'Target: %s\n\n' "$MCP_URL"

require_cmd curl
require_env MCP_URL
require_env MCP_BEARER

# 1. The endpoint must reject an unauthenticated request.
printf '1. Unauthenticated request is rejected\n'
ANON=$(curl --silent --show-error --max-time 30 \
	--write-out '\n%{http_code}' \
	--request POST "$MCP_URL" \
	-H 'Content-Type: application/json' \
	-H 'Accept: application/json, text/event-stream' \
	--data '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}')
ANON_STATUS=$(status_of "$ANON")

if [ "$ANON_STATUS" = "401" ] || [ "$ANON_STATUS" = "403" ]; then
	pass "unauthenticated request returned $ANON_STATUS"
else
	fail "unauthenticated request returned $ANON_STATUS, expected 401 or 403" \
		"The transport permission callback is not gating the route."
fi

# 2. initialize must succeed and hand back a protocol version.
printf '\n2. initialize succeeds\n'
INIT=$(mcp_request 'initialize' \
	"{\"protocolVersion\":\"${PROTOCOL_VERSION}\",\"capabilities\":{},\"clientInfo\":{\"name\":\"smoke-test\",\"version\":\"1.0.0\"}}")
INIT_STATUS=$(status_of "$INIT")
INIT_BODY=$(body_of "$INIT")
SESSION=$(session_id "$INIT")

if [ "$INIT_STATUS" != "200" ]; then
	fail "initialize returned HTTP $INIT_STATUS" "$INIT_BODY"
	printf '\nCannot continue without a session. Check the Application Password and the\n'
	printf 'transport capability on the plugin settings screen.\n'
	printf '\nResult: %d passed, %d failed\n\n' "$PASS" "$FAIL"
	exit 1
fi

if printf '%s' "$INIT_BODY" | grep -q 'protocolVersion'; then
	pass "initialize returned a protocol version"
else
	fail "initialize response has no protocolVersion" "$INIT_BODY"
fi

if [ -n "$SESSION" ]; then
	pass "server issued a session ($SESSION)"
else
	printf '  WARN  no Mcp-Session-Id; continuing stateless\n'
fi

# 3. tools/list must expose this plugin's abilities.
printf '\n3. tools/list exposes abilities\n'
TOOLS=$(mcp_request 'tools/list' '{}' "$SESSION")
TOOLS_STATUS=$(status_of "$TOOLS")
TOOLS_BODY=$(body_of "$TOOLS")

if [ "$TOOLS_STATUS" = "200" ]; then
	pass "tools/list returned HTTP 200"
else
	fail "tools/list returned HTTP $TOOLS_STATUS" "$TOOLS_BODY"
fi

if printf '%s' "$TOOLS_BODY" | grep -q 'mcp-ai-bridge/'; then
	pass "tools/list includes mcp-ai-bridge abilities"
else
	fail "tools/list contains no mcp-ai-bridge abilities" \
		"Abilities are probably not being registered, or meta.public is not set. See the status table on the plugin settings screen."
fi

TOOL_COUNT=$(printf '%s' "$TOOLS_BODY" | grep -o '"name"[[:space:]]*:[[:space:]]*"mcp-ai-bridge/[^"]*"' | wc -l | tr -d ' ')
printf '        %s abilities exposed\n' "$TOOL_COUNT"

if [ "${TOOL_COUNT:-0}" -ge 1 ]; then
	pass "$TOOL_COUNT abilities exposed"
else
	fail "no abilities exposed"
fi

# 4. A read-only call must work end to end.
printf '\n4. A read-only ability responds\n'
SITE=$(mcp_request 'tools/call' \
	'{"name":"mcp-ai-bridge/get-site-info","arguments":{}}' "$SESSION")
SITE_STATUS=$(status_of "$SITE")
SITE_BODY=$(body_of "$SITE")

if [ "$SITE_STATUS" = "200" ] && printf '%s' "$SITE_BODY" | grep -q 'site_url'; then
	pass 'get-site-info returned site details'
elif [ "$SITE_STATUS" = "200" ]; then
	fail 'get-site-info returned no site_url' "$SITE_BODY"
else
	fail "get-site-info returned HTTP $SITE_STATUS" "$SITE_BODY"
fi

# 5. A write must be refused without the capability.
printf '\n5. A write ability is refused for a low-privilege user\n'
if [ -z "$MCP_USER" ]; then
	printf '  SKIP  set MCP_USER to run the capability check\n'
else
	WRITE=$(mcp_request 'tools/call' \
		'{"name":"mcp-ai-bridge/update-option","arguments":{"name":"blogname","value":"should-not-apply"}}' "$SESSION")
	WRITE_BODY=$(body_of "$WRITE")

	if printf '%s' "$WRITE_BODY" | grep -qi 'denied\|permission\|capability\|error'; then
		pass 'update-option was refused'
	else
		fail 'update-option was not refused for a low-privilege user' \
			"Expected a permission error. If this user really is an administrator the check is inconclusive; confirm blogname was not changed."
	fi
fi

printf '\nResult: %d passed, %d failed\n\n' "$PASS" "$FAIL"

[ "$FAIL" -eq 0 ]

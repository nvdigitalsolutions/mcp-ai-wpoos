// SPDX-License-Identifier: MIT
/**
 * @fileoverview The scope vocabulary and the tool-to-scope map, with the
 * hierarchy that lets a write scope imply its read scope.
 */
// ---------------------------------------------------------------------------
// scopes.ts — the scope vocabulary and the tool → required-scope map.
//
// Single source of truth: the registry filters tools/list by these scopes and
// the BFF rejects a tools/call whose principal lacks them. Annotations are
// NOT authorization (the MCP spec says clients must treat annotations as
// untrusted); this map is.
// ---------------------------------------------------------------------------

export const SCOPES = ['mcp:read', 'mcp:write', 'mcp:publish'] as const;

export type Scope = (typeof SCOPES)[number];

/**
 * Required scope for every site tool. `null` means the tool is safe for an
 * anonymous caller (it still returns a reduced projection for one).
 */
export const TOOL_SCOPES: Record<string, Scope | null> = {
	site_status: null,
	preview_url: 'mcp:read',
	eca_list: 'mcp:read',
	eca_get: 'mcp:read',
	eca_availability: 'mcp:read',
	content_list: 'mcp:read',
	content_get: 'mcp:read',
	content_create: 'mcp:write',
	content_update: 'mcp:write',
	content_delete: 'mcp:write',
	rebuild_trigger: 'mcp:write',
	tokens_get: 'mcp:read',
	contrast_check: 'mcp:read',
};

export function isScope(value: string): value is Scope {
	return (SCOPES as readonly string[]).includes(value);
}

/** Parse a JWT `scope` claim (string or array) into known scopes. */
export function parseScopes(value: unknown): Scope[] {
	const raw = Array.isArray(value) ? value : typeof value === 'string' ? value.split(/\s+/) : [];
	return raw.filter((entry): entry is Scope => typeof entry === 'string' && isScope(entry));
}

/**
 * Whether a principal's scopes satisfy a required scope.
 *
 * Hierarchy: `mcp:write` implies `mcp:publish` unless the site splits them.
 * `mcp:read` is never implied by write — a token must carry it explicitly.
 */
export function scopeSatisfied(
	granted: ReadonlySet<Scope>,
	required: Scope | null,
	splitPublish = false
): boolean {
	if (required === null) {
		return true;
	}
	if (granted.has(required)) {
		return true;
	}
	if (required === 'mcp:publish' && !splitPublish) {
		return granted.has('mcp:write');
	}
	return false;
}

/** The scopes a capability envelope grants an operator credential. */
export function envelopeScopes(access: 'read' | 'write', splitPublish = false): Scope[] {
	if (access === 'read') {
		return ['mcp:read'];
	}
	return splitPublish
		? ['mcp:read', 'mcp:write', 'mcp:publish']
		: ['mcp:read', 'mcp:write'];
}

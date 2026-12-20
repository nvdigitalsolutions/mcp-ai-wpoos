// SPDX-License-Identifier: MIT
/**
 * @fileoverview `deploy.mcp` normalization and env notes (Proposal 182).
 */
import { describe, expect, it } from 'vitest';
import { normalizeSiteMcp, siteMcpEnvNotes } from '../lib/site-mcp-config.ts';

const ECA = { publicOrigin: 'https://eca.directory', manage: true };
const ECA_NO_MANAGE = { publicOrigin: 'https://eca.directory', manage: false };

describe('normalizeSiteMcp', () => {
	it('is disabled when absent or false', () => {
		expect(normalizeSiteMcp(undefined, ECA).enabled).toBe(false);
		expect(normalizeSiteMcp(false, ECA).enabled).toBe(false);
	});

	it('true/read defaults to a public read surface with the manager provider', () => {
		const config = normalizeSiteMcp(true, ECA);
		expect(config).toMatchObject({
			enabled: true,
			access: 'read',
			reads: 'public',
			splitPublish: false,
			auth: { siteToken: true, managerSession: true, oauth: false },
		});
		expect(normalizeSiteMcp('read', ECA)).toEqual(config);
	});

	it('write enables the write envelope', () => {
		expect(normalizeSiteMcp('write', ECA).access).toBe('write');
	});

	it('refuses a manager-session provider without /manage', () => {
		expect(() =>
			normalizeSiteMcp({ auth: { managerSession: true } }, ECA_NO_MANAGE)
		).toThrow(/deploy\.manage/);
		expect(normalizeSiteMcp({ auth: { managerSession: false } }, ECA_NO_MANAGE).auth.managerSession).toBe(false);
	});

	it('refuses a configuration with no credential provider', () => {
		expect(() =>
			normalizeSiteMcp({ auth: { siteToken: false, managerSession: false } }, ECA_NO_MANAGE)
		).toThrow(/no credential provider/);
	});

	it('refuses an incomplete OAuth configuration', () => {
		expect(() =>
			normalizeSiteMcp({ auth: { oauth: { issuer: 'https://as.example', jwksUri: '' } } }, ECA)
		).toThrow(/jwksUri/);
	});

	it('refuses a non-https OAuth issuer or JWKS', () => {
		expect(() =>
			normalizeSiteMcp(
				{ auth: { oauth: { issuer: 'http://as.example', jwksUri: 'https://as.example/jwks' } } },
				ECA
			)
		).toThrow(/https/);
	});

	it('requires the audience to be this site MCP resource', () => {
		expect(() =>
			normalizeSiteMcp(
				{
					auth: {
						oauth: {
							issuer: 'https://as.example',
							jwksUri: 'https://as.example/jwks',
							audience: 'https://other.example/mcp',
						},
					},
				},
				ECA
			)
		).toThrow(/audience/);
	});

	it('defaults the audience to <origin>/mcp', () => {
		const config = normalizeSiteMcp(
			{ auth: { oauth: { issuer: 'https://as.example', jwksUri: 'https://as.example/jwks' } } },
			ECA
		);
		expect(config.auth.oauth).toMatchObject({
			audience: 'https://eca.directory/mcp',
			algorithms: ['RS256', 'ES256'],
		});
	});

	it('refuses none and HMAC algorithms', () => {
		expect(() =>
			normalizeSiteMcp(
				{
					auth: {
						oauth: {
							issuer: 'https://as.example',
							jwksUri: 'https://as.example/jwks',
							algorithms: ['none'],
						},
					},
				},
				ECA
			)
		).toThrow(/none/);
	});

	it('emits the env notes an operator must set', () => {
		const config = normalizeSiteMcp(
			{
				access: 'write',
				reads: 'auth',
				auth: {
					oauth: { issuer: 'https://as.example', jwksUri: 'https://as.example/jwks' },
				},
			},
			ECA
		);
		const notes = siteMcpEnvNotes(config, ECA.publicOrigin).join('\n');
		expect(notes).toContain('NVOOS_MCP_ACCESS=write');
		expect(notes).toContain('NVOOS_MCP_READS=auth');
		expect(notes).toContain('NVOOS_MCP_AUTH_MANAGER=1');
		expect(notes).toContain('NVOOS_MCP_OAUTH_AUDIENCE=https://eca.directory/mcp');
		expect(notes).toContain('NVOOS_MCP_HOSTS=eca.directory');
	});

	it('normalizes the operator tool allowlist and emits it only when set (Proposal 216)', () => {
		expect(normalizeSiteMcp('read', ECA).tools).toEqual([]);
		expect(normalizeSiteMcp({ tools: [' site_status ', 'eca_list', ''] }, ECA).tools).toEqual([
			'site_status',
			'eca_list',
		]);
		expect(() => normalizeSiteMcp({ tools: 'site_status' as unknown as string[] }, ECA)).toThrow(
			/deploy\.mcp\.tools/
		);

		const broad = siteMcpEnvNotes(normalizeSiteMcp('read', ECA), ECA.publicOrigin).join('\n');
		expect(broad).not.toContain('NVOOS_MCP_TOOLS');

		const narrowed = siteMcpEnvNotes(
			normalizeSiteMcp({ tools: ['site_status', 'eca_list'] }, ECA),
			ECA.publicOrigin
		).join('\n');
		expect(narrowed).toContain('NVOOS_MCP_TOOLS=site_status,eca_list');
	});
});

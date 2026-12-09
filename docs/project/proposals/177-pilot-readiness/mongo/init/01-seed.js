// SPDX-License-Identifier: GPL-3.0-or-later
/* global db, print */

/**
 * @fileoverview Synthetic seed for the Proposal 177 MongoDB fixture (PD-11 / M5).
 *
 * Two tenants, six orders each, one tenant view per tenant, one read-only user
 * per view. The view carries the tenant predicate; the role grants `find` on
 * the view namespace only, never on the source collection.
 *
 * This runs once, on an empty data volume, through the mongo image's
 * /docker-entrypoint-initdb.d hook. Reset with:
 *
 *   docker compose down -v && docker compose up -d --wait
 *
 * Never put partner data or a real credential in this file.
 */

const pilot = db.getSiblingDB('pilot');

pilot.orders.drop();
pilot.createCollection('orders');

pilot.orders.insertMany([
	{ _id: 'acme-001', tenant_id: 'acme', order_id: 'ACME-1001', status: 'open', total: 120.0, email: 'acme1@example.test', created_at: new Date('2026-11-01T09:00:00Z') },
	{ _id: 'acme-002', tenant_id: 'acme', order_id: 'ACME-1002', status: 'paid', total: 89.5, email: 'acme2@example.test', created_at: new Date('2026-11-02T09:00:00Z') },
	{ _id: 'acme-003', tenant_id: 'acme', order_id: 'ACME-1003', status: 'shipped', total: 240.0, email: 'acme3@example.test', created_at: new Date('2026-11-03T09:00:00Z') },
	{ _id: 'acme-004', tenant_id: 'acme', order_id: 'ACME-1004', status: 'open', total: 15.75, email: 'acme4@example.test', created_at: new Date('2026-11-04T09:00:00Z') },
	{ _id: 'acme-005', tenant_id: 'acme', order_id: 'ACME-1005', status: 'paid', total: 320.1, email: 'acme5@example.test', created_at: new Date('2026-11-05T09:00:00Z') },
	{ _id: 'acme-006', tenant_id: 'acme', order_id: 'ACME-1006', status: 'shipped', total: 42.0, email: 'acme6@example.test', created_at: new Date('2026-11-06T09:00:00Z') },
	{ _id: 'globex-001', tenant_id: 'globex', order_id: 'GLOBEX-2001', status: 'open', total: 77.0, email: 'globex1@example.test', created_at: new Date('2026-11-01T10:00:00Z') },
	{ _id: 'globex-002', tenant_id: 'globex', order_id: 'GLOBEX-2002', status: 'paid', total: 199.99, email: 'globex2@example.test', created_at: new Date('2026-11-02T10:00:00Z') },
	{ _id: 'globex-003', tenant_id: 'globex', order_id: 'GLOBEX-2003', status: 'shipped', total: 56.4, email: 'globex3@example.test', created_at: new Date('2026-11-03T10:00:00Z') },
	{ _id: 'globex-004', tenant_id: 'globex', order_id: 'GLOBEX-2004', status: 'open', total: 18.25, email: 'globex4@example.test', created_at: new Date('2026-11-04T10:00:00Z') },
	{ _id: 'globex-005', tenant_id: 'globex', order_id: 'GLOBEX-2005', status: 'paid', total: 410.5, email: 'globex5@example.test', created_at: new Date('2026-11-05T10:00:00Z') },
	{ _id: 'globex-006', tenant_id: 'globex', order_id: 'GLOBEX-2006', status: 'shipped', total: 33.3, email: 'globex6@example.test', created_at: new Date('2026-11-06T10:00:00Z') },
]);

// The view predicate uses tenant_id; these indexes let --indexCheck pass.
pilot.orders.createIndex({ tenant_id: 1, status: 1 }, { name: 'tenant_status' });
pilot.orders.createIndex({ tenant_id: 1, created_at: -1 }, { name: 'tenant_created' });

// One view per tenant. The tool layer still applies the field allowlist.
pilot.createView('orders_acme', 'orders', [{ $match: { tenant_id: 'acme' } }]);
pilot.createView('orders_globex', 'orders', [{ $match: { tenant_id: 'globex' } }]);

// Read-only roles: `find` on the view namespace only. MongoDB checks the
// view's privilege, not the source collection's.
pilot.createRole({
	role: 'tenant_acme_reader',
	privileges: [{ resource: { db: 'pilot', collection: 'orders_acme' }, actions: ['find'] }],
	roles: [],
});

pilot.createRole({
	role: 'tenant_globex_reader',
	privileges: [{ resource: { db: 'pilot', collection: 'orders_globex' }, actions: ['find'] }],
	roles: [],
});

pilot.createUser({
	user: 'tenant_acme',
	pwd: 'fixture-acme-only',
	roles: [{ role: 'tenant_acme_reader', db: 'pilot' }],
});

pilot.createUser({
	user: 'tenant_globex',
	pwd: 'fixture-globex-only',
	roles: [{ role: 'tenant_globex_reader', db: 'pilot' }],
});

print(
	'seeded ' +
		pilot.orders.countDocuments({}) +
		' orders; 2 tenant views; 2 read-only users'
);

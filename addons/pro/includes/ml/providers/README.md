# Pro / ML / Providers

## Purpose

Read-only training-data providers for the Pro ML tools. Each provider turns an
existing WordPress data source into row maps plus a fitted `FeatureSpec`; none
of them writes to the source, and none returns raw identity columns such as
email, phone, or customer name.

## Tier

| | |
|---|---|
| **Distribution** | Pro |
| **PHP target** | 8.1+ (exercised only when the core ML service is available on PHP 8.2+) |
| **Loaded by** | `addons/pro/includes/ml/class-wp-mcp-ai-ml-training-data.php` |
| **Optional dependencies** | WooCommerce for the order and product providers; `WP_MCP_AI_Metric_Event_Store` for the metric provider; the CRM deal/lead CPTs for the CRM provider |

## Public Surface

| Provider | Source key | Target |
|---|---|---|
| `WP_MCP_AI_ML_WooCommerce_Orders_Provider` | `woocommerce_orders` | `is_high_value` |
| `WP_MCP_AI_ML_WooCommerce_Products_Provider` | `woocommerce_products`, `inventory` | `is_slow_mover` |
| `WP_MCP_AI_ML_Metrics_Provider` | `metric_events` | `is_spike` |
| `WP_MCP_AI_ML_CRM_Provider` | `crm_deals` | `is_won` |

All implement `Nvoos\Core\Domain\Contract\TrainingDataProviderInterface`:
`getFeatureSpec()` and `getRows( int $limit, ?string $since )`.

## Inputs / Outputs / Neighbors

- **Reads from:** WooCommerce orders/products, the measurement event store, and closed CRM deals joined to their source lead (`_lead_id`, `lead_id`, or `_deal_lead_id`).
- **Writes to:** nothing.
- **Upstream callers:** `WP_MCP_AI_ML_Training_Data::dataset()` from the Pro ML
  service when `ml_train` receives a non-`rows` `source`.
- **Downstream collaborators:** `Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec`
  and `MlService::train()`.
- **Events fired:** none; thresholds and queries are filters (`wp_mcp_ai_ml_high_value_threshold`,
  `wp_mcp_ai_ml_slow_mover_threshold`, `wp_mcp_ai_ml_metric_spike_multiplier`,
  `wp_mcp_ai_ml_woocommerce_order_query`, `wp_mcp_ai_ml_crm_deal_query`).

## Conventions

- One source per provider; the registry selects by source key.
- Labels are derived from data already available at prediction time or from the
  preceding observation, never from future rows.
- Query limits are clamped to 5,000 rows and every WooCommerce query is
  filterable for site-specific narrowing.
- Providers degrade to an empty row set when their optional dependency is
  absent; the registry turns that into `wp_mcp_ai_ml_no_rows`.
- No PII columns are emitted; identity stays in the source.

## Tests

```bash
vendor/bin/phpunit addons/pro/tests/test-ml-tools.php
vendor/bin/phpunit addons/pro/tests/test-ml-crm-provider.php
```

Covers source registration, unknown-source errors, feature-spec targets, and
closed-deal/lead joins across all three link-key shapes. The WooCommerce
providers' queries are exercised in CI where WooCommerce is available.

## Also Load

- [`../README.md`](../README.md) — Pro ML orchestration and tools.
- [`../../../lib/core/src/Domain/Ml/README.md`](../../../../lib/core/src/Domain/Ml/README.md) —
  feature specs and training requests.
- [`../../../../.context/conventions.md`](../../../../.context/conventions.md) —
  naming and style.
- `docs/project/proposals/176-classical-ml-engine-implementation-plan.md` —
  Epic 3 training-data composition.

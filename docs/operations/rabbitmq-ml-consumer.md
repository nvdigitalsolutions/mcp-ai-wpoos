# RabbitMQ ML Consumer — Deployment and DLQ Runbook

Proposal 176 E11. The dedicated ML consumer (`bin/ml-worker.php`) consumes
`nvoos.ml.train` jobs from RabbitMQ so a long model fit cannot head-of-line
block interactive tool execution.

## Topology

| Item | Value |
|---|---|
| Exchange | `wp_mcp_ai.tools` (direct, durable) |
| Queue | `<prefix>.ml.training` (default prefix `wp_mcp_ai`) |
| Routing key | `ml.train` |
| Message TTL | 6 hours |
| Dead-letter exchange | `wp_mcp_ai.deadletter` |
| Dead-letter routing key | `failed` |
| DLQ | `<prefix>.deadletter.queue`, 24-hour TTL |

The queue is declared by `WP_MCP_AI_RabbitMQ_Client::setup_infrastructure()`
alongside the tool queues. `QueueClient::enqueue()` publishes
`nvoos.ml.train` to `ml.train`; every other handler keeps `execute.normal`.

Message shape (queue-client envelope):

```json
{
  "job_id": "job_...",
  "handler": "nvoos.ml.train",
  "payload": { "request": { "algorithm": "logistic_regression", "...": "..." } },
  "user_id": 1
}
```

`WP_MCP_AI_Queue_Message::normalize()` also accepts the legacy tool envelope
(`tool_name` / `arguments` / `context`), so the generic worker and the ML worker
can share one dispatch path.

## Deploying the consumer

### Systemd (self-hosted)

```ini
# /etc/systemd/system/nvoos-ml-worker.service
[Unit]
Description=NV oOS ML Worker
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/html/wp-content/plugins/mcp-ai-wpoos
ExecStart=/usr/bin/php bin/ml-worker.php --daemon --memory-limit=512M
Restart=on-failure
RestartSec=10
TimeoutStopSec=300

[Install]
WantedBy=multi-user.target
```

`TimeoutStopSec` must exceed the longest expected fit (the worker finishes the
current message before exiting on SIGTERM).

### Cloudways cron

```cron
* * * * * php /home/master/applications/{app}/public_html/wp-content/plugins/mcp-ai-wpoos/bin/ml-worker.php --timeout=55 >> /home/master/applications/{app}/logs/ml-worker.log 2>&1
```

`--timeout=55` keeps each run inside the cron minute; overlapping runs are
prevented by the worker's exclusive lock file.

### Kubernetes

Run the same image as a single-replica Deployment with
`--daemon --memory-limit=512M`. Scale by increasing replicas: each replica
takes its own exclusive lock in its own pod filesystem, and RabbitMQ
round-robins deliveries across consumers.

### Prerequisites

- PHP `amqp` extension loaded on the worker host.
- RabbitMQ enabled in **NV oOS → Settings → RabbitMQ** (or via the matching
  constants), with the `setup` command run once: `wp mcp-ai rabbitmq setup`.
- `wp_mcp_ai_queue_worker_dedicated` enabled (option or filter) so
  `QueueClient` suppresses the Action Scheduler fallback for jobs published to
  RabbitMQ.

## Verifying the pipeline

1. `wp mcp-ai rabbitmq status` — connection and queue depths.
2. `wp mcp-ai rabbitmq list-queues` — `<prefix>.ml.training` is listed.
3. Queue a job from PHP:

   ```php
   $service = new WP_MCP_AI_ML_Service();
   $job     = ( new WP_MCP_AI_ML_Service() )->enqueue_train(
       $rows, 'y', 'logistic_regression', array( 'max_iter' => 200 ), array(), 'normal', 'smoke-1'
   );
   ```

4. Watch the worker log for `Trained model … for job …`.
5. `wp mcp-ai ml_job_status` (tool) or `/wp-json/...` — the job store reports
   `completed` with the model id and metrics.
6. The heartbeat transient `wp_mcp_ai_ml_worker_heartbeat` is fresh while a
   worker is alive (used by health checks).

## DLQ runbook

Messages reach `wp_mcp_ai.deadletter` when:

- a fit throws (data validation, budget refusal, schema error),
- a message lands on the ML queue that is not an ML job,
- the message TTL expires before a consumer picks it up.

### Triage

1. Inspect the broker queue:

   ```bash
   rabbitmqadmin get queue=wp_mcp_ai.deadletter.queue count=20
   ```

2. Inspect the in-plugin ledger (if the DLQ bridge recorded the failure):

   ```bash
   wp option get wp_mcp_ai_dead_letter_queue --format=json
   ```

   The ledger keeps the error class, message, and retry history for
   `job_queue` entries.

3. Find the matching `wp_mcp_ai_job_store` row by `job_id` and read `error`.

### Replay

Fix the underlying cause first (rows, budget, algorithm parameters), then
republish the original message to `wp_mcp_ai.tools` with routing key
`ml.train`:

```bash
rabbitmqadmin publish exchange=wp_mcp_ai.tools routing_key=ml.train \
  payload='{"job_id":"job_...","handler":"nvoos.ml.train","payload":{"request":{...}}}'
```

or re-queue through the plugin:

```php
( new WP_MCP_AI_ML_Service() )->enqueue_train( $rows, 'y', 'logistic_regression', array(), array(), 'normal', 'replay-1' );
```

Do not replay a message whose payload contains stale PII or a budget that can
no longer succeed; create a fresh request instead.

### Purge

Purge only after exporting the messages:

```bash
rabbitmqadmin purge queue name=wp_mcp_ai.deadletter.queue
```

## Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| `PHP AMQP extension is not loaded` | Worker host lacks `amqp` | Install `php-amqp` and restart the worker |
| `RabbitMQ is not available` | Settings/constants incomplete or broker down | `wp mcp-ai rabbitmq test-connection` |
| `queue_not_found` | Infrastructure never declared | `wp mcp-ai rabbitmq setup` |
| Job stays `queued` | No consumer running | Start `bin/ml-worker.php` or the generic worker with `--rabbitmq` |
| Message in DLQ after fit | Data/budget/schema refusal | Read `job_store.error`, fix rows, replay |
| Duplicate models after retry | Job retried with a new `job_id` | Use `idempotency_key` so the queue drops duplicates |
| Worker killed mid-fit | `TimeoutStopSec` too short | Raise it above the longest expected fit |

## Scaling notes

- ML fits are CPU-bound; run one worker per core and keep
  `--memory-limit=512M` or higher for tree ensembles.
- Do not mix the ML queue with `tool.execution`; the separate 6-hour TTL is what
  prevents interactive jobs from expiring behind a long fit.
- The job store is the source of truth for status; RabbitMQ delivery is
  at-least-once, so training writes should stay idempotent at the alias level
  (promote after verifying the new model).

## Related

- [`bin/ml-worker.php`](../../bin/ml-worker.php)
- [`bin/queue-worker.php`](../../bin/queue-worker.php)
- [`docs/developer/architecture/dead-letter-queue.md`](../developer/architecture/dead-letter-queue.md)
- [`docs/operations/queue-worker-systemd.md`](queue-worker-systemd.md)

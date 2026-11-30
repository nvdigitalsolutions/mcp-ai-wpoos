# Laravel Mail

## Purpose

An outbound message whose body was authored by a tool at runtime, sent
synchronously so the tool can report the real delivery outcome.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `illuminate/*` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `OutboundMessage` | Carries subject, body, and recipients from `send_group_email`; escapes the body and sends without a Blade view |

## Inputs / Outputs / Neighbors

- **Reads from:** the subject, body, and recipient list passed by the email tool.
- **Writes to:** the configured Laravel mail transport.
- **Upstream callers:** `../Adapter/EmailService.php`, through `EmailServiceInterface`.
- **Downstream collaborators:** `../../../core/src/Domain/Contract/EmailServiceInterface.php`.

## Conventions

- Escape the body before the plain-text branch adds line breaks — a tool argument is user input.
- Never queue: the tool contract counts a recipient as sent only when the send call returns without throwing.
- No Blade view and no layout: the body is complete when it arrives.
- One class for every tool-authored message; host-authored mail keeps its own mailable.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md)
- [`../../../core/src/Domain/Contract/EmailServiceInterface.php`](../../../core/src/Domain/Contract/EmailServiceInterface.php)
- [`../../../core/src/Tool/README.md`](../../../core/src/Tool/README.md) — the tools that emit messages

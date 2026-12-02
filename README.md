# Pixelforge Studio

A small image-generation product built for the PromptEdit senior product engineer take-home:
Laravel, Vue 3, Inertia and Tailwind, integrating the (simulated) Pixelforge image API.

The interesting part is money: every generation is priced from Pixelforge's token usage, at the
rates fixed when the generation was created, and recorded exactly once.

## What it does

- **Generate.** Prompt, size, quality and optional reference-image URLs. The price is shown
  before you submit: an estimate and the worst case it can reach.
- **Price.** Provider cost + 25% markup. Estimates use Pixelforge's published token rules
  (text tokens are only known within 15%, reasoning tokens within a per-quality range), so the
  final charge is computed from the real usage when the generation finishes. Failed generations
  cost nothing.
- **Track.** History with live status (queued, processing, succeeded, failed), estimated and
  actual price, and a per-token-type breakdown on each generation.
- **Webhooks.** `POST /webhooks/pixelforge`, HMAC-SHA256 signature over `t.body`, 5-minute
  replay window, deduplicated by event id, monotonic status (a generation never moves backwards
  from a final state), and a cost that can only be recorded once.
- **Balances.** Each user has a credit balance held as an append-only ledger. The worst-case
  price is reserved when you submit and settled to the real price when it finishes; failures
  release the reservation. Generation is blocked when the balance can't cover the worst case.
- **Operator report.** Credit spend, provider cost and profit per UTC day and per user, with the
  provider cost reconciled against `GET /v1/usage` from Pixelforge.

## How the money is stored

Amounts are integer **nanodollars** (1 USD = 1,000,000,000). Pixelforge reports nine decimal
places, so nanodollars are the finest unit it can express and integer arithmetic never drifts the
way floats do. `App\Support\Money` converts Pixelforge's decimal strings and applies the 25%
markup with half-up rounding to the nearest nanodollar. `App\Services\Pixelforge\Pricing` turns
usage plus rates into a cost, component by component.

## Reliability decisions

- **Idempotent create.** Every submission carries an `Idempotency-Key` (the generation's UUID), so
  a retry after a timeout can never create a second generation.
- **Retries.** 503s and rate/concurrency limits are retried with `Retry-After` and backoff, capped
  at four attempts. Validation and content-policy rejections are final.
- **Webhooks before the create response.** Events are stored first, keyed by event id, then applied
  if the generation exists. If it doesn't yet, the event stays pending and is applied the moment
  the create response lands (the request also sends `metadata.local_id` so the webhook can find
  the row even if Pixelforge answers first).
- **Lost webhooks.** The history page polls any generation that has gone quiet, and
  `php artisan pixelforge:poll` reconciles in bulk, so a missed delivery still settles.

## Running it

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Set `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` in `.env` (one key per environment; each
key has its own webhook URL and signing secret). Webhooks need a public URL in development, e.g.
`ngrok http 8000`.

Seeded accounts: `demo@pixelforge.test` / `password` and `admin@pixelforge.test` / `password`
(admin sees the operator report).

## Tests

```bash
php artisan test
```

Covers exact cost maths, the 25% markup, duplicate webhook deliveries, out-of-order events, free
failures and the balance guard.

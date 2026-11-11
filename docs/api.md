# HTTP API

The public API is versioned in the URL and served from any non-admin host:

```
https://your-domain/v1
```

All requests and responses are JSON except `sitemap.xml` and `robots.txt`. The API is
stateless and protected by project API keys rather than sessions.

## Authentication

Send a secret key as a bearer token or in `X-Api-Key`:

```bash
curl https://your-domain/v1/usage \
  -H "Authorization: Bearer mira_sk_live_..."
```

Keys are created in the dashboard under **API keys**:

- `mira_sk_*` — secret key, full scopes, shown once.
- `mira_pk_*` — publishable key, forced to `subscribers:write` only.

Scopes: `notifications:send`, `notifications:read`, `subscribers:read`,
`subscribers:write`, `usage:read`. Missing or invalid keys return `401`; a valid key
without the required scope returns `403`. Revoked, expired and inactive-project keys are
rejected. Requests are limited to 120/minute.

## Endpoints

| Method | Path | Scope | Purpose |
| --- | --- | --- | --- |
| GET | `/v1` | none | API metadata |
| GET | `/v1/health` | none | Liveness check |
| POST | `/v1/notifications` | `notifications:send` | Validate, reserve quota and send |
| GET | `/v1/notifications/{uuid}` | `notifications:read` | Notification status and counters |
| GET | `/v1/subscribers` | `subscribers:read` | Paginated subscribers; `status`, `per_page` (max 100) |
| POST | `/v1/subscribers` | `subscribers:write` | Create or update a subscriber |
| DELETE | `/v1/subscribers/{externalId}` | `subscribers:write` | Mark unsubscribed |
| GET | `/v1/usage` | `usage:read` | Today's quota usage |

## Send a notification

```bash
curl -X POST https://your-domain/v1/notifications \
  -H "Authorization: Bearer mira_sk_live_..." \
  -H "Content-Type: application/json" \
  -d '{
    "title": "Weekly digest",
    "body": "Three new updates in your workspace.",
    "url": "https://example.com/digest",
    "platforms": ["web", "android"],
    "target": { "type": "all" },
    "audience": "All subscribers",
    "idempotency_key": "digest-2026-11-11"
  }'
```

Fields:

| Field | Rules |
| --- | --- |
| `title` | Required, max 200 |
| `body` | Required, max 3000 |
| `url` | Optional absolute URL, max 2048 |
| `platforms` | Required non-empty array of `web`, `android`, `ios` |
| `target.type` | `all`, `segment` or `individual` |
| `target.value` | Segment platform/tag, or a subscriber `external_id` |
| `audience` | Optional display label, max 160 |
| `idempotency_key` | Optional; repeat requests return the original notification with `duplicate: true` |

The response is `202` with the notification payload and `units_reserved`. A repeated
idempotency key returns `200` with `duplicate: true`. No matching active subscribers or an
exceeded daily quota returns `422` with a message.

Statuses are `pending`, `queued`, `processing`, `accepted`, `failed`, `expired`. A
notification rolls up to `completed` or `failed`; individual deliveries carry their own
status. `accepted` means the provider accepted the message, not that a device displayed it.

## Subscribers

```bash
curl -X POST https://your-domain/v1/subscribers \
  -H "Authorization: Bearer mira_sk_live_..." \
  -H "Content-Type: application/json" \
  -d '{
    "external_id": "user_4821",
    "platform": "web",
    "token": "https://push.example/endpoint",
    "device": "Chrome 131 on macOS",
    "locale": "en",
    "email": "user@example.com",
    "tags": ["newsletter", "pro"]
  }'
```

`external_id` is optional; when omitted Mira generates `sub_...`. Posting the same
`external_id` updates the existing record instead of duplicating it. Platform is required
and limited to `web`, `android`, `ios`. The provider is derived automatically (Web Push,
FCM or APNs).

`DELETE /v1/subscribers/{externalId}` marks the subscriber `unsubscribed` and stops future
sends. Subscriber reads are project-scoped; `per_page` is capped at 100.

## Usage

```json
{
  "data": {
    "date": "2026-11-11",
    "used": 812,
    "limit": 1000,
    "remaining": 188,
    "accepted": 802,
    "failed": 10,
    "plan": "Free"
  }
}
```

Units are reserved before queueing, so concurrent sends cannot overspend the daily limit.
Quota warnings start at 80%.

## Webhooks

Dashboard → Webhooks registers endpoints. Deliveries include:

```
X-Mira-Event: notification.completed
X-Mira-Timestamp: 1762833600
X-Mira-Signature: sha256=<hex>
```

Verify `HMAC-SHA256(secret, timestamp + "." + rawBody)` and reject timestamps older than
300 seconds. The current demo transport dispatches `notification.completed` and
`webhook.test`; the event catalog in the UI reserves names for future fan-out events.
Delivery attempts are recorded with status, response code, latency and error text, and can
be inspected from the dashboard. Create responses include the signing secret once.

## Dashboard JSON API

The authenticated dashboard uses session auth under `/app/api`:

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/app/api/data` | Full `MiraData` snapshot |
| POST | `/app/api/projects` | Create project |
| POST | `/app/api/projects/{id}/select` | Switch active project |
| POST/DELETE | `/app/api/subscribers...` | Add or remove a subscriber |
| POST | `/app/api/notifications` | Compose a notification |
| GET | `/app/api/notifications/{uuid}` | Notification detail |
| POST | `/app/api/keys...` | Create or revoke API keys |
| POST/PATCH/DELETE | `/app/api/webhooks...` | Create, toggle, test or delete webhooks |
| PATCH | `/app/api/profile` | Update name/email |
| POST | `/app/api/password` | Change password |

These routes require the customer session, CSRF token and project ownership checks. They
are separate from the key-authenticated `/v1` API and are never available on the admin
host.

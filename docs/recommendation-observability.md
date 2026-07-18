# Recommendation Observability

## Correlation contract

`GET /api/recommendations` accepts an optional `X-Request-UUID` header. Laravel
generates a UUID when the header is omitted. The same value is used in:

- the `recommendation_requests.request_uuid` row;
- the API response body and `X-Request-UUID` response header;
- structured completion or failure logs;
- `context.downstream_request_uuid`, which must be forwarded unchanged to the
  Python service when that integration is enabled.

Request UUIDs cannot be reused to generate a second recommendation request.

## Stored ranking data

Each ranking run stores its algorithm and interaction-weight versions, complete
weight snapshot, filters, user state, confidence, fallback status, latency,
candidate count, and result count in `recommendation_requests`.

Every returned place receives a unique `result_uuid` in
`recommendation_results`. The row preserves the place, raw and final rank,
scores, score breakdown, and reason codes. Historical results therefore remain
explainable after the active configuration changes.

## Impressions and events

The client must call `POST /api/recommendations/impressions` only after the
items are actually visible. The batch needs one unique `event_uuid`, and every
visible item needs a separate unique `event_uuid`. Repeating the same batch UUID
is an idempotent replay and does not create duplicate events.

Recommendation views, clicks, skips, favorite additions, and plan additions can
be linked to both `request_uuid` and `result_uuid`. Ownership and place matching
are validated before attribution is accepted. General user events sent to
`POST /api/recommendation/interactions` always require an `event_uuid`.

For favorite attribution, send both headers:

```text
X-Recommendation-Request-UUID: <request UUID>
X-Recommendation-Result-UUID: <result UUID>
```

For a plan item, send both `recommendation_request_uuid` and
`recommendation_result_uuid` in that item.

## Funnel metrics

`GET /api/recommendations/metrics` returns distinct result-level values for the
authenticated user:

```text
CTR = distinct clicked recommendation results / distinct visible results
conversion_rate = distinct saved or plan-added results / distinct visible results
```

## Demo scenarios

Run `php artisan recommendations:seed-demo` after places have been seeded. It
creates history, nature, family, photography, mixed-interest, and cold-start
users using existing approved/open places. It does not create fake places.

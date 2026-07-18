# Behavior Signals

All recommendation behavior events are written through `InteractionService`. Direct writes to
`user_interactions` are reserved for migrations, seeders, and tests.

Weights live in `config/recommendations.php`. Every stored event carries `weight_version`, while
behavior-profile responses expose `interaction_weights_version` so experiments remain explainable.

## Event contract

- `event_uuid`: globally unique idempotency key. Reuse it when retrying the same event.
- `source`: stable API/UI origin such as `places.show`, `favorites.store`, or `plans.share`.
- `metadata`: non-sensitive context such as query, itinerary ID, rating value, or result count.
- `duration_ms`: optional measured duration in milliseconds.
- `occurred_at`: when the event happened; `created_at` is the server insertion time.
- `session_id`: optional client session identifier used for short-window deduplication.

## Signal policy

| Signal | Meaning | Default weight |
| --- | --- | ---: |
| `place_view` | Authenticated user opened place details | 1 |
| `place_click` | User explicitly selected a place | 2 |
| `recommendation_view` | Recommendation was shown | 0.5 |
| `recommendation_click` | User opened a recommended place | 4 |
| `recommendation_skip` | Explicit rejection/skip | -2 |
| `not_interested` | Explicit "not interested" action | -8 |
| `search` | Search query with filters in metadata | 1 |
| `share` | Place/recommendation/plan place was shared | 3 |
| `itinerary_add` | Place was added to a personal plan | 5 |
| `itinerary_remove` | Place was removed from a plan; neutral, not dislike | 0 |
| `favorite_add` | Place became a favorite | 8 |
| `favorite_remove` | Favorite state was removed; neutral, not dislike | 0 |
| `rating_create` | Rating was created or updated | 10 |
| `review_create` | A new or changed non-empty review was submitted | 6 |

Behavior analysis applies exponential time decay with a configurable half-life. With the default
30-day half-life, an otherwise identical 30-day-old event has half the influence of a new event.
Events older than the configured maximum age are reported as expired and do not affect the profile.

Repeated authenticated `places.show` events are suppressed for 15 minutes, and identical search
queries for 5 minutes. `X-Event-UUID` gives clients deterministic retry protection.

Chat IDs alone never create a behavior signal. A chat client must send
`metadata.behavior_action`; `itinerary_add` is accepted only when that place already exists in the
authenticated user's referenced plan.

## Ratings

Google fields remain unchanged. Local ratings extend their aggregate:

```text
combined_rating =
  (google_rating * google_reviews_count + sum(local_ratings))
  / (google_reviews_count + local_ratings_count)
```

If Google review count is unavailable, Google cannot be weighted mathematically. Local ratings are
used for the combined aggregate while the original Google rating stays separately available.

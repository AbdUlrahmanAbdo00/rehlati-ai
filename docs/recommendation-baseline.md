# Recommendation Baseline

The Laravel baseline returns the same recommendation endpoint for three explainable user states.

## User states

- `pure_cold_start`: no effective place behavior and no saved preference record. Ranking uses
  quality, popularity, and the combined Google + local rating.
- `preference_cold_start`: no effective behavior, but a saved preference record exists. Ranking
  adds category preference matching.
- `behavioral_user`: at least the configured minimum effective behavior signals exist. Ranking
  blends behavior with stated preferences according to profile confidence.

The behavior-profile confidence is derived from decayed signal mass and approaches 1 gradually.
Removal from favorites or plans is neutral. Only explicit actions such as `recommendation_skip`
and `not_interested` contribute negative evidence.

## Ranking stages

1. Candidate places are scored into `raw_score` using the formula weights returned in
   `score_breakdown.formula_weights`.
2. Candidates are sorted and assigned `raw_rank`.
3. A greedy category-diversity pass applies `diversity_bonus` and assigns `final_rank`.
4. `final_score` is the post-reranking score. `score` remains its backward-compatible alias.

## Reason codes

Reason codes are stable translation keys; API clients should translate them instead of displaying
the raw key.

| Code | Meaning |
| --- | --- |
| `cold_start_quality_fallback` | General quality signals were used for a new user |
| `matches_stated_preferences` | Category matches saved preferences |
| `matches_behavior_history` | Place characteristics match observed behavior |
| `high_place_quality` | Rich place scores are high |
| `popular_place` | Popularity score is high |
| `high_combined_rating` | Combined Google + local rating is high |
| `category_diversity` | Place was promoted to reduce repeated categories |
| `balanced_recommendation` | No single reason dominated the result |

<?php

return [
    'default_algorithm' => 'rule_v1',

    'interaction_weights_version' => 'interaction_v1',

    'interaction_weights' => [
        'place_view' => 1.0,
        'place_click' => 2.0,
        'recommendation_view' => 0.5,
        'recommendation_click' => 4.0,
        'recommendation_skip' => -2.0,
        'search' => 1.0,
        'share' => 3.0,
        'itinerary_add' => 5.0,
        'itinerary_remove' => 0.0,
        'favorite_add' => 8.0,
        'favorite_remove' => 0.0,
        'review_create' => 6.0,
        'rating_create' => 10.0,
        'not_interested' => -8.0,
    ],

    'legacy_action_weights' => [
        'view' => 1.0,
        'save' => 3.0,
        'skip' => -1.0,
        'select' => 5.0,
        'remove' => 0.0,
        'share' => 4.0,
    ],

    'time_decay' => [
        'half_life_days' => 30,
        'max_age_days' => 180,
    ],

    'behavior_profile' => [
        'minimum_effective_interactions' => 1,
        'confidence_signal_saturation' => 20.0,
    ],

    'cold_start_weights' => [
        'pure_cold_start' => [
            'behavior_match' => 0.0,
            'preference_match' => 0.0,
            'place_quality' => 0.45,
            'popularity' => 0.30,
            'google_rating' => 0.25,
        ],
        'preference_cold_start' => [
            'behavior_match' => 0.0,
            'preference_match' => 0.50,
            'place_quality' => 0.20,
            'popularity' => 0.15,
            'google_rating' => 0.15,
        ],
    ],

    'reranking' => [
        'seen_category_bonus_floor' => 0.20,
    ],

    'inspiration' => [
        'semantic_candidate_limit' => 50,
        'semantic_weight' => 0.25,
    ],

    'algorithms' => [
        'rule_v1' => [
            'name' => 'Balanced Rule-Based Ranking',
            'description' => 'Balanced ranking using behavior, quality, popularity, rating, and diversity.',
            'weights' => [
                'behavior_match' => 0.40,
                'place_quality' => 0.25,
                'popularity' => 0.15,
                'google_rating' => 0.10,
                'diversity_bonus' => 0.10,
            ],
        ],
        'rule_v2_behavior_focused' => [
            'name' => 'Behavior-Focused Ranking',
            'description' => 'Gives more weight to user behavior and less weight to general place quality.',
            'weights' => [
                'behavior_match' => 0.55,
                'place_quality' => 0.15,
                'popularity' => 0.15,
                'google_rating' => 0.10,
                'diversity_bonus' => 0.05,
            ],
        ],
        'rule_v3_quality_focused' => [
            'name' => 'Quality-Focused Ranking',
            'description' => 'Gives more weight to general place quality and popularity, useful for cold-start users.',
            'weights' => [
                'behavior_match' => 0.25,
                'place_quality' => 0.35,
                'popularity' => 0.20,
                'google_rating' => 0.15,
                'diversity_bonus' => 0.05,
            ],
        ],
    ],
];

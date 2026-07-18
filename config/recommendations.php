<?php

return [
    'default_algorithm' => 'rule_v1',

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

<?php

return [
    'service' => [
        'base_url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8000'),
        'key' => env('AI_SERVICE_KEY'),
        'connect_timeout' => (int) env('AI_SERVICE_CONNECT_TIMEOUT', 2),
        'embedding_timeout' => (int) env('AI_EMBEDDING_TIMEOUT', 30),
    ],

    'embeddings' => [
        'contract' => env('AI_EMBEDDING_CONTRACT', 'embedding_v1'),
        'dimensions' => (int) env('AI_EMBEDDING_DIMENSIONS', 1024),
        'document_version' => 'place_embedding_document_v1',
        'model_name' => env('AI_EMBEDDING_MODEL', 'BAAI/bge-m3'),
        'model_version' => env('AI_EMBEDDING_MODEL_VERSION', 'bge-m3-v1'),
        'source_locale' => 'ar-en',
        'auto_refresh' => (bool) env('AI_EMBEDDING_AUTO_REFRESH', true),
    ],
];

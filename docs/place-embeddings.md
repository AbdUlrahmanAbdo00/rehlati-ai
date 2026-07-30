# Place Embeddings V1

## Ownership

Laravel owns official place data, builds the embedding document, computes its
content hash, schedules generation, and stores version history. The Python
service receives text and returns a vector. It has no database configuration and
cannot write to `places`, `users`, `user_interactions`, plans, or chat messages.

The interpretable behavior profile remains in Laravel. V1 does not create user
preference embeddings.

## Document contract

`place_embedding_document_v1` contains stable semantic attributes only:

- Arabic and English names and descriptions;
- category, subcategory, city, governorate, area type, and cultural vibe;
- categorical traits, suitable groups, demographics, seasons, activities, and
  manually maintained place tags.

Google/local ratings, review counts, popularity, opening hours, and changing
prices are deliberately excluded. They remain ranking features and cannot alter
the content hash.

## Version lifecycle

Rows in `place_embeddings` use `pending`, `active`, `failed`, or `superseded`.
PostgreSQL enforces one active row per place/model/version using a partial unique
index. A changed document creates or retries a separate row. The previous active
row is changed to `superseded` only after Python returns a valid vector, the
current content hash is revalidated, and the replacement is saved in one
transaction.

Unchanged hashes reuse the active row without another model call. Failed rows
keep a reason and increment `attempt_count`. `GeneratePlaceEmbedding` tries at
most three times with backoff; production should use a persistent queue such as
database or Redis so final exceptions also appear in `failed_jobs`.

## Internal contract

Laravel calls `POST /internal/embeddings/generate` using `embedding_v1`. The
body and `X-Request-UUID` must contain the same UUID. `X-Service-Key` is compared
securely and must come from environment configuration. Python rejects unknown
model versions and loads BGE-M3 once during FastAPI startup.

## Operation

Configure the same values in Laravel and the Python service:

```text
AI_SERVICE_KEY=<long random secret>
AI_EMBEDDING_CONTRACT=embedding_v1
AI_EMBEDDING_DIMENSIONS=1024
AI_EMBEDDING_MODEL=BAAI/bge-m3
AI_EMBEDDING_MODEL_VERSION=bge-m3-v1
```

Start the service using Python 3.12, configure the database queue, then enqueue
approved/open places:

```text
php artisan embeddings:sync-places --batch=100
php artisan embeddings:sync-places --place=12 --place=15
```

The command is safe to rerun because unchanged content is skipped by hash.

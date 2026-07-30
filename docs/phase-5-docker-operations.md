# Phase 5 Docker Operations

## Local Development

Create the ignored local environment file:

```bash
cp .env.docker.example .env.docker
```

Fill `APP_KEY`, database passwords, and a 64-hex `AI_SERVICE_KEY`. Never commit
`.env.docker` or `.env.production`.

Build and start:

```bash
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml build
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml up -d
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml run --rm laravel php artisan migrate --force
```

The development endpoints are:

```text
Application: http://localhost:8080
FastAPI:     http://localhost:8000
PostgreSQL:  127.0.0.1:5433
```

Run fast and PostgreSQL integration tests:

```bash
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml run --rm test php artisan test
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml run --rm test-postgres vendor/bin/phpunit -c phpunit.postgres.xml
```

Backfill place embeddings:

```bash
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml exec laravel php artisan embeddings:sync-places --batch=100
```

Run an exact cosine search after the queue finishes:

```bash
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml exec laravel \
  php artisan embeddings:semantic-search "I want to visit an ancient historical site" --limit=10
```

## Local Verification Record

Verified on 2026-07-24:

```text
PostgreSQL 18 + pgvector 0.8.2: healthy
place_embeddings.embedding: vector(1024)
SQLite fast suite: 141 tests / 526 assertions
PostgreSQL integration suite: 6 tests / 12 assertions
Laravel PHP-FPM: running
Database queue worker: running
Laravel scheduler: running
Nginx gateway: HTTP 200 on http://localhost:8080
Embedding queue failure: 3 attempts followed by failed_jobs
Failed refresh safety: previous active embedding remained active
Compose development and production configuration: valid
Backup and disposable restore procedure: verified locally
```

The real FastAPI/BGE-M3 smoke test, failed-job retry/recovery scenario,
automatic refresh success E2E scenario, and exact cosine E2E scenario remain
mandatory before phase 5 can be marked complete.

The first local Python image build attempt on 2026-07-24 rejected a corrupted
PyTorch download because its SHA-256 did not match the official package
metadata. The Dockerfile now uses separate cached Pip layers with retries and
keeps hash verification enabled. A second attempt was stopped because the
available connection was too slow for the remaining PyTorch and multi-gigabyte
BGE-M3 downloads. Resume with:

```bash
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml build ai-service
```

## Production Deployment

Create an ignored `.env.production` from `.env.production.example` and fill all
secrets from the deployment secret store.

```bash
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml build
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml up -d postgres ai-service
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml run --rm laravel php artisan migrate --force
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml up -d
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml exec laravel php artisan optimize
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml exec laravel php artisan queue:restart
```

Port `443` must not be exposed until TLS terminates either in Nginx with managed
certificates or in an external proxy/load balancer.

## Backup

Create a compressed logical backup outside the Docker volume:

```bash
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml exec -T postgres \
  pg_dump -U rehlati_app -d rehlati_ai -Fc > rehlati_ai.dump
```

Store the dump in an encrypted external location with a retention policy.
Back up uploaded files separately when persistent uploads are introduced.

## Restore Test

Restore into a disposable database, never directly over production:

```bash
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml exec -T postgres \
  createdb -U rehlati_app rehlati_ai_restore_test

docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml exec -T postgres \
  pg_restore -U rehlati_app -d rehlati_ai_restore_test --clean --if-exists < rehlati_ai.dump
```

Verify migrations, row counts, `vector` availability, and a semantic query before
recording the restore test as successful.

The local Docker procedure was verified on 2026-07-24 against a disposable
`rehlati_ai_restore_test` database. The restored database contained all 33
migrations present at that checkpoint and pgvector `0.8.2`. Production restore
must still be tested independently with its own backup and infrastructure.

## Failure Recovery

Inspect and retry failed embedding jobs:

```bash
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml exec laravel php artisan queue:failed
docker compose --env-file .env.production -f compose.yaml -f compose.prod.yaml exec laravel php artisan queue:retry <job-id>
```

An embedding failure must leave the previous `active` version untouched.

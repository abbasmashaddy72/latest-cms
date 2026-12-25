# Exhaustive Filament runtime tests

These fourteen original files (twelve concrete shards and two shared abstract
bases) live with their owner under `Modules/Filament/tests/Feature/Exhaustive/`.
They retain their resource/page/widget assertions and disposable test fixtures.
The concrete classes belong to both PHPUnit groups `slow` and `exhaustive`.

```sh
# All slow workflows, including the exhaustive Filament matrix
composer test:slow -- --profile --processes=2 --max-workers=4

# Only the exhaustive matrix, through the same supervised parallel runner
bash scripts/tests/filament-exhaustive.sh --profile --processes=2 --max-workers=4

# Narrow a failing shard or dataset
bash scripts/tests/filament-exhaustive.sh --filter RegisteredResourceRuntimeShard1Test --processes=2

# Inventory only; no test bodies execute
bash scripts/tests/filament-exhaustive.sh --list
```

`composer test:parallel -- --suite=all` includes normal and slow tests, including
this matrix. Normal Composer runs still exclude slow tests. Direct PHPUnit
can select `--group exhaustive` or `--group slow`.

The root launcher delegates to `scripts/tests/run.php --parallel
--suite=exhaustive --module=Filament`. It shares incremental dataset caching,
CPU/RAM worker budgeting, dataset scheduling, worker recycling, watchdogs,
private SQLite fixtures, JUnit journals, coverage and performance reports.
Reports now use `storage/test-reports/combined/` and `performance/`, rather than
the former sequential script's separate report directory.

The canonical launcher is `bash scripts/tests/filament-exhaustive.sh`. Its legacy `--list-tests` argument maps to
runner file inventory (`--list`). It accepts shared runner options;
use `--help` for that interface. `--sequential` is available for debugging.

Multiple independent test cases/datasets run concurrently; a single PHPUnit
case still runs on one worker. Increase `--processes` only within the detected
safe budget. Splitting work across shards changes scheduling, not assertions.
A source/fixture change invalidates cached affected cases; moved classes start
uncached. The full exhaustive matrix has not been certified passing by this
migration's targeted verification.

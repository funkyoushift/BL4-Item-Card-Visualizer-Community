# PHP preview performance experiment

**First test one SQLite read transaction per item.** In two local runs this reduced the median time for 60 evaluations by 58.4% and 54.6%. The experiment changes no endpoint or evaluator. The figures measure PHP CLI evaluation on Windows. Production response times remain unknown.

## Reproduce on your own inputs

Use PHP 8.4 with PDO SQLite and a trusted, built [local runtime](../../AGENTS.md). Keep the benchmark outside the web root. Pass a private JSON array of supported serial strings. Preserve case, order and duplicates. Start small because the comparison retains both item arrays in memory.

```sh
php research/php-preview/benchmark-preview.php ../runtime/Bl4ItemCards ../serials.json
```

The [CLI script](benchmark-preview.php) disables unresolved recording. It prints three source hashes, timings and equality status. Check the hashes against [MANIFEST.sha256](../../MANIFEST.sha256) and record the local database version when comparing results. The source hashes alone cannot identify a database build.

| Mode | Work per item |
| --- | --- |
| `twice` | Call Investigations::evaluate twice to model separate preview and image evaluations. |
| `once` | Call it once and reuse the item for the second output. |
| `tx1` | Use a fresh Inventory and wrap decode and inspection in one read transaction. |
| `tx8` | Share that read transaction and Inventory for up to eight items. |

The script varies mode order over three rounds. Each trial compares the SHA-256 digest of both ordered item outputs with the initial double evaluation, preserving integer versus floating-point JSON representations. A mismatch aborts the run. The digest runs outside the timer. Equality covers returned item arrays only. It does not check diagnostic side effects, pixels or in-game accuracy.

## Timings in milliseconds

Both runs used the same 60 distinct private inputs on Windows with PHP 8.4.28. Inventory.php, Preview.php and Investigations.php matched the manifest at `47380dd5d437cc4525424ea6fa9844739e232b6d`. All 24 trials passed the equality check within their respective runs.

| Mode | First run, three trials | Median | Repeat, three trials | Median |
| --- | --- | ---: | --- | ---: |
| twice | 1751.7, 2043.0, 1891.8 | 1891.8 | 2022.4, 2049.3, 2272.1 | 2049.3 |
| once | 875.9, 935.5, 980.2 | 935.5 | 939.8, 958.6, 945.3 | 945.3 |
| tx1 | 376.1, 397.8, 389.5 | 389.5 | 410.8, 429.3, 491.0 | 429.3 |
| tx8 | 316.7, 317.0, 334.0 | 317.0 | 328.4, 312.8, 327.8 | 327.8 |

Compare `once` with `tx1` for the single-item endpoint. The transaction modes call Preview directly and use reflection to access the existing read-only PDO handle. The measured difference includes that change in call path. Reusing an Inventory across items also changes connection lifetime in `tx8`. No HTTP, GD, image lookup, browser paint or concurrent requests are timed. The two possible savings should not be added together.

## What to check in review

1. On staging, test a short read transaction inside [Inventory](../../Bl4ItemCards/private/Inventory.php#L7-L11) while preserving the normal [evaluation and diagnostic path](../../Bl4ItemCards/private/Investigations.php#L80-L88). Keep reflection confined to the experiment. End the snapshot in a finally block before recording issues or drawing images. Check exceptions, invalid inputs, lock contention and database replacement.
2. Trace one inspection. [inspect.js](../../Bl4ItemCards/inspect.js#L26-L73) posts to [preview.php](../../Bl4ItemCards/preview.php#L11-L18) and requests an image. [api.php](../../Bl4ItemCards/api.php#L38-L49) evaluates the serial before checking for a cached image. Measure preview, image hit, image miss and layout changes separately. Report median and p95 under realistic concurrency.
3. If the second evaluation matters, consider reusing a trusted server-side result through a bounded, short-lived reference scoped to the requester. Preserve the independent API, rate limits, investigation counts, exact serial and context, evaluator and data versions, layout hash, mode, watermark, format, scale and width. Re-evaluate on expiry. Never trust client-supplied stats.
4. Replay the full private regression suite in both directions with mixed item types and repeated serials. Compare diagnostics, ordered properties and rendered output for both layouts. Keep serials, generated data and native observations local.

## Separate desktop evidence

A related four-worker desktop trial checked 10,000 distinct inputs. All 9,994 previously successful outputs matched the old offline calculator. Six items had crashed a desktop-only optional timing pass on a missing modifier attribute. Omitting that unresolved adjustment matched six isolated controls. Those six need independent game verification. This does not establish a defect in the PHP evaluator.

Across three fresh launches per list, two 250-card pages reached median request-to-display times of 2.461 and 2.449 seconds using shared static definitions and no saved item results. Peak private memory fell by about 100 MiB per page versus prior single runs, while summed working sets rose. Physical RAM savings remain uncertain. For a web gallery, a separate experiment could bind preview JSON to views and defer image export until requested. These desktop measurements do not predict web throughput.

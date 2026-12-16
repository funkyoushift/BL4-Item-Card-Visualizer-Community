# First-page timing and output preservation

These are offline desktop measurements from Funk's development build. They do not measure the hosted API or confirm game accuracy. No private input, captured output, runtime, or game resource accompanies this report.

## What to try in a long-lived evaluator

We found 170–210 ms of additional initialization per worker at the first shield. A decoder imported before the capacity observer had already captured a different module. Two separate module graphs then repeated the finish and effects passes. We registered the observer before decoding, verified the source revisions and module identities, and reset the callback in a finally block.

Reuse only complete, error-free intermediate pairs for exact inputs from the current batch. Clear at batch boundaries. Fall back to isolated evaluation on missing results, unexpected code or unverified bindings. A shared mutable observer is unsafe across concurrent requests. Use independent workers or explicit request-local state. In a separate control, both intermediate structures matched isolated recomputation on 838 energy and 803 armor observations including repeats. All 10,000 distinct regression inputs matched frozen full results, including diagnostics and artwork metadata. This checks preservation of existing output. Neither test identifies disputed native fields.

## Timing context

Fresh application processes used mapped reference data and worker preload with no item result cache or saved card images. OS file caches were left alone. Two early 250-card pages displayed in 1.807 and 1.623 seconds from request. A busier desktop produced 3.294 seconds with separate shield passes and 3.145 with reuse on the same page. Combined peak private memory in that pair fell from 2,180 to 2,063 MiB. These are individual observations under varying load.

Increasing the number of groups awaiting artwork from three to six, with up to eight views per group, let layout proceed while images loaded. Four subsequent fresh launches took 2.477–2.795 seconds from request or 4.328–4.768 seconds from window creation. Peak private memory ranged from 2,017 to 2,137 MiB. There was no consistent memory gain from this UI change. All cards were measured and checked before publication. Avoid treating these timings as a service latency prediction.

## Packaged evaluator follow-up

Three separate 250-item batches took 2.012, 1.866 and 2.033 seconds in a Windows desktop package with four workers and item caching disabled. The timer started after worker preload and stopped before painting. The first preload populated the reference database. Subsequent preloads reused it. Every ordered batch matched its frozen output.

We also tested the public sources at `47380dd5d437cc4525424ea6fa9844739e232b6d` against a frozen desktop baseline on 10,000 distinct inputs. Local data, rendering dependencies and the desktop calculation passes stayed in place. The reference database was disabled for this comparison.

| Desktop comparison | Full rows changed | Compact or extended views changed |
| --- | ---: | ---: |
| Packaged worker against frozen results | 0 | 0 |
| Pinned public PHP including PositionPreview | 0 | 0 |
| Pinned public PHP and JavaScript with an updated diagnostic adapter | 3 | 0 |

The three differences were confined to diagnostics. Artwork also matched. A local trace hook had assumed that neutralReload immediately followed the opening brace of the returned object. The optional timingTrace property broke that assumption. The comparison kept the public source intact on disk and adjusted the local instrumentation to locate the two adjacent neutral fields. Downstream tools that inspect timing should check this dependency before they compare results.

These are comparisons within the desktop pipeline. They cannot establish independent PHP versus JavaScript parity, hosted throughput or native accuracy.

### A difference outside the 10,000 inputs

The 10,000-item result did not cover every composition. Testing the same public PHP and JS combination on a separate 250-item nested-composition set changed the Elements field for one item in both layouts. Using the public `1d0ad73` server and primary-candidate JS pair with `47380dd` PHP restored the frozen result. This isolates a version-dependent difference. A fresh native observation would be needed to say which result is correct.

The Windows package with that pair rebuilt the reference tables locally, verified 16 database tables and matched the 10,000 frozen rows plus all three ordered 250-item batches. One local first-use import took 21.349 seconds. Subsequent batch calculations took 1.525, 1.504 and 1.651 seconds excluding preload and drawing. A separately regenerated artwork lookup matched all 750 PHP traces. That trace check does not establish image parity.

## Local JavaScript comparison

Run `node research/batch/compare.cjs --self-test` or supply two trusted, locally built runtime directories and a private UTF-8 JSON array of serial strings.

```
node research/batch/compare.cjs ../baseline ../candidate ../private-inputs.json
```

The tool starts one fresh process per runtime, sequentially. Each calls local.cjs evaluate in input order. Use immutable inputs and repeat with reversed runtime order to check filesystem warming. Import and first-call times are separate. Evaluation includes the first call. Wall time includes import, evaluation and output hashing, excluding process startup and input reading. Peak RSS comes from the child and includes shared pages. JSON digests are order-sensitive, including object keys. Standard output includes only aggregates. Exit 0 means identical serialized outputs, 1 means changed rows, and 2 means the comparison did not complete. Review differences privately before considering any optimization. This tool does not reproduce the desktop renderer or the PHP request lifecycle.

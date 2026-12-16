# Independent desktop replay qualification

MATTMAB tested FunkYouSHiFT’s MSBT 2.47.1 worker on Windows with Steam build 26007962. All 741 engine files and six observer pins verified. The supplied eight-row smoke check passed with real artwork metadata.

Two campaigns compared 22,500 and 21,500 complete rows respectively. All 44,000 comparisons matched the frozen hashes across 10,500 distinct serials. These counts include repeated runs. The third 250-row batch overlaps the 10,000. Matching the retained output establishes reproducibility. Native accuracy remains a separate question, including the unresolved nested Elements case.

## Local measurements

| 10,000 rows | One worker | Four workers |
|---|---:|---:|
| First run | 185.43 s | 81.92 s |
| Repeat | 198.08 s | 52.01 s |
| Repeat throughput | 50.5/s | 192.3/s |
| Repeat peak private memory | 296 MiB | 1,147 MiB |
| Repeat peak summed working set | 340 MiB | 1,317 MiB |
| Repeat warm median per eight | 135 ms | 153 ms |
| Repeat warm p95 per eight | 273 ms | 212 ms |

Four-worker throughput improved by 2.26× and 3.81× over one worker. The 250-row holdout matched with one through four workers. Results depend on machine load and filesystem caching. Use a single worker for interactive previews and budget memory before increasing concurrency.

The independent measurement driver streamed batches with fresh per-worker SQLite stores. Elapsed times include preload, communication, comparison and shutdown. They exclude initial extraction, game import and reference parsing. Memory sampling covered worker descendants about every 100 ms, excluding the driver. Shared resident pages can be counted more than once. The supplied launcher buffers complete rows and can consume additional memory. Its built-in timing and the independent measurements have different boundaries.

## Service and failure checks

Separate tests of the packaged service matched exposed compact and extended views and artwork for 32 and 56 requests. Duplicate work coalesced, cache hits reused results and excess queued work was rejected. The raw worker exited without partial output on malformed or oversized batches, missing dependencies and an interrupted child. Restart against the same database matched eight of eight controls. Simulated timeout, exit and wrong response identity rejected the affected requests. A subsequent handshake succeeded.

In a restricted Windows sandbox, cancellation rejected requests but left child handles open. With normal process permissions, one and four lanes each rejected all 16 outstanding requests on cancellation and closed with zero tracked survivors. Verify process-tree termination on the target host and supervise restarts. Restrictive filesystem permissions also prevented the initial artwork database hard link in one environment.

These checks cover local worker execution. They do not qualify web hosting, rendered pixels, game balance, or unrestricted process lifetimes. The harness is optional and does not change the public API or enable desktop workers in production.

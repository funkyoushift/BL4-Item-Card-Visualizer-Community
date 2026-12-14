# Inventory grammar research

Start with [the evidence table](#evidence) and [the controlled comparison](#controlled-comparison). Run the synthetic suite before using a game-data runtime. This is an offline companion to FunkYouSHiFTâ€™s [preview and cycle investigation](../../ISOLATED_REVIEW.md). It adds no API flag or default evaluator behavior.

## Reproduce

From the repository root use Node 24 and PHP 8.4 CLI. Set PHP_BIN if php is outside PATH.

```sh
node research/grammar/check.cjs
node codec-test.cjs
```

The first command copies only the existing [JS](../../grammar/project.cjs) and [PHP](../../grammar/project.php) projectors into a temporary directory, installs invented lab and pool definitions, and removes that directory on completion. It checks 284 cases including 256 numeric versus symbolic key combinations with all eight fields present. It compares encoded bytes, decoded tokens, ordered projections, original text, fields, omissions and refusals. The second command includes 107 binary controls. No native session or network is necessary. The mixed-key test differs from the historical native presence matrix.

For your own data follow [DATABASE.md](../../DATABASE.md) with permitted local inputs and an empty destination. Keep private cases outside this checkout. Example commands follow.

```sh
python build.py ../inputs ../runtime
node codec-test.cjs ../runtime ../cases.json
```

Supply a UTF-8 JSON array. Each object has t (source text), optional serial (original binary in custom Base85), and optional projection (expected numeric text or null for abstention). Use error true with no serial for malformed text. An empty array runs only the bundled controls. Inspect the result for individual fixtures before aggregating. The accepted counter includes bundled rows. The offline projectors take text via require('./grammar/project.cjs')(text) or projectSerial($text) after requiring grammar/project.php from the built runtime. Both require the generated grammar/names.json. Keep the exact source bytes separately. A projection intentionally drops metadata and cannot serve as a save writer.

## Evidence

The following are historical offline observations on tested inputs. No new game session was used for publication. Native construction, saved sequence, card display and gameplay activation measure different things.

| Question | Evidence and limits |
|---|---|
| How is the header framed? | Equipment samples have root, version, keyed pairs separated by pipes, then a double pipe and ordered payload. String tokens occur in both headers and parts. A common lookup implementation is unproven. |
| Which keys survived? | Five save controls included a symbolic record whose ordered keys gs, ts, dc, lk, id, bb, ws, wb persisted as 1, 5, 6, 7, 8, 10, 2, 3. Root and part names became numeric. Two adjacent shared parts became one list. One interleaved numeric record stayed byte-exact. |
| What initializes an item? | All 256 subsets constructed on one family. All 128 with gs=50 showed level 50. The other 128 showed level 1. Only the empty subset lost the expected title. Even an unknown complete pair retained identity in a separate control. Requiring wb for this example is disproven. Recognizing an unknown key does not follow. |
| Does order matter? | Six short permutations, rotations, reversals and mixed key forms supported keyed lookup. Last tested value won for conflicting gs, ws and wb, including case variants. Other duplicate keys remain uncertain. Preserve every occurrence. |
| What affects valuation? | With gs and ws fixed, toggling wb=6 explained a difference of 1,520. Omitting ws gave variable results. These observations do not identify a universal wear function. Do not add valuation to the API. |
| Which schema facts are weaker? | The key `at` at index 4 is declared randomized Float and ft at 9 occurs in a default schema. Neither binding was established for this weapon. dc also has a Float declaration and persisted an integer code. A dedicated float token remains unverified. Matt identifies ft as firmware transfer lock and bb as buyback. Inventory effects remain untested. No isolated card role was established for ts, dc, lk or id. |
| What about non-equipment? | Family 28 has examples with a string key and symbolic value terminated by one pipe. Ninety local variants round-tripped. Native activation, case handling and any numeric alias remain unverified. No card projection is offered. |

## Parts and termination

Read [WIRE.md](../../WIRE.md) for the codec. The historical token stream uses a four-block low-first VARINT up to 65,535. Wider scalar and list values can use VARBIT through 2,147,483,647. Reject unrepresentable writes. A wide scalar does not expand the local part-index field. Scoped lists terminate with separators. The list grammar provides no evidence for a native selection limit. Unsupported local suffixes 000 and 011 failed 35 local mutations each. All 35 normal 010 controls passed. No native meaning is assigned to the rejected forms.

Treat each occurrence as an ordered pair of scope and index with its original position and spelling. Never sort or deduplicate the evidence. In these examples the test map assigns lab to 7 and pool to 8.

| Synthetic payload under symbolic lab | Expected projection or safeguard |
|---|---|
| `".body" ".body"\|` | Two local occurrences, both retained. |
| `"lab.", "body" {3} {8:[4 4]} "body"\|` | Numeric local omitted, scoped list retained twice, relative lookup resumes. |
| `"lab.body" "pool.boost" "lab.body"\|` | Local, foreign, local in order. |
| `".body"\| "pool.", "boost"\|` | The first top-level pipe ends this payload. The tail is recorded as omitted. |
| `"lab.", "body"\| "pool.", "boost"\|` | A declared group consumes its separator and both groups survive. |
| `"lab.", "pool.boost"\|` | Abstain. An embedded qualified reference failed in a declared relative group. |

Four extracted leading-dot examples resolved against symbolic roots. In numeric-root variants dotted locals disappeared. The reverse mismatch also occurred for unscoped numeric parts under symbolic roots. Explicit numeric scopes survived. Ending a group and continuing bare failed. Returning with another declaration worked. A comma also lost the qualified tail in one shape. One padded missing-pipe success is insufficient to permit general omission.

Twelve terminal repeats of the first composition in fully qualified controls normalized away. This narrow observation does not license deduplication elsewhere. Repeated ordinary bodies persisted. A leading shared list followed by a dotted composition lost that composition and changed metadata in one reversed control. Keep that case unresolved.

## Controlled comparison

A Darkbeast control retained the same 15 local entries. The persisted shared tail determined the difference below. The widget channels are recorded separately to avoid mistaking active element selection for a grammar change.

| Shared tail | Prefix component | Damage | DPS | First / second channel |
|---|---|---|---|---|
| None | Pre-Emptive | 1,040 Ã— 2 | 8,190 | absent / absent |
| 1:10 | Captured | 832 Ã— 2 | 6,552 | 469 / 469 |
| 1:44 | Pre-Emptive | 1,040 Ã— 2 | 8,190 | absent / 756 |
| 1:10 then 1:44 | Captured | 832 Ã— 2 | 6,552 | 469 / 605 |

Adding the first shared source multiplied displayed damage and DPS by 0.8 here. Removing it accounts for the 25% increase. The second source alone changed the secondary channel. Preserve the evaluatorâ€™s uncertainty classification. This pair does not establish a universal elemental penalty.

## Ingestion contract for contributors and agents

1. Freeze input bytes, decoded tokens, root spelling, header order, element selection and build. Retain a separate ordered projection and omission log. Compare expanded lists by occurrence, including scope.
2. Record native construction failure separately from a saved empty sequence. For every successful save compare original and normalized bytes as well as semantic order. Keep unknowns explicit.
3. For Funkâ€™s composition and inherited rarity work, vary only the composition position, then compare saved ownership and inherited attributes before assigning a scaling rule. Four controls retained expected indices yet had a fallback title and dash DPS.
4. For primary behavior, preserve source position and duplicate count. Swap only competing owners while fixing the elemental tail. A different persisted sequence confounds any tie-break test.
5. Compare an order-sensitive signature with the sorted multiset used by the preview warning. Repeat isolated previews in both orders with distinct fillers as described in the linked investigation. A warning is not proof of cache identity or bleedthrough. No preview state belongs in ordinary evaluation.
6. Keep hypotheses outside default code. A matching card does not establish equal initialization, active effects, legality or byte preservation.

## Verification boundary

The private archive contains supplied examples, generated controls, six native batch receipts, saved sequence comparisons and lookup data. Its local inventory has SHA-256 receipts. These are maintainer-reported findings. No private inputs or native archives are bundled here. The synthetic suite reproduces adapter behavior only.

Across 102 controls covering seven categories, both codecs round-tripped all inputs. 97 saved. The 92 accepted projections matched persisted order. Five construction failures, four empty sequences and one reverse-order case remained withheld. Only 79 of the 92 accepted cases had exact local JS titles. The adapters agreed across 2,004 earlier projections including refusals. The community codec was also checked locally with the 102 private fixtures. The synthetic suite can run independently without those fixtures.

See [data provenance](../../DATA_PROVENANCE.md) and [notices](../../THIRD_PARTY_NOTICES.md). Nicnl contributed foundational protocol research. The legacy private decoder implementations remain excluded.

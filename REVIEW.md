# Optional offline comparison

This review branch adds four opt-in JavaScript estimates and a local comparison page. The HTTP server, PHP renderer and ordinary local evaluation do not enable them. Existing calculations are described in [CALCULATION_NOTES.md](CALCULATION_NOTES.md). All trial fields are provisional. An empty estimates object means the evaluator abstained.

## Running locally

Build a fresh runtime from this branch using the repository instructions. Run these commands from the checkout. The optional private fixture file is a JSON array of objects with serial and expected fields. Each expected object contains only the applicable groups. Use an empty object to test abstention.

```
node review-test.cjs
node review-test.cjs ../runtime ../private-fixtures.json
node review-candidates.cjs ../runtime
```

The last command reads one case-sensitive serial per line on standard input and writes one JSON object per line. The exported createReviewer(runtimePath) factory returns a function accepting one serial. It returns the estimates directly. Invalid or unsupported inputs can throw. The command line reports these separately from abstentions. Keep the runtime, output and test inputs outside the source tree.

Open review.html locally and select a private review.json and optional matching followup.json together. The page uses local File objects, treats fields as text, disables network access and does not store the files. The viewer expects a review array with id, serial, decoded, visible, game, current, fork, currentCore, forkCore, groups and issues. Each display model maps group names to arrays of labeled lines. Each core entry has game and match fields. The follow-up document has a changed map keyed by id with overrides, groups and core for each changed card. Use the matching pair from the same replay. The PHP pane compares exact strings, the other panes use the recorded normalization grades where supplied. The page reads previously scored comparisons. The command above calculates independent candidate fields only.

## Scope and limits

* **Heavy** requires a single selected light beam, one explicit unit override, a positive rate and magazine, no damage points and only supported scale effects. It evaluates the installed per-shot and heavy DPS expressions with a single comparison projectile. Unresolved count selection in other behavior combinations remains open.
* **Relay** follows the active headline reference and uses the installed expression. When comparison timing operands are missing it checks existing cycle estimates. The native timing choice has not been recovered.
* **Composition** examines ambiguous grenades with three or more resolvable composition choices of equal scale. It compares the first encoded parent chain without dropping or reordering explicit parts. A damage or cooldown estimate is returned only for finite candidates. Parent selection, template precedence and blank fields are still under investigation.
* **Alternate damage** checks one eligible Railgun or Laser Wire behavior, verifies the secondary argument and uses ordered single-precision scale products. Missing table cells require an exact typed default. Repeated behaviors or competing sources are outside scope.

The reviewer uses a narrow English display formatter for nonnegative values with zero precision. The new local diagnostic options traceTiming and compositionIndex let the reviewer examine intermediate timing operands and individual composition branches. Neither option is set by normal calls. The original source-import baseline and asset allowlist remain unchanged.

## Validation

A private replay on Steam build 26007962 covered 148 visible investigation cards, 64 independent control cards and a historical list of 1,563 inputs. Some investigation inputs also occur in the historical list. All 1,775 evaluations reproduced the expected candidate objects, including abstentions, and their ordinary JavaScript outputs were identical to the previous branch build. The estimates applied to 20 investigation cards and 64 controls. All 89 predeclared control values or full text lines agreed. No historical input exercised the new branches. One additional invisible pickup produced an unsupported JavaScript input and was excluded from the 1,775 checks. These checks do not establish universal parity.

The local build used the previously qualified private input and art digests. Those differ from the public snapshot. Codec checks, the existing 15 paired PHP and JavaScript checks, and the seven-family local render test passed. The local Node 26 qualification launcher allowed loopback networking under its permission model. The documented public toolchain uses Node 24. The comparison page was exercised in headless Chromium with both private files. No private fixtures, captured data or runtime resources are included here.

To roll back, omit the optional reviewer or use the earlier review commit 1d0ad73.

## Pairing evidence

Funk's viewer accepts review.json on its own. For paired viewing, followup.json must contain a top-level sourceSha256 with the lowercase SHA-256 digest of the exact review.json bytes. Generate this at scoring time. A changed byte, duplicate case ID, missing digest or foreign case ID invalidates the pair. This checks correspondence, not authenticity. Keep evidence outside the checkout.

For older batches, first verify the original archive manifest, case associations and both file hashes. Only then add the verified digest to a separate working copy of the follow-up. Never bind arbitrary files just to suppress a mismatch.

The reviewer accepts plain and typed exports. Missing heavy or Relay expressions return an unsupported reason instead of an estimate. Ordinary abstentions remain empty objects. Run node review-test.cjs for normalization, missing formula and digest checks.

See [isolated preview review](ISOLATED_REVIEW.md) for the independent history check and tied primary damage experiment.

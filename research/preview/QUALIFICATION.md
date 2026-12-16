# Detached preview and item-card qualification

FunkYouSHiFT · Steam build 26007962 · Follow-up to [preview isolation](README.md)

The new stratified sample returned **242/250 matching cards before observation** and **250/250 after correction** in the private lab. The strongest evidence about the disputed cooldowns came from changing the preview order. Two isolated readings of each supported the standalone values. The historical values matched earlier panels.

This contribution includes two opt-in diagnostics and synthetic tests. The tables below describe the wider experimental lab. The public JS and PHP calculators, API, renderer and qualification scores are unchanged by this patch. The lab used local exports. Cross-session hotfix equivalence remains unknown.

## Random draw and paired observations

Of 24,703 supplied rows, 24,607 were distinct. Screening for overlap and related variants left 23,756 candidates. The draw used a recorded seed, at least two per inventory root, five per class-mod root and a shuffled remainder without repeated identity groups. This covers rare types deliberately. The source was described as legitimate by its owner. Legitimacy was not independently established.

The 250 items covered 69 roots and 12 types. They included 42 assault rifles, 29 pistols, 26 shotguns, 26 sniper rifles, 22 enhancements, 21 SMGs, 20 class mods across four classes, 17 grenade gadgets, 16 repair kits, 15 heavy gadgets, eight energy shields and eight armor shields.

Both layouts were frozen before native reads. After 16 warm-ups, each target was previewed once, followed by 512 distinct intervening spacers and the targets in reverse. All 500 target requests produced fresh widgets. All 250 pairs agreed by complete widget digest. Compact checks native primary order. Extended uses normalized presentation. The layouts share the same observations.

| Per layout | Frozen before capture | Development replay |
|---|---:|---:|
| Complete normalized cards | 242/250 | 250/250 |
| Broader numerical fields | 1,311/1,316 | 1,316/1,316 |
| Mapped numerical fields | 1,131/1,136 | 1,136/1,136 |
| All mapped fields | 1,414/1,431 | 1,423/1,431 |

The eight mapped abstentions are identical dashes, four each for instant healing and healing over time. The replay reuses observed examples. Keep those groups out of the next blind draw. No measured rate covers price, equipment context, pixels or damage dealt.

## Calculation findings for independent review

- Four titles needed an explicitly resolved neutral zoom term in the absence of ADS points. Preserve unknown input states. Separately, a late composition can affect initialization before the stat-prefix comparison.
- One single-load reload loop changed a 4.3s base to 5.9555s, displayed as 6.0s. DPS changed from 3,737 to 2,978. Two further timing boundaries depended on single-precision operands.
- A partial child definition replaced an array and discarded two parent effects on the same use-mode mask. Restoring the guarded parent spread and impulse terms moved accuracy from 88% to 86% on the final random miss. Validate the provider, parent, child and mask before considering inheritance. A constant percentage correction failed controls.
- In alternate-element tests, reordering the same parts could preserve or remove a second mode. Matching owner, mask, strict priority and surviving removals explained the tested cases. Counts alone failed. All 146 targeted visibility checks agreed on replay. Exact owner binding remains conditional.
- Preserve distinct damage labels from the selected template, including punctuation. Keep estimate metadata separate from literal flavor text. Unknown template selection stays uncertain even when the displayed string agrees.

## Wider private replay

The staged regression set contained 11,020 rows and 10,277 unique inputs. The lab regraded the collection and recomputed affected branches. These cohorts overlap. Avoid pooling denominators. The comparison uses native observations as references and released evaluators as baselines.

| Cohort | Complete normalized cards | Broader numbers | Mapped numbers |
|---|---:|---:|---:|
| Isolated | 158/158 | 1,214/1,214 | 879/879 |
| Original GZO | 250/250 | 1,185/1,185 | 907/907 |
| Investigation | 148/148 | 510/510 | 404/404 |
| Original panel | 787/787 | 4,633/4,633 | — |
| Screened historical | 5,709/5,733 | 27,324/27,326 | 21,467/21,469 |

The original panel had previously matched 776/787 complete cards. Isolated replay resolved seven names, 33 broader numbers and 19 cards with secondary description differences. All 1,179 isolated mapped fields, 600 extreme fields and 79 slot checks agreed. Historical mapped numerical matches include 43 estimates. Relative to the prior private qualification, mapped historical numbers gained 344 with zero losses. Relative to released JS the change was +2,891/−1 and relative to PHP +2,782/−1. The same historical cooldown accounts for both losses.

## Historical disagreements and order

There are still **24 standalone historical mismatches**. The two isolated widgets for each agreed with the standalone evaluator. Twenty have differing firmware. The other four have differing secondary effects, with two primary cooldowns and two flavor strings on those cards. The cooldowns read 6s and 23s in history and 4s and 15s respectively in both isolated reads. The 23s observation is the regression against both releases.

Each disputed group equals a prior eligible panel if the files shared a session. Forcing continuity across every batch resolves all 24 but breaks a previously correct card and yields 5,732/5,733. The archive lacks reliable cross-file session identity. Do not change standalone arithmetic or rewrite the archive on this basis.

A prospective experiment used 48 ordered pairs derived from the 24 disputes, reversing order at different levels. All 96 builds were fresh and consecutive. Standalone forecasts matched the first member of each pair, 48/96. Ordered forecasts matched 96/96. Firmware identifier, label and value agreed with the prime on all 40 applicable second cards. These are targeted controls.

## Using the two diagnostics

Run `node research/preview/qualification-test.cjs` and `node research/preview/check.cjs` from the repository root. Both use synthetic inputs. The helpers in [qualification.cjs](qualification.cjs) accept local projections. Neither helper loads game files or changes predictions.

### traceSources(rows)

Pass records with a stable sessionId, consecutive nonnegative index, nonempty resolved string key and constructed set to true. Include invisible constructed previews. Omit response-cache hits, which do not advance construction positions. Start a new session when continuity is unknown. The key is an identity proxy, never an inventory serial or an unconditional proof of equality.

The ten-entry model refreshes recency while retaining the original source index. A gap, session change or unknown record clears the window. A possible source is a lead for inspecting earlier groups. Absence of a known source does not certify isolation. Continue using the existing twelve-visible-key audit and reverse checks. On the 96-position local replay the submitted helper matched every expected source index or absence in both layouts. The lab separately forecast the displayed groups.

### reviewFlavor(group)

Supply type `classmod`, resolved true and rows in **group insertion order** after verified exclusions, slot reuse and inclusion. Never feed the final sorted display list back into this step. Each row must have a finite priority, visibility set to visible, textState set to resolved, no condition and matching literal display and template. Unknown group membership must leave resolved false.

The build's short-group path moves the first strict maximum to the end of each shrinking prefix using single-precision priorities. Ties can therefore differ from a stable sort. The helper returns the estimated row index only for a tied leading priority in groups of two through eight. A null result means abstain. Larger groups, unresolved membership and conditional templates require separate work.

The lab's earlier selection matched 9/29 targeted observations. Its revised selection matched 29/29 on replay. A further 20 permutations across five hosts were frozen before observation. The previous selection matched 15/20 and the revision matched 20/20. These cases test text selection. **The narrower submitted helper**, replayed against the same local projections, matched 24/29 with five abstentions, then 20/20 with no abstentions. No eligible selection differed. The public helper was written after those observations.

## Suggested independent checks

Freeze both layouts before consulting new references. Keep isolated predictions, ordered predictions, original observations, abstentions and released baselines separate. Test changed part order with identical multiplicity, a return after a refresh, unknown session boundaries, conditional group entries, and groups beyond the short path. Retain estimates and compare regressions per field before promoting any behavior.

Only aggregates, methods and synthetic examples are included. Private inputs, captures, game data and collection tools remain outside the repository.

# Detached previews and tied damage estimates

This follow-up to PR #1 adds two independent offline diagnostics. Neither is imported by the server, the PHP renderer or the ordinary evaluator. Use a runtime built from this checkout with your own local definitions. Keep test inputs and outputs outside the checkout.

## Reproduce a comparison

Each command accepts one case-sensitive serial per line, in recorded order. Start a new history process for each session or gap in the observation sequence.

```
node review-history.cjs ../runtime 12 < ../private-inputs.txt
node isolated-review.cjs ../runtime < ../private-inputs.txt
node isolated-review-test.cjs
node isolated-review-test.cjs ../runtime ../private-fixtures.json
```

The optional JSON fixture array contains objects with a serial and an expected value. Use null for abstention, or an object with damage and dps strings from the isolated widget. The cycle reviewer returns the selected provider, hit, count, rate, shots per magazine, times and DPS. A null experimental result means an eligibility check failed. If the runtime lacks the DPS expression, each experimental result is {"status":"unsupported","reason":"missing_dps_formula"}. No estimate is produced and the batch continues. Errors are distinct from abstention.

The history tool reports zero-based positions. A check-order row refers to the previous matching identity, with the number of distinct intervening identities. Unknown inputs do not contribute to spacing. A no-recent-match result cannot guarantee isolation. Use at least twelve distinct fillers and check both directions in separate runs. Do not count repeated fillers as distinct. Compare the complete visible groups as well as the item name.

## What the executable supports

Steam build 26007962, executable SHA-256 `ba75f7c2874b16efb5536a5c0cc28918a03efd3e55d790d2e4db57de0c3a353a`. Hotfix identity is unknown. Locations below are RVAs for this image only.

* The row builder calls the key helper at 0xbb185a. The helper at 0xbb3c30 assembles four 32-bit words. The first comes from the same level lookup used by model binding. Two mix object references. The fourth combines a sorted copy of per-part hashes, including duplicates. See 0xbb3d60 through 0xbb3e79. The assembly walk at 0xc65e33 still visits parts in supplied order. No separate seed word was observed. Other inputs could affect the resolved references indirectly.
* The lookup at 0xbb3162 compares all four words. The nonempty hit path at 0xbb1919 reuses rows. The access stamp updates at 0xbb18d1. With eleven occupied entries the scan at 0xbb209a selects the minimum stamp for removal at 0xbb226a. This supports ten resident entries during ordinary operation. Empty rows and counter rollover are open.
* The exported previewWords function takes synthetic unsigned 64-bit IDs as BigInts, a numeric level and a list of nonzero part IDs. It matched all 7,845 archived input layouts under each of two synthetic ID assignments against emulation of the installed key helper. The emulation supplies the level, storage and synthetic references. Mapping inventory and composition to those two references is conditional.
* The CLI uses a separate conservative proxy based on the resolved host, composition candidates, level and sorted multiset of layer and part keys. It cannot read real process references. Late compositions, aliases, missing definitions and actual hash collisions can diverge from this proxy. Preserve the original serial and input order for the calculation.

## Current reviewer

The [joint damage and fire-rate follow-up](CARD_RESEARCH.md) supersedes the precision results below. The eligible sample increased to 88 comparisons. The remaining examples and the history tool retain their earlier scope.

## Historical isolated evidence

A new detached run separated equivalent requests with distinct previews. The ten-entry simulation predicted no hits. A twelve-entry review window flagged 25 positions for additional checking. Each recorded request had a matching serial, one increment of the build counter, a visible standalone widget and a negative outer cache flag. The outer flag alone does not establish native isolation.

The private lab evaluator matched all 393 previously disputed fields when 86 distinct serials were remeasured. These are historical field occurrences, not 393 independent items. Across 37 earlier Rowanâ€™s Charge and Herald conflicts, only the title differed from a preceding card. A reversed example retained the earlier stats across an unrelated intervening item.

| Isolated card | Ammo | Hit and count | Rate | DPS |
|---|---|---|---|---|
| Rowanâ€™s Charge | 2/Shot | 2,389 x 8 | 3.7/s | 71,512 |
| Herald | 6/Shot | 1,405 x 10 | 1.6/s | 22,778 |

The public update already gets both shot costs. The reviewer separately evaluates the first qualified primary mode using the existing candidate resolver. It requires two distinct default-priority owners, ordered primary projectile modes, one charge definition, finite reload overrides, agreement on the charge duration and a zero reload factor. The typed default is used only for a uniquely matched absent table cell. Explicit zero stays zero.

The installed charge row JAK_SG in Table_WeaponBorgCharge_Init omits its charge-time field. Its matching structure supplies 1.0. The charge factor gives 1.16499996 seconds. Rowanâ€™s unrounded 19,111.71875 damage per shot, 3,906.5 shots per magazine and a rate near 3.74598 give 71,512.2265625. See attribute0 record 3 entries 898, 901 and 923 and gbx_ue_data_table4 record 0 entry 47, row 6. The stat conversion and reducer are at 0xac224a and 0x20a770.

The opt-in reviewer matched damage and DPS together on 58 eligible cards out of 155 isolated controls. It abstained on 97. A separate set of 12 rounding-sensitive controls produced eight joint matches, two damage misses and two DPS misses, each one displayed unit. A different order of operations that matched 13 retrospective distinctions reproduced only one of those twelve targeted fields. Do not promote either order as exact.

## Other findings for follow-up

* A fresh 250-card set spanning eleven categories had 1,204 of 1,214 digit-bearing fields correct in the private lab and 1,190 in a local trace of the public PHP card formatter. Full normalized matches were 237 and 194 respectively. The samples include heavily modified items. Display text is normalized for approximation marks and enhancement grouping. The study measures card text, not pixels or gameplay.
* In 24 new reload controls, Multitaser alone still did not contribute the proposed 2.1-second override. Changing the order of Taser and Multitaser cannot explain the three reversed-order misses. Inspect template binding and scope before generalizing priority rules.
* The restricted composition experiments remain conditional. Nonleading composition, an absent cell, an explicit zero and a typed default are separate states. Investigation 113 now receives a guarded 63-second estimate.
* No private serials, runtime exports, screenshots or executable bytes are included. Remove the standalone scripts to revert the experiment.

## Unknown item types

A separate guard in server.cjs skips the weapon title branch when a resolved inventory has no identified type. The ordinary JavaScript evaluator previously threw before it could return an unresolved model. A local replay of 790 distinct inputs preserved the other 789 identity and property outputs. The one affected input now returns a null type and no calculated properties. Its game widget was invisible, so this is a robustness check only. The private regression fixture for calculation-test.cjs expects absent Damage and DPS values in both evaluators.

Offline diagnostics and the missing-type guard contributed by Funk (FunkYouSHiFT) in PR #2.

[PR #2 follow-up and preview isolation tests](research/preview/README.md) by MATTMAB, building on Funk’s research.

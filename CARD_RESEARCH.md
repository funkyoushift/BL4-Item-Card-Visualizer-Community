# Mattmab × Funk card research

Follow-up to [the isolated review](ISOLATED_REVIEW.md) and [the preview isolation study](research/preview/README.md), based on upstream commit `47380dd5`. The measurements concern standalone English item cards on Steam build 26007962. Gameplay damage, equipped comparisons, exact pixels and other builds are outside the measurement.

## What this contribution changes

* The opt-in [cycle reviewer](isolated-review.cjs) recomputes both damage and fire rate for a guarded subset of tied primary modes. It stays separate from the default JS and PHP calculators. The existing selection, charge, reload and abstention checks still run.
* The browser tools initially select **MATTMAB X FUNK**. Both retain the original signature as a choice. The PHP inspector also exposes the existing partner signatures. Explicit `watermark` value `funk` works with Native and Extended PNG, Base64 PNG and WebP. Direct image requests without this option retain the existing MATTMAB default. The selected key already participates in cache identity.
* The remaining calculation findings below describe the private lab. They are included for independent implementation and qualification. The public contribution contains no private fixtures, game assets, captured widgets or runtime databases.

## Public reviewer result

The same 787 recorded inputs were run through the upstream reviewer and this change using locally assembled definitions. Both accepted 88 and abstained on 699. The nine mismatches before this change comprised four damage displays and five DPS displays. The updated reviewer matched **both fields on all 88 eligible comparisons**. There were no new abstentions or lost matches. Each computed hit, rate and raw DPS also agreed with the corresponding independent arithmetic reconstruction.

| Comparison group | Before | After |
|---|---:|---:|
| Eligible cases from the earlier 155 controls | 58/58 | 58/58 |
| Earlier rounding targets | 8/12 | 12/12 |
| Six additional rounding targets | 4/6 | 6/6 |
| New distinguishing variants, predictions locked before capture | 9/12 | 12/12 |

The other 97 cases from the earlier 155 remain outside this reviewer. The general private lab can score those cards through other paths. Do not add these rows to the full-lab counts below.

### Why the last displayed digit changed

A reasonable-looking hit can lead to the wrong DPS when the rate supplied to the final expression is slightly different. Holding rate fixed, none of 4,032 tested four- and five-group arrangements or 23,040 six-group arrangements explained all the rounding targets. Two arrangements that each fit the first twelve targets matched only three of six new variants. The experiment had treated a rate computed with a double-precision point adjustment as fixed.

The revised candidate evaluates each eligible attribute separately. For the supported positive multiplicative path it preserves source order and duplicates within each of the following groups.

1. Direct modifiers without a mode mask.
2. The shared stat-point factor.
3. The scoped stat-point factor.
4. Direct modifiers with primary mask 1.
5. Direct modifiers with both-mode mask 3.

A factor uses the table step, rarity, manufacturer scale and points in that order, rounding each multiplication to binary32. The reducer starts its product at one, rounds each factor and product, then multiplies by the base and rounds again. The reviewer multiplies the hit by projectile count and evaluates the installed DPS expression using the recomputed rate. It retains the original reviewer estimate as a pair if either stack is unsupported. It never mixes one corrected operand with one failed reconstruction.

For example, the previous review showed 33,309 and 49,579 DPS for two discriminating variants. The reconstructed totals are 33,309.50390625 and 49,579.5. The isolated displays were 33,310 and 49,580. All twelve subsequent variants matched on both damage and DPS. Replacing only the rate matched nine, and replacing only the damage input matched eight.

Read-only observations found retained 25-entry damage and 13-entry rate sequences consistent with the proposed order. The same factor vectors occur on 58 controls. Copies in memory are not independent tests. They did not establish a live owner for every sequence. Isolated execution of the installed reducer on **176 supplied stacks** confirmed those arithmetic steps. The intermediates remain reconstructions. Matching output does not prove every engine branch, list insertion rule, cap or inherited value.

## Full private lab replay

The lab calculates once and exposes two presentations. Compact retains game row order. Extended groups imported enhancement rows after regular stats. Scoring uses the equivalent reference order in each mode. The table counts each comparison once. Results were identical in both presentations.

| Sample | Digit-bearing fields | Full normalized cards |
|---|---:|---:|
| Original GZO 250, 120 modded and 130 legitimate listings | 1,185/1,185 | 250/250 |
| Later mixed 250 | 1,214/1,214 | 246/250 |
| Earlier 58 eligible cases plus 12 rounding targets | 770/770 | 70/70 |
| Earlier 97 abstentions through the full lab | 633/633 | 97/97 |
| 54 additional controls | 469/469 | 47/54 |
| 12 new timing controls | 132/132 | 12/12 |
| Fresh 50 after secondary text correction | 199/199 | 50/50 |
| Four new secondary text controls | 31/31 | 4/4 |
| **Total per presentation** | **4,633/4,633** | **776/787** |

The 787 comparisons contain 784 distinct serials. Three archived controls repeat originals. The two 250 samples are disjoint. The maintainer reported that 188 of the later 250 overlap the separate historical collection, so the rest have not been treated as an identifiable blind holdout. The later mixed set progressed from 238 to 246 complete cards and from 1,205 to 1,214 matching digit fields, with no earlier matches lost.

The fresh 50 used five items in each of ten types and included three character classes. It drew 30 legitimate and 20 unlabeled listings. No unseen modded listings were available in those ten eligible groups. Locked forecasts matched 199/199 numeric fields and **49/50 complete cards**. One unresolved secondary amount informed the subsequent revision. The 50/50 score is a replay. The next four controls were predicted before capture.

All 4,678 labeled values matched, including 45 without digits. The digit metric covers headline, primary, tertiary and elemental fields. A full card also checks normalized names and text, skills, price and standalone firmware. Normalization accounts for whitespace, Unicode, approximation marks, alternate-fire labels and multiplication typography. As a separate check, 1,788 digit tokens in secondary descriptions and 259 in special text agreed in sequence. The 333 enhancement tokens agreed per card with one ordering difference. Repeated text tokens are excluded from the numeric denominator.

## Additional findings for implementation

| Area | Observation and boundary |
|---|---|
| Roil | The displayed DPS argument uses three times the switch-time scale in its cycle. Preserve 31.1875 internally when the heat display rounds to 32. Both disputed headlines corrected to 12,179 and 36,039. Eight variants separated reload, switch time and capacity. |
| Katagawa | Preserve duplicate embedded projectile definitions and bind the active and alternate elemental multipliers independently. Six new variants agreed. |
| Cryo | The two missing efficiencies resolved to 90% and 113% using shared elemental power and matching typed defaults for absent cells. A neutral rarity scale when composition is absent is still conditional. Six variants agreed. |
| Goalkeeper | The competing charge behavior was removed while the retained provider used a typed default of one. A negative additive scale of two in magnitude produces one third of a second. The headline resolved to 30,006. Eight variants agreed. |
| Stray and Mantra | Select the timing profile before applying scoped points and reload overrides. The two headlines changed from 5,979k to 5,997k and 6,982k to 6,983k. Eight variants agreed. |
| HOT MOD | The alternate projectile supplies the indexed damage argument. Repeating the same provider did not multiply the displayed amount. Four variants agreed. |
| Railgun | Resolve the competing alternate and licensed effect visibility before truncating rows. This recovered the displayed amount and all four rows on the disputed card. Four variants agreed. |
| Scrap Cannon | Use the indexed damage and projectile count, preserving the scoped positive additive scale. Four variants agreed. |
| Big Rocket | Two eligible providers pointed to the same indexed damage source. Resolving them independently while retaining both modifier sets gave 35,002 instead of an unknown value. Four new controls varied level, points and elemental context. All agreed. |
| Conditional reload | The separate 24 Multitaser controls do not support an unconditional 2.1-second override. Template binding, priority and inherited context remain important. |
| Cooldown | The earlier guarded estimate for investigation 113 is already upstream. Keep the distinction between the leading legendary multiplier and the displaced composition control. |

## Native evidence and remaining work

The [previous isolation work](research/preview/README.md) explains why an apparent 6/Shot result could follow an earlier preview. Separated repeats distinguished 2/Shot from 6/Shot. Revisits refreshed residency. Reusing one spacer did not evict a resident entry. In this follow-up each run used 12 distinct primers per direction. Equivalent reverse encodings preserved resolved identity, duplicate count, level and part order while avoiding exact-input memoization. The 408 new builds comprised 168 primers and 120 targets in two directions. **All 120 reverse widget digests matched.** A negative outer cache flag alone remains insufficient.

The wider private screens covered 8,652 and 8,760 encodings. The first found 139 applicable timing projections with 14 improvements and no lost matches, including 12 possible reuses in the total. The second found ten matching secondary lines including repeats. These are partial screens. An older archived JS runtime failed on one invisible input with an unresolved type. Keep that exclusion separate from successes.

Ten title differences remain across two name families. Six Mantra cards selected Sesquiquadrate instead of Sublunar. Four T.K.’s Wave cards omitted Eviscerating. One enhancement reversed Sure Shot and Tracker Antenna. No serial-specific replacements were used. Unknowns include hotfix identity, absent-composition initialization, competing manufacturers, scoped template inheritance and general modifier insertion order. The private 7,999-input upstream suite and production API were not exercised in this review.

## Reproducing the public checks

Use the commands in [ISOLATED_REVIEW.md](ISOLATED_REVIEW.md) with private inputs outside the checkout. The synthetic tests exercise the one-step binary32 distinction, repeated factors, guards and failure paths. The image checks in `qualify.py` compare original and partner output, Base64 equivalence, both PNG scales and both lossless WebP widths. The 15 existing cross-runtime calculation fixtures also passed in PHP and JS. The seven-category checks used Node 26 with loopback network permission and local PHP GD. Both browser tools were checked in headless Chrome by switching to the original watermark and back.

Local exports differed from the public input hashes. For these tests the checkout source was overlaid on a fresh copy of the existing local runtime. The public hash gates were left intact. Rebuild and requalify with the maintainer’s matching inputs before deployment. Keep the reviewer opt-in until that independent run is complete.

# Offline calculation review

These are source changes against cfc7bd59 for review. The public build inputs and source import manifest are unchanged. Testing used locally prepared inputs for Steam build 26007962. No game data or serial fixtures are included.

## What changed

- Shield capacity projects the level formula and multiplier stack with single-precision intermediate results. It visits the part effects before inherited composition effects and keeps each group's order. The result remains an estimate. This does not settle shield segment selection.
- A single winning firing mode can expose a scaled ammo cost when the default cost is implicit. The new path requires resolved multiplicative effects and an integral cost greater than one. It does not break ties. A general first-wins rule can lose a verified six-per-shot result.
- Heavy projectile accuracy uses the inventory stat profile for spread and impulse. Missing impulse and mode selection remain assumptions. The specialized Order projectile keeps its previous accuracy calculation.
- A limited tied heavy projectile preview supplies estimated elemental damage when the normal result is absent. This preview does not select an ammo cost. Large projected status values use abbreviated units in both evaluators.

## Regression checks

On 250 mixed cards, the ordered comparison against archived native widgets improved from 188 to 192 matches. Ignoring row order, it improved from 195 to 199. These comparisons normalize formatting and approximation markers. They do not establish exact rendering or arithmetic. Nine corrected property displays on eight cards removed eight groups of differences. No previously matching group was lost in this set.

Across an overlapping set of 598 distinct inputs, JavaScript and PHP made the same 129 normalized property changes. Of these, 117 moved to the observed value, ten still differed, and two moved away from an earlier shield observation. Two later controls with changed serial keys and separated calls favored the revised estimates. The cause of the earlier discrepancies is unresolved. Retain both observations when retesting. Always check alternate permutations and repeated values separately.

## Local replay

Build an empty runtime directory using the repository instructions. Run the codec tests, then run the following against your own fixtures outside this checkout.

```sh
node codec-test.cjs
node codec-test.cjs ../runtime
node calculation-test.cjs ../runtime ../private-cases.json
```

Set `PHP_BIN` if PHP is outside PATH. The fixture is a nonempty JSON array. Each object has a `serial` string and an `expected` object mapping property labels to exact display strings, including any approximation sign. Use JSON null for an expected absent row. Duplicate matches fail. This command checks evaluator properties, so also compare rendered rows and estimate markers. Include scaled and unscaled single modes, tied two- and six-per-shot controls, heavy profiles, specialized projectile controls and reordered shield stacks. Keep the previous runtime for rollback.

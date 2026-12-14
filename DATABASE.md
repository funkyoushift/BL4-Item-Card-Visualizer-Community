# Building snapshot v5

Use an authorized export of the matching game build. The reproducible boundary begins at decoded files. No package reader, encryption material or third-party NCS parser is included. The source digests identify the snapshot more precisely than a guessed game or hotfix number.

## Collect

Start with [FModel artwork lookup](FMODEL.md).

Run this in the checkout to enumerate the exact required paths and SHA-256 values.

    node -e "console.table(require('./baseline.json').inputs)"
    node -e "console.log(Object.keys(require('./art-index.json')).join('\n'))"

* Export Nexus-Data families as typed UTF-8 ncs.file.v1 JSON. Preserve __ncs_file, schema masks, namespaces, records[].entries[], owner keys, typed children, operation markers, reference identities and source ordering. Flattened wiki or editor lists cannot replace these files. Keep base 0, update 4 and extension 6 separate wherever listed. Inventory layer 4 is required. Preserve duplicate basenames from different export pipelines. The collector matches name and hash together.
* Inventory and Resident supply composition, inherited parts, scoped identifiers and manufacturer data. Attribute and gbx_ue_data_table supply expression and scaling inputs. inv_name_part and inv_name_strategy supply naming. UI stat, display, tooltip and Resident records supply text and localization. Progress graphs, Skill, skilltrees_data and firmware supply ranks, icons and effects. Include listed item pools. The progress-parser/output/json and naming-strategy-installed paths are input contracts, independent of which authorized tool created the files.
* Export Gear JSON object arrays with struct names, package, properties and defaults. From the checkout run the following command with a local Gear tree. Use a UTF-8 shell with byte-preserving redirection, for example PowerShell 7.4+. Confirm parseErrors is empty.

      node index-gear-defaults.cjs ../Gear > ../exports/fmodel-gear-struct-defaults.json

* Export PNG files under UIResources and DLC. art-index.json keys are lowercase paths relative to UIResources or Content for dlc/. Keep the two portrait inputs and oak_markup.css and firmware.css. Supply industry-bold.ttf, industry-demi.ttf, industry-medium.ttf and industry-mediumitalic.ttf under license. Open metrics.html locally in Chromium, select all three non-bold fonts and save font-advances.json to ../exports. It measures 106 glyphs and pair adjustments at 100 px. Alternate metrics require the same font hashes and layout review.
* Run python prepare.py ../inputs ../exports ../other-export-tree with a new destination. Drop the last argument if unnecessary. It copies matching files only and reports unmatched paths. For new metrics manually place the generated file under ../inputs/Bl4ItemCards/private/font-advances.json. If exports use different basenames, stage them by their exact target paths. JSON line endings can be normalized. Re-export or review any remaining mismatch. PNG encoding changes can change hashes even for equal pixels.

## Compile and verify

Run python build.py ../inputs ../runtime with a new destination. Runtime paths are relative to this directory. Check both integrity checks, byte sizes, ambiguous lookups and every table count against baseline.json. The compiler archives 35 sources with digests and verifies decompression. It indexes definitions, references, typed cells, localized values, scoped lookup, templates, implicit parts, UI data, formulas, defaults and skill nodes. The executable schema and indexes live in php-poc/compile.cjs, formula-index.cjs and ui-index.cjs. build.py creates art(name TEXT PRIMARY KEY, bytes BLOB NOT NULL), the grammar name map and .runtime/Content. resources.cjs reads trusted local renderer source to generate card-maps.json. Never run a modified compiler from an untrusted checkout.

Bl4ItemCards/private/v5/game-data.sqlite has user_version 5. art.sqlite holds 1,743 PNGs. The reference sizes are 107,298,816 and 56,139,776 bytes. Check logical rows and counts across SQLite versions. build.json records input digests, art, version and equal-rank competing names. Investigate collisions by kind, term and rank. A missing part may still reflect an unknown scope even with a valid database.

Migrate by rebuilding. For a new data version work in a separate local checkout. Review changed paths and layer precedence, replace only verified hashes in the local manifests, inspect schema changes, rebuild and inspect reported count differences before accepting new counts. Update art count with its manifest. If a source family changes, review the compiler filters and both resolvers. Keep local evidence, run the regression and swap whole runtimes with servers stopped. Do not combine old caches and new resources. Discard incomplete outputs. Never distribute the generated folders.

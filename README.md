# BL4 Item Card Visualizer Community

Community source release • R230 plus class skill ranks and Ruby’s Grasp and Funk’s calculation updates (PR #1 and #2)

Evaluate Borderlands 4 equipment serials offline. Get structured data from Node or PHP and render Native or Extended cards with the browser preview or PHP. Supports weapons, heavy ordnance, grenades, shields, repair kits, class mods and enhancements.

Supply your own authorized typed NCS exports, Gear structure defaults, UI artwork, CSS and licensed fonts. The game installation alone is insufficient. There is no bundled extractor, database, remote fallback or account requirement. See [FModel artwork lookup](FMODEL.md) for archive locations and known export differences. Read [AGENTS.md](AGENTS.md) and [DATABASE.md](DATABASE.md) first.

Use 64-bit Node 24, Python 3.11+ and PHP 8.4 with PDO SQLite, mbstring and GD including FreeType, PNG and lossless WebP. With a matching export tree including prepared defaults and metrics, run from this directory.

    node codec-test.cjs
    python prepare.py ../inputs ../exports
    python build.py ../inputs ../runtime
    python qualify.py ../runtime ../seven.json
    cd ../runtime
    node server.cjs

Open the printed loopback URL. For PHP start a separate terminal in the runtime and visit http://127.0.0.1:8787/ after running

    php -d memory_limit=128M -S 127.0.0.1:8787 router.php

[Developer API](API.md) · [Architecture](ARCHITECTURE.md) · [Wire protocol](WIRE.md) · [Qualification and limitations](QUALIFICATION.md) · [Publication review](PUBLICATION_AUDIT.md) · [File hashes](MANIFEST.sha256)

Credit to Nicnl for foundational [BL4 serialization research](https://github.com/Nicnl/borderlands4-serials) (AGPL-3.0). Original MATTMAB work only is offered under [MIT](LICENSE). See [notices](THIRD_PARTY_NOTICES.md) and [provenance](DATA_PROVENANCE.md) for exclusions and review limits. No rights to game assets, data or trademarks are granted. Unofficial project.

## Research for contributors

Start with the [grammar ingestion guide](research/grammar/README.md) or browse the [research index](research/README.md). Run `node research/grammar/check.cjs` with PHP CLI available. The checks use invented definitions and require no game files.

[PR #2 follow-up and preview isolation tests](research/preview/README.md) by MATTMAB, building on Funk's research.

[Mattmab and Funk calculation review](CARD_RESEARCH.md) covers tied damage and rate arithmetic, private replay coverage, remaining differences and the optional [image API watermark](API.md).

### Integration notes

Thanks to FunkYouSHiFT for contributions #1 through #6. PHP now scopes a read-only SQLite snapshot to each inspection, retaining caller-owned transactions. Queue writes remain separate. The [benchmark](research/php-preview/README.md) describes the earlier baseline. Both paths now use snapshots, so use the pre-integration revision to measure the original difference. [Preview diagnostics](research/preview/QUALIFICATION.md) and [runtime comparisons](research/batch/README.md) are offline only. No class-mod tie rule or desktop worker is enabled. See [image options](API.md) for optional FUNK branding.

[MSBT Windows worker replay and independent results](research/batch/msbt-replay/README.md)

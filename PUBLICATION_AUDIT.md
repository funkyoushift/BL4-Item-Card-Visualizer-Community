# Publication audit

The initial source snapshot was staged in a new repository with zero prior commits and zero remotes. The manifest covers all staged paths except itself. No private history was imported.

## Review boundaries

The inclusion set comprises the first-party evaluator and browser source, two local APIs, build and qualification tools, protocol candidates, isolated grammar projection, verification metadata, documentation and the access-denial rule. Directory names containing private describe server-side placement. Review the complete MANIFEST.sha256 before staging any subsequent additions.

Audit with python audit.py, git diff --cached --stat, git ls-files --others --ignored --exclude-standard, git remote and git rev-list --all --count. Inspect the staged code and any new history separately. The automated scan checks file types, a JSON allowlist, binary data, common credential and account patterns, external URLs, personal paths, serial fragments and exact staged bytes. It cannot certify the absence of sensitive or protected material.

## Exclusions

| Excluded material | Reason |
|---|---|
| Private Git history, remote settings, hosting paths, credentials, upload tools, local configuration, backups and caches | Operational privacy |
| Python converter, original JS and PHP codecs, upstream implementation, other SDKs and reference source | Uncertain redistribution or incompatible terms |
| Game binaries, decrypted archives, keys, proprietary extractors, raw definitions and generated databases | Operator-supplied inputs |
| Artwork, fonts, stylesheets, measurements, generated maps, branding images and screenshots | Third-party rights |
| Saves, profile and account records, native evidence, GZO fixtures, sample serials, research ledgers, SDK capture tools, investigation and rate databases | Personal data, research confidentiality or redistribution rights |
| Optional natural-drop profiles and unrelated experiments | Private evidence and unsupported distribution scope |
| Installed runtime dependencies and third-party binaries | Operator-managed dependencies |

## Scope of review

The maintainer accepted the codec review and authorized publishing this source distribution. The historical implementations remain excluded. See DATA_PROVENANCE.md for the development process and its limitations. The MIT grant covers original work only. Compatibility identifiers, UI selectors, hash inventories and optional branding names convey no rights in game data or marks.

FModel archive searches identified representative paths. No export payload is shipped. The entire extraction process has not been reproduced on an independent installation. Review FMODEL.md and QUALIFICATION.md before relying on a particular data version. The audit is technical screening and cannot certify legal compliance.

# MSBT Windows worker replay

FunkYouSHiFT supplied this optional harness for [PR #6](https://github.com/mattmab/BL4-Item-Card-Visualizer-Community/pull/6) and approved publication. MATTMAB independently tested it. The four supplied code and pin files are unchanged. The external portable and game retain their own terms.

## Verify the portable

On 64-bit Windows with Python 3.11 or newer, download [MSBT Portable 2.47.1 for Windows x64](https://downloads.funkyoushift.com/msbt-v2.47.1/MSBT-Portable-v2.47.1-win-x64.zip) and keep it zipped. The supplied revision is `7018cb6768767713028cc483f910748dfb13acc2`. The launcher checks ZIP SHA-256 `87d2fef6b9e74498f23bbdc9e17c618739158ddc03af919ff573acfb7aa3a3db` before extracting. Use a short, empty work directory outside the checkout for every invocation.

Run PowerShell from this directory. Set MSBT_ZIP to the archive path and MSBT_WORK to a private writable workspace on a drive supporting hard links.

~~~powershell
$zip = $env:MSBT_ZIP
$work = $env:MSBT_WORK
python -B replay.py --portable $zip --work (Join-Path $work verify) --verify-only
~~~

This check requires neither a game install nor private fixtures. It verifies the pinned runtime manifest, 741 engine files and six observer pins. The JSON files here are reference inventories. The launcher reads the actual runtime manifest and observer declarations from the pinned portable. Keep msbt_pool.py with all its packaged siblings.

## Replay with your own references

Full replay requires a local Steam BL4 build 26007962 installation and compatible reference data. Set BL4_ROOT to the game folder containing OakGame and MSBT_FIXTURES to your private fixture root. The original inputs, serials, game assets and expected outputs are excluded. The public repository alone cannot reproduce the private benchmark.

- For holdout, nested or third, provide batches/holdout.jsonl, batches/nested.jsonl or batches/third.jsonl. Each selected file needs 250 ordered JSON objects with serial and row fields. Preserve the original complete worker row and key order.
- For 10k, provide 10k/pool.json with 10,000 serial strings and 10k/expected.hashes with one zero-based index and full-row SHA-256 separated by whitespace per line. Hash compact UTF-8 JSON in original key order using replay.py's encode function.
- Even a limited run requires the full selected reference set.

~~~powershell
$base = @('--portable',$zip,'--game',$env:BL4_ROOT,'--pr6',$env:MSBT_FIXTURES)
python -B replay.py @base --work (Join-Path $work smoke) --batch holdout --limit 8
python -B replay.py @base --work (Join-Path $work nested) --batch nested --isolated
python -B replay.py @base --work (Join-Path $work bulk) --batch 10k --workers 4
~~~

The importer uses bundled Electron in Node mode, Python and PHP. Keep the game closed. Each of one to four workers uses its own SQLite database and processes groups of up to eight. The isolated flag enables MSBT_ISOLATE_SHIELDS. Full replay buffers rows in memory. Start small.

Keep the extracted application, imported profile, databases, rows.jsonl and report.json private. Rows contain artwork metadata rather than rendered PNGs. Exit 0 indicates success. Exit 2 can mean differences or invalid arguments. Check report.json and standard error. Never use this offline development tool as a public request handler.

[Independent qualification and operational limits](QUALIFICATION.md)

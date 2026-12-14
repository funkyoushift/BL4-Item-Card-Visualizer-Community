# FModel artwork lookup

Use By Path in Search For Packages after loading your authorized local game archives. Search by filename without extension. Select the appropriate mounted version and export into a separate local directory, preserving the OakGame/Content hierarchy. Some resources appear as raw PNG, CSS or TTF files. For Texture2D packages export the texture as PNG. A .uasset is not a PNG. Keep version alternatives separate.

    python fmodel.py > ../expected.csv
    python fmodel.py ../Exports > ../coverage.csv
    python prepare.py ../inputs ../Exports ../other-export-tree

The first command lists expected export paths. The second compares case-insensitive paths and SHA-256, returning nonzero on missing or different files. The last command collects by basename and hash, including reused files, into the runtime input layout. See [database instructions](DATABASE.md) for non-art inputs. Never commit exports.

## Search roots

Paths below are relative to OakGame/Content. The loaded FModel index confirmed representative filenames in these locations. The CSV expands those patterns to all required names. The index alone cannot verify a particular export's bytes.

| Archive folder | Expected files or example |
|---|---|
| uiresources/_shared/assets | add_icon.png and shared icons |
| uiresources/_shared/assets/ico_ui_art_item_card_type | ico_art_item_card_class_mod |
| uiresources/_shared/fonts | Industry Medium, MediumItalic, Demi and Bold TTF |
| uiresources/_shared/css | oak_markup.css |
| uiresources/components/firmware/css | firmware.css |
| uiresources/components/rarity_pips/assets | ui_art_asset/rarity_pip_01_common.png |
| uiresources/item_card/assets | Gadgets/grenade_stat_icons/primary/ui_art_gadget_grenade_primary_damage |
| DLC/Harmonica/uiresources/corpo_hacker_icons | Passives, markup_icons and portrait/player_class_loveless_tooltip |
| DLC/Cowbell/uiresources | skill_icons/passives, markup_icons and portrait_icons/player_class_robodealer |
| DLC/Cello/uiresources/pearl_elemental_icons | pearl_elemental_corrosive |
| DLC/Common/uiresources/dlc_rarity_pips/assets | ico_misc_pearl |
| DLC/Raid1/uiresources/firmware_icons/Assets | ico_firmware_skillcraft_big |

Harmonica passive and markup icons and Cowbell skill icons move into shorter runtime paths. Other DLC art retains its DLC prefix. FModel can list multiple CSS versions. Match the digest before choosing one.

The inspected partial export matched 78 inventory entries. The same 128×128 Cowbell portrait supplies two inputs and differed in decoded pixels from the qualified version. 1,672 entries were absent locally from this export tree. Other local resource trees supplied 1,654 additional matching artwork files. Across those trees 1,732 of 1,743 art hashes matched. These counts describe local exports, not missing archive content. The reference build used previously staged resources. If you cannot obtain the original portrait, review the local replacement visually, update both local hashes and requalify as a different snapshot.

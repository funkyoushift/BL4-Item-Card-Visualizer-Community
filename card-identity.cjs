const typeLabels = {
  weapon_ai_custombase: 'weapon_ai_custombase',
  weapon_sg: 'Shotgun',
  weapon_sm: 'Submachine Gun',
  weapon_ar: 'Assault Rifle',
  weapon_sr: 'Sniper Rifle',
  weapon_ps: 'Pistol',
  grenade_gadget: 'Grenade Ordnance',
  heavy_weapon_gadget: 'Heavy Gun Ordnance',
  energy_shield: 'Energy Shield',
  armor_shield: 'Armor Shield',
  classmod: 'Class Mod',
  repair_kit: 'Repkit',
  enhancement: 'Enhancement',
};

const manufacturerLabels = {
  atlas: 'Atlas', borg: 'Ripper', cov: 'CoV', daedalus: 'Daedalus',
  hyperion: 'Hyperion', jakobs: 'Jakobs', maliwan: 'Maliwan', order: 'Order',
  tediore: 'Tediore', torgue: 'Torgue', vladof: 'Vladof',
};

function cardIdentity(inventory, composition, selectedComposition, manufacturer, inheritedRarity) {
  const type = inventory.chain.map(entry => entry.definition.inv?.toLowerCase())
    .filter(key => Object.hasOwn(typeLabels, key)).at(-1);
  const manufacturerId = manufacturer?.match(/^manufacturer'([^']+)'$/i)?.[1].toLowerCase();
  const rarityRef = [selectedComposition, ...composition.chain.map(entry => entry.definition)]
    .find(definition => definition?.rarity)?.rarity;
  const rarity = rarityRef?.match(/^rarity'\d+_([^']+)'$/i)?.[1] || inheritedRarity;
  return {
    type: type || null,
    typeLabel: typeLabels[type] || null,
    manufacturer: manufacturerLabels[manufacturerId] || null,
    rarity: rarity ? rarity[0].toUpperCase() + rarity.slice(1).toLowerCase() : null,
  };
}

module.exports = { cardIdentity };

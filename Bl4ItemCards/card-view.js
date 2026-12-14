(function (scope) {
  const symbiosisGlyph = 'corpo_hacker_icons/markup_icons/ico_corpo_symbiosis.png';
  function plainText(text) {
    return text.replace(/\[newline\]/gi, '\n').replace(/\[\/?[a-z_0-9]+\]/gi, '');
  }

  function readableRef(value) {
    return String(value || 'Unknown').replace(/^[^']+'([^']+)'$/, '$1').replaceAll('_', ' ');
  }

  // Six-digit DPS labels truncate in the native headline. Other
  // magnitudes and capacity labels have separate formatting evidence.
  // Display only. Unit transitions follow the provisional magazine bands.
  function compactCardNumber(text) {
    if (text?.startsWith('≈')) return '≈' + compactCardNumber(text.slice(1));
    const m = /^([0-9,]+)( [×x] [0-9,]+)?$/.exec(text);
    if (!m) return text;
    const n = Number(m[1].replaceAll(',', ''));
    if (n < 100000 || n >= 1e12) return text;
    const million = n >= 10000000;
    return number.format(Math.floor(n / (million ? 1000000 : 1000))) +
      (million ? 'M' : 'k') + (m[2] || '');
  }

  function compactDps(value) {
    // Ordinary headline only. Native observations support rounding in these bands.
    if (value >= 1000000 && value < 1000000000) {
      const millions = value >= 10000000;
      return number.format(Math.round(value / (millions ? 1000000 : 1000))) + (millions ? 'M' : 'k');
    }
    return Number.isFinite(value) && value >= 100000 && value < 1000000
      ? Math.trunc(value / 1000) + 'k' : null;
  }

  function compactMagazine(value) {
    // Capture evidence brackets these thresholds; the exact native cutoffs are unknown.
    if (value >= 10_000_000) return number.format(Math.round(value / 1_000_000)) + 'M';
    if (value >= 100_000) return number.format(Math.round(value / 1_000)) + 'k';
    return null;
  }

  // Capacity captures show whole thousands at six digits. The cutoff
  // between 81,036 and 124,762 is provisional. Keep raw values in the model.
  function compactCapacity(value) {
    return Number.isFinite(value) && value >= 100_000 && value < 1_000_000
      ? number.format(Math.round(value / 1000)) + 'k' : null;
  }

  const number = new Intl.NumberFormat('en-US', { maximumSignificantDigits: 8 });
  const signed = new Intl.NumberFormat('en-US', { maximumSignificantDigits: 8, signDisplay: 'exceptZero' });
  const attributeLabels = {
    weapon_damage: 'Damage', weapon_fire_rate: 'Fire rate', weapon_reload_time: 'Reload time',
    weapon_magazine_size: 'Magazine capacity', weapon_ammo_per_shot: 'Ammo per shot',
  };

  function modifierRow(input) {
    const address = input.proposed;
    const label = readableRef(input.attribute);
    const evidence = input.operationEvidence;
    const value = evidence?.value ?? input.cookedValue ?? input.baseFormula?.candidate;
    const mode = { 1: 'Primary', 2: 'Alternate', 3: 'Primary and alternate' }[input.useModeMask];
    const operation = evidence?.operation || {
      OverrideBaseValue: 'Base value', ScaleMultiply: 'Multiplier',
      PreAdd: 'Add before scaling', PostAdd: 'Add after scaling',
    }[input.operation] || input.operation || 'Implicit operation';
    const resolved = Number.isFinite(value) || evidence?.operation === 'Paired augment';
    let text = input.sourceAttribute ? 'From ' + readableRef(input.sourceAttribute) : 'Unresolved';
    if (resolved) {
      if (evidence?.operation === 'Paired augment') text = 'Counted once';
      else if (evidence) text = signed.format(value * 100) + '%';
      else if (input.operation === 'ScaleMultiply') text = '×' + number.format(value);
      else if (input.operation === 'PreAdd' || input.operation === 'PostAdd') text = signed.format(value);
      else text = number.format(value);
    }
    return {
      label: attributeLabels[label.toLowerCase().replaceAll(' ', '_')] || label,
      text,
      context: [operation, mode, !evidence && input.cookedValue == null && resolved ? 'Formula candidate' : '']
        .filter(Boolean).join(' · '),
      detail: [address && [address.datatable, address.rowname, address.columnname].filter(Boolean).join(' / '),
        !resolved && input.tableCell && 'Table cell ' + input.tableCell, evidence?.detail,
        ...input.reasons.filter(reason => !evidence || reason !== 'Default operation requires runtime verification')]
        .filter(Boolean).join('\n'),
    };
  }

  function partKind(key) {
    const match = key.match(/(?:^|[_.:/-])(body|barrel|magazine|mag|grip|stock|sight|scope|foregrip|element|receiver|accessory|firmware|material)(?=$|[_.:/\d-])/i);
    const name = match?.[1].toLowerCase();
    if (!name) return '';
    return name === 'mag' ? 'Magazine' : name[0].toUpperCase() + name.slice(1);
  }

  function partBreakdown(item) {
    const modifiers = new Map(), aspects = new Map(), descriptions = new Map();
    function append(index, key, value) {
      const rows = index.get(key) || [];
      rows.push(value);
      index.set(key, rows);
    }
    for (const input of item.modifierInputs) append(modifiers, input.origin ?? input.part, input);
    for (const aspect of item.aspects) append(aspects, aspect.origin ?? aspect.part, aspect);
    for (const stat of item.presentation.stats) {
      const text = stat.display || stat.cookedText || stat.template;
      if (!text) continue;
      for (const part of stat.sourceParts || []) append(descriptions, part, {
        text: plainText(text), state: stat.note || (stat.visibility === 'hidden' ? 'Hidden by condition' :
          stat.visibility === 'unresolved' ? 'Visibility unresolved' :
            !stat.display && !stat.cookedText ? 'Contains unresolved values' : ''),
      });
    }
    const occurrences = new Map();
    return [...item.parts, ...(item.inherited || [])].map(part => {
      const candidate = part.candidates.length === 1 ? part.candidates[0] : null;
      if (!candidate) return { label: part.block, detail: part.candidates.length ?
        'Ambiguous: ' + part.candidates.map(row => row.key).join(', ') : 'Unresolved part', rows: [] };
      const { key } = candidate;
      const prior = occurrences.get(key) || 0;
      occurrences.set(key, prior + 1);
      const origin = part.origin ?? key;
      const rows = (modifiers.get(origin) || []).map(modifierRow);
      for (const { value, unresolved } of aspects.get(origin) || []) {
        for (const point of value.statmodifiers || []) {
          rows.push({ label: readableRef(point.stattagname) + ' stat points',
            text: point.modifiervalue?.constant ?? 'Contextual value',
            detail: point.modifiervalue?.datatablevalue?.datatable });
        }
        if (value.behavior?.structtype) {
          rows.push({ label: 'Behavior', text: readableRef(value.behavior.structtype).split('.').at(-1),
            detail: value.usemodetag });
        }
        for (const reason of unresolved) rows.push({ label: 'Aspect inheritance', text: reason });
      }
      for (const description of descriptions.get(key) || []) {
        rows.push({ label: 'Description', text: description.text, detail: description.state });
      }
      return { label: key, kind: part.kind || partKind(key), detail: part.kind ? [part.kind, candidate.layer != null && 'NCS layer ' + candidate.layer].filter(Boolean).join(' · ') : `Serial block ${part.block} · NCS layer ${candidate.layer}`,
        rows: prior && part.origin == null ? [] : rows, repeated: prior > 0 };
    });
  }

  function isCardEffect(item, row) {
    const group = row.group?.toLowerCase();
    return row.visibility !== 'hidden' &&
      (group === "ui_stat_group'secondary'" ||
        item.identity?.type === 'enhancement' && group === "ui_stat_group'primary'" ||
        item.identity?.type === 'classmod' && group === "ui_stat_group'text'") &&
      Boolean(row.display || row.cookedText || row.template);
  }

  function model(item, { includeParts = true } = {}) {
    const resolvedName = item.properties.find(field => field.label === 'Name' &&
      field.display && field.display !== 'Unresolved')?.display;
    const titles = [...new Set((item.presentation.titles || []).map(entry => entry.text).filter(Boolean))];
    const partialTitle = item.presentation.partialTitle || (titles.length === 1 ? titles[0] : null);
    let title = resolvedName || partialTitle || item.identity?.typeLabel || 'Unknown item';
    // Keep long repeated estimates available verbatim in the inspector.
    if (resolvedName && [...title.replace(/^≈/, '')].length>512 &&
        item.properties.some(p=>p.label==='Name' && p.resolution==='estimated')) {
      title=title.replace(/^≈/,'').replace(/(\S+)(?: \1(?= |$)){2,}/gu,
        (run,word)=>word+' ×'+run.split(' ').length);
      title='≈'+title;
    }
    const nameNote = item.properties.some(p => p.label === 'Name' && p.resolution === 'estimated') ?
      'Estimated name' : resolvedName ? '' : partialTitle ? 'Full name unresolved' : 'Item name unresolved';
    const level = item.level ?? `Unresolved for header kind ${item.headerKind}`;
    const visible = item.presentation.stats.filter(row => isCardEffect(item, row));
    // Observed licensed ammo switcher / charge magazine ties. Exchange only
    // these positions without moving unrelated rows or changing visibility.
    const magazine = visible.findIndex(row => /^ui_stat'uistat_lp_bor_mag'$/i.test(row.ref));
    // A manufacturer row beyond the native display window does not
    // participate in the switcher tie. Retain every row for rendering.
    const secondaryCount = visible.filter(r => /^ui_stat_group'secondary'$/i.test(r.group)).length;
    if (magazine >= 0 && (secondaryCount > 4 || !visible.some(row => row.group === visible[magazine].group &&
        row.priority > visible[magazine].priority && !row.sourceParts?.length))) {
      const mag = visible[magazine];
      const switcher = visible.findIndex(row => (/^ui_stat'uistat_lp_dad_(ps|sg)'$/i.test(row.ref) || (secondaryCount===3 && /^ui_stat'uistat_lp_dad_smg'$/i.test(row.ref))) &&
        row.group === mag.group && row.priority === mag.priority && row.slotOrder === mag.slotOrder);
      if (switcher > magazine) [visible[magazine], visible[switcher]] = [visible[switcher], mag];
    }
    // Native tied licensed rows put sticky, then its adjacent Atlas dart
    // (when present), ahead of the shield. Preserve other ties and duplicates.
    const sticky = visible.findIndex(row => /^ui_stat'uistat_lp_tor_sticky'$/i.test(row.ref));
    if (sticky > 0 && /^ui_stat'uistat_lp_hyp_shield_/i.test(visible[sticky - 1].ref)) {
      const shield = visible[sticky - 1];
      const tied = row => row && row.priority === shield.priority &&
        row.group === shield.group && row.slotOrder === shield.slotOrder;
      const dart = visible[sticky + 1];
      const count = tied(dart) && /^ui_stat'uistat_lp_atlas_dart_desc'$/i.test(dart.ref) ? 2 : 1;
      if (tied(visible[sticky])) {
        visible.splice(sticky - 1, 1);
        visible.splice(sticky - 1 + count, 0, shield);
      }
    }
    // Two tied augments display in reverse encounter order, even when the
    // secondary repair-kit part occurs first. Preserve larger selections.
    const pairRef = item.identity?.type === 'repair_kit' ? /^ui_stat'uistat_repkit_aug_/i :
      item.identity?.type === 'heavy_weapon_gadget' ? /^ui_stat'uistat_hw_\w+_barrel_/i : null;
    if (pairRef) {
      const pair = visible.filter(row => pairRef.test(row.ref));
      const isolated = item.identity.type !== 'repair_kit' ||
        visible.filter(row => row.group === pair[0]?.group).length === 2;
      if (isolated && pair.length === 2 && pair.every(row => row.sourceParts?.length === 1) &&
          pair[0].priority === pair[1].priority && pair[0].group === pair[1].group &&
          pair[0].slotOrder === pair[1].slotOrder) {
        const [a, b] = pair.map(row => visible.indexOf(row));
        [visible[a], visible[b]] = [pair[1], pair[0]];
      }
    }
    // Native small-array selection moves the first maximum to the tail on
    // each pass. A stable priority sort alone loses the resulting tie order.
    const bonuses = visible.filter(row => /^ui_stat'uistat_classmod_stat_/i.test(row.ref));
    if (item.identity?.type === 'classmod' && bonuses.length > 1 && bonuses.length <= 8 &&
        bonuses.every(row => row.group === bonuses[0].group && Number.isFinite(row.priority))) {
      const positions = bonuses.map(row => visible.indexOf(row));
      for (let end = bonuses.length - 1; end > 0; end--) {
        let max = 0;
        for (let i = 1; i <= end; i++) {
          if (bonuses[i].priority > bonuses[max].priority) max = i;
        }
        [bonuses[max], bonuses[end]] = [bonuses[end], bonuses[max]];
      }
      positions.forEach((position, i) => { visible[position] = bonuses[i]; });
    }
    // Tied Torgue magazine, underbarrel and licensed barrel rows in
    // single-source groups. Manufacturer rows can change the native tie order.
    const tieSlots = new Map();
    const secondary = visible.filter(r => /^ui_stat_group'secondary'$/i.test(r.group));
    const tiedRows = secondary.filter(r => r.priority === 0);
    // For an isolated two-row magazine/underbarrel tie the native
    // pair is reversed. A third secondary row changes the ordering.
    if (secondary.length === 2 && tiedRows.length === 2 &&
        tiedRows[0].slotOrder === -2 && tiedRows[1].slotOrder === -1 &&
        tiedRows.every(r => r.sourceParts?.length === 1) &&
        /^part_underbarrel_/i.test(tiedRows[1].sourceParts[0])) {
      tieSlots.set(tiedRows[1], -3);
    }
    if (tiedRows.length === 2 && tiedRows.every(r => r.sourceParts?.length === 1 && r.slotOrder === 0)) {
      const under = tiedRows.find(r => /^part_underbarrel_/i.test(r.sourceParts[0]));
      const barrel = tiedRows.find(r => /^part_barrel_licensed_/i.test(r.sourceParts[0]));
      if (under && barrel) tieSlots.set(under,-1);
    }
    if (tiedRows.length === 3 && secondary.every(r => r.priority <= 0) &&
        tiedRows.every(r => r.sourceParts?.length === 1)) {
      const slots = [/^part_mag_torgue_(normal|sticky)(?:_|$)/i, /^part_underbarrel_/i, /^part_barrel_licensed_/i]
        .map(pattern => tiedRows.find(r => pattern.test(r.sourceParts[0])));
      if (slots.every(Boolean)) {
        // When two higher-priority effects consume the first two slots,
        // the underbarrel leads the remaining magazine pair.
        if (secondary.length === 5 && secondary.filter(r => r.priority < 0).length === 2)
          [slots[0],slots[1]] = [slots[1],slots[0]];
        slots.forEach((row,i) => tieSlots.set(row,i-2));
      }
    }
    // Native observations with three pairs of priorities retain the
    // leading pair in source order and reverse the next tied pair.
    // Leave the two additional descriptions in their existing order.
    const sourceRanks = new Map();
    // AI items with a repeated legendary source after a tied pearl group
    // surface the tail first. Keep every source for the extended card.
    if (item.identity?.type === 'weapon_ai_custombase') {
      const tied = secondary.filter(row => row.priority === -1);
      const tail = tied.at(-1);
      // The native four-slot selection rotates an all-pearl tie.
      if (tied.length > 4 && tied.every(r => /^ui_stat'uistat_pearl_/i.test(r.ref)))
        tied.forEach((row,i) => sourceRanks.set(row,i === 0 ? 3 : i < 4 ? i-1 : i));
      if (tied.length > 4 && tail?.sourceParts?.length === 1 &&
          (item.parts || []).filter(p => p.candidates?.length === 1 &&
            p.candidates[0].key.toLowerCase() === tail.sourceParts[0].toLowerCase()).length > 1 &&
          !/^ui_stat'uistat_pearl_/i.test(tail.ref) &&
          tied.slice(-4,-1).every(row => /^ui_stat'uistat_pearl_/i.test(row.ref)))
        tied.forEach((row,index) => sourceRanks.set(row,-index));
    }
    if (item.identity?.type?.startsWith('weapon_') &&
        secondary.every(r => r.sourceParts?.length === 1)) {
      const [a,b,c,d,e,f] = secondary;
      if (secondary.length === 6 && a.priority === f.priority &&
          b.priority === c.priority && d.priority === e.priority &&
          a.priority < b.priority && b.priority < d.priority) {
        [a,f,c,b].forEach((r,i) => sourceRanks.set(r,i));
      }
      // Scope to a normal-priority middle row. Switcher ties already moved above.
      if (secondary.length === 3 && b.priority === 0 && a.priority < b.priority &&
          (c.priority === a.priority || c.priority === b.priority)) {
        sourceRanks.set(c,-1);
        sourceRanks.set(c.priority === a.priority ? a : b,0);
      }
    }
    // Charge manufacturer descriptions preserve encounter order among
    // normal-priority parts in short groups. Switchers have separate ties.
    const chargeTail = secondary.at(-1);
    if (secondary.length <= 4 && tiedRows.length > 1 &&
        chargeTail?.priority === 10 && /^ui_stat'uistat_manu_(ord|bor_mag)'$/i.test(chargeTail.ref) &&
        tiedRows.every(r => r.sourceParts?.length === 1)) {
      tiedRows.forEach((row,index) => sourceRanks.set(row,index));
    }
    // Tediore alternatives share a source and priority. A selected second
    // variant precedes a tied source in the observed four-variant groups.
    if (tiedRows.length === 2 && tiedRows.every(r => r.sourceParts?.length === 1)) {
      const selected = tiedRows.find(r => /^ui_stat'uistat_manu_ted_/i.test(r.ref));
      if (selected) {
        const variants = item.presentation.stats.filter(r => r.group === selected.group &&
          r.priority === selected.priority && r.sourceParts?.length === 1 &&
          r.sourceParts[0] === selected.sourceParts[0] && /^ui_stat'uistat_manu_ted_/i.test(r.ref));
        if (variants.length === 4 && variants[1] === selected &&
            variants.every(r => r.visibility === (r === selected ? 'visible' : 'hidden'))) {
          sourceRanks.set(selected,-1);
        }
      }
    }
    if (item.identity?.type === 'enhancement') {
      const cores = visible.filter(r => /^ui_stat'uistat_enh_core_/i.test(r.ref));
      if (cores.length >= 2 && cores.every(r => r.sourceParts?.length === 1 &&
          r.group === cores[0].group && r.priority === cores[0].priority && r.slotOrder === cores[0].slotOrder) &&
          !(cores.length === 2 && /_trackerantenna'$/i.test(cores[0].ref) && /_sureshot'$/i.test(cores[1].ref)))
      {
        if (cores.length <= 8) cores.forEach((r,i) => sourceRanks.set(r,i || cores.length));
        else if (cores.length > 16) {
          const mid = Math.floor(cores.length / 2);
          cores.forEach((r,i) => sourceRanks.set(r,i === 0 ? mid : i === mid ? 0 : i));
        }
      }
    }
    // Native small groups move the first maximum to the end before truncation.
    const original = item.presentation.stats.filter(row => secondary.includes(row));
    // Partition in encounter order. Equal rows between the scans stay in place.
    const group=item.presentation.stats.filter(s=>s.group?.toLowerCase()==="ui_stat_group'secondary'");
    const clean=group.length===original.length && original.every(s=>s.visibility==='visible');
    const pr=original.map(s=>s.priority), count=x=>pr.filter(p=>p===x).length;
    const pearls=original.filter(s=>/^ui_stat'uistat_pearl_/i.test(s.ref)).length;
    const family=item.identity?.type;
    // The suppressed manufacturer participates in the pivot but consumes no slot.
    const elementBeforePower=()=>{
      for(const part of item.parts||[]){
        const key=part.candidates?.length===1?part.candidates[0].key:'';
        if(/elemental_power/i.test(key))return false;
        if(/^part_(fire|shock|radiation|cryo|corrosive|normal)$/i.test(key))return true;
      }
      return false;
    };
    const latentManufacturer=family==='grenade_gadget' && group.length===original.length+1 &&
      group.length<=128 && original.length>17 && group[0].visibility==='hidden' &&
      /^ui_stat'uistat_grenade_manu_/i.test(group[0].ref) && group[0].priority===0.4 &&
      pearls===6 && elementBeforePower() && group.slice(-6).every(s=>s.priority===-1 && /^ui_stat'uistat_pearl_/i.test(s.ref));
    const extra=latentManufacturer || original.length<=128 && (family==='energy_shield' ||
      (clean && family?.startsWith('weapon_') && pr[0]===-1 &&
        ((count(-1)>=0.75*pr.length && count(10)>=2) || (count(-1)===2 && count(0.1)>0 && count(0.4)>0))) ||
      (family==='repair_kit' && Math.min(...pr)===-1 && (clean||pr.at(-1)===0)) ||
      (clean && family==='classmod' && (count(-1000)>=6 || (count(-1000)===5 && original.length>16)) && Math.max(...pr)<=10 && pr[0]!==-1000) ||
      (clean && pearls===6 && (family==='grenade_gadget' || (family?.startsWith('weapon_') && count(-1)>=8 && pr.filter(v=>v>=10).length>=2))));
    if (original.length>8 && original.length<=128 &&
        (extra || ['enhancement','heavy_weapon_gadget'].includes(item.identity?.type) ||
         (item.identity?.type==='classmod' && original.filter(row=>row.priority===-1000).length<=4) ||
         (['energy_shield','armor_shield'].includes(item.identity?.type) && original.length<=17) ||
         
         (item.identity?.type==='grenade_gadget' && original.length<=17)) &&
        original.every(row=>Number.isFinite(row.priority))) {
      const split=clean && family==='classmod' && pr[0]===1 && pr.at(-1)===-1000 && count(-1000)>=5 &&
        pr.every(v=>[1,2,-1000].includes(v)) && pr.filter((v,i)=>v===-1000 && pr[i-1]!==-1000).length===2;
      const stable=clean && family==='grenade_gadget' && pearls===6 && Math.min(...pr)>=-1 &&
        count(0.3)>=pearls && pr.slice(-6).every(v=>v===-1);
      const sortGroup = rows => {
        if(stable && rows.length<=8)return rows.sort((a,b)=>a.priority-b.priority);
        if (rows.length<=8) {
          for (let j=rows.length-1;j>0;j--) {
            let k=0;
            for(let i=1;i<=j;i++) if(rows[i].priority>rows[k].priority) k=i;
            [rows[j],rows[k]]=[rows[k],rows[j]];
          }
          return rows;
        }
        const mid=Math.floor(rows.length/2);
        [rows[0],rows[mid]]=[rows[mid],rows[0]];
        let l=1,h=rows.length-1;
        while(l<=h){
          while(l<rows.length && rows[l].priority<=rows[0].priority) l++;
          while((split?h>=l:h>0) && rows[h].priority>=rows[0].priority) h--;
          if(l<h) [rows[l],rows[h]]=[rows[h],rows[l]];
        }
        [rows[0],rows[h]]=[rows[h],rows[0]];
        return [...sortGroup(rows.slice(0,h)),...rows.slice(h,l),...sortGroup(rows.slice(l))];
      };
      sortGroup(latentManufacturer ? group : original).filter(row=>row.visibility!=='hidden').forEach((row,i)=>sourceRanks.set(row,i));
    }
    const topCount = original.filter(row=>row.priority===-1).length;
    const limitedGroup = original.every(row=>row.priority>=-1 && row.priority<=1);
    const smallWeapon = (clean && ((original.length>=7 && topCount===3) || count(0.4)>=3)) || limitedGroup && ((original.length===5 && topCount>0 && topCount<=2 || original.length===5 && topCount===3 && count(1)===1 && count(0)===1 && group.length>original.length) ||
      (original.length===6 && topCount===4 && original.some(row=>row.priority===1) && original.some(row=>row.priority===0)));
    if ((original.length >= 5 || (clean && family==="heavy_weapon_gadget" && original.length===4 && count(0.4)===3)) && original.length <= 8 && item.identity?.type &&
        (!item.identity.type.startsWith('weapon_') || smallWeapon) && original.every(row => Number.isFinite(row.priority)) &&
        !original.some(row => /^ui_stat'uistat_classmod_stat_/i.test(row.ref) && item.identity.type.endsWith('_shield'))) {
      for (let j=original.length-1;j>0;j--) {
        let k=0;
        for (let i=1;i<=j;i++) if (original[i].priority>original[k].priority) k=i;
        [original[j],original[k]]=[original[k],original[j]];
      }
      original.forEach((row,i)=>sourceRanks.set(row,i));
    }
    const counts = new Map(), ids = new Map(), ambiguous = new Set();
    for (const p of item.parts || []) {
      for (const c of p.candidates || []) {
        const k = c.key.toLowerCase(), id = p.scope + ':' + String(p.block).split(':').at(-1);
        if (p.candidates.length !== 1 || (ids.has(k) && ids.get(k) !== id)) ambiguous.add(k);
        ids.set(k,id);
        counts.set(k,(counts.get(k) || 0) + 1);
      }
    }
    let explained = false;
    const effects = visible.sort((a, b) => Number(a.group?.toLowerCase() === "ui_stat_group'text'") -
        Number(b.group?.toLowerCase() === "ui_stat_group'text'") ||
        (a.priority || 0) - (b.priority || 0) ||
        ((sourceRanks.get(a) ?? 0) - (sourceRanks.get(b) ?? 0)) ||
        Number(!/^ui_stat'uistat_pearl_/i.test(a.ref)) - Number(!/^ui_stat'uistat_pearl_/i.test(b.ref)) ||
        (tieSlots.get(a) ?? a.slotOrder ?? 0) - (tieSlots.get(b) ?? b.slotOrder ?? 0))
      .map(row => {
        let richText = row.display || row.cookedText ||
          (row.partialText || row.template)
            .replace(/(?:\{[^{}]+\}|\$VALUE\$)(s\b|%|cm\b)/g, '?$1')
            .replace(/\{[^{}]+\}|\$VALUE\$/g, 'Unknown')
            .replace(/UnknownxUnknown/g, 'Unknown × Unknown');
        const copies = [...new Set((row.sourceParts || []).map(k => k.toLowerCase()))]
          .filter(k => !ambiguous.has(k) && counts.get(k) > 1).map(k => '×' + counts.get(k));
        const explain = copies.length && !explained;
        if (copies.length) {
          richText += '  ' + (copies.length > 1 && new Set(copies).size === 1
            ? copies[0] + ' each (' + copies.length + ' parts)' : copies.join(' / '));
          explained = true;
        }
        return {
        ref: row.ref,
        group: row.group,
        icon: row.icon,
        textState: row.textState,
        resolved: row.visibility === 'visible' && Boolean(row.display || row.cookedText),
        text: plainText(richText).replace(/\s+/g, ' ').trim(),
        richText,
        missingArguments: Object.entries(row.arguments || {}).filter(([,arg])=>arg.reason)
          .map(([key,arg]) => ({key, attribute:arg.attribute, reason:arg.reason})),
        note: [row.visibility === 'unresolved' ? 'Visibility unresolved.' : '',
          !row.display && !row.cookedText ? 'Effect contains unresolved values.' : '',
          explain ? '× counts stacked copies per part. Bonuses may not stack.' : ''].filter(Boolean).join(' '),
        };
      });
    const hiddenEffects = item.presentation.stats.filter(row =>
      row.group?.toLowerCase() === "ui_stat_group'secondary'" &&
      row.visibility === 'hidden' && row.decision?.rule === 'explicit-exclusion' &&
      row.decision.sources.some(s => s.applied) && (row.display || row.cookedText))
      .map(row => ({ref:row.ref, icon:row.icon, decision:row.decision, sourceParts:row.sourceParts,
        arguments:row.arguments, richText:row.display || row.cookedText,
        text:plainText(row.display || row.cookedText), note:"BL4 intentionally hides this stat. The effect is likely disabled for this build, but gameplay is unverified."}));
    const resolvedEffects = new Set(effects.filter(effect => effect.resolved).map(effect => effect.ref.toLowerCase()));
    const passiveEffects = (item.classModPassives?.bonuses || []).filter(b=>!b.emptyCoordinate).map(bonus => {
      const name = bonus.presentation?.name || 'Unresolved skill';
      const cap = bonus.maxRank ?? bonus.skillNode?.maxProgressPoints;
      const rank = (bonus.points >= 0 ? '+' : '') + bonus.points + (Number.isSafeInteger(cap) && cap > 0 ? '/' + cap : '');
      const label = rank + ' ' + name;
      const asset = bonus.presentation?.icon;
      const sharedIcon = asset?.match(/\/Game\/uiresources\/(_shared\/assets\/[\w/-]+)\./i)?.[1];
      const corpoIcon = asset?.match(/\/Game\/DLC\/Harmonica\/uiresources\/corpo_hacker_icons\/passives\/(loveless_passive_[a-z]+_\d+)\./i)?.[1];
      const cashIcon = asset?.match(/\/Game\/DLC\/Cowbell\/uiresources\/(skill_icons\/passives\/c4sh_passive_[a-z]+_\d+)\./i)?.[1];
      const icon = sharedIcon || cashIcon || (corpoIcon ? 'corpo_hacker_icons/passives/' + corpoIcon : null);
      return { ref: null, passiveKey: bonus.key, group: "ui_stat_group'Primary'",
        points: bonus.points, rank, resolved: Boolean(bonus.presentation?.name), text: label,
        richText: label, icon: icon ? icon.toLowerCase() + '.png' : null,
        note: bonus.presentation?.name ? '' : 'Skill name is unavailable.' };
    });
    effects.unshift(...passiveEffects);
    const summaryEffects = {
      Amp: "ui_stat'uistat_shieldaug_eng_amp'",
      Siphon: "ui_stat'uistat_shieldaug_eng_siphon'",
      'Overshield booster chance': "ui_stat'uistat_watts4dinner_desc'",
      'Shock damage bonus': "ui_stat'uistat_watts4dinner_desc'",
      'Damage taken increase': "ui_stat'uistat_grenade_payload_damage_amp'",
      'Damage amp duration': "ui_stat'uistat_grenade_payload_damage_amp'",
    };
    const fields = item.properties.filter(field => !['Name', 'Red text', 'Value', 'Price'].includes(field.label));
    const redText = item.properties.find(field => field.label === 'Red text');
    const typeLines = item.presentation.stats.filter(row =>
      row.visibility === 'visible' && row.group?.toLowerCase() === "ui_stat_group'typeline'");
    const classLine = item.identity?.type === 'classmod' && typeLines.length === 1 ? typeLines[0] : null;
    // The native mixed-item header takes the first visible type line.
    const importedType = ['armor_shield','energy_shield','enhancement'].includes(item.identity?.type) &&
      /^ui_stat'uistat_grenade_typeline_/i.test(typeLines[0]?.ref || '');
    const headerLine = importedType || (item.identity?.type?.startsWith('weapon_') && typeLines.length > 1) ? typeLines[0] : classLine;
    const typeIcons = [...new Set(typeLines.filter(row => row.icon &&
      (row === classLine || row.icon.startsWith('_shared/assets/ico_ui_art_item_card_type/'))).map(row => row.icon))];
    const projected = fields.find(p => p.label === 'Rarity' && p.resolution === 'estimated');
    const identity = headerLine?.display ? { ...item.identity, typeLabel:headerLine.display } : item.identity;
    return {
      title, nameNote, level, effects, hiddenEffects,
      parts: includeParts ? partBreakdown(item) : [], identity:
        projected ? { ...identity, rarity:projected.estimate, typeLabel:projected.display+' · '+identity.typeLabel } : identity,
      typeIcon: typeIcons.length === 1 ? typeIcons[0] : null,
      firmware: item.presentation.firmware?.length === 1 ? item.presentation.firmware[0] : (() => {
        const choice = item.properties.find(p => p.label === 'Firmware' && p.resolution === 'estimated');
        const row = choice && item.presentation.firmware?.find(f => f.ref === choice.source);
        return row ? { ...row, name:choice.display } : null;
      })(),
      subtitle: [item.identity?.rarity, item.identity?.typeLabel, item.identity?.manufacturer].filter(Boolean).join(' · '),
      fields,
      unresolvedFields: [
        ...(!resolvedName ? [{ label: 'Name', reasons: [nameNote] }] : []),
        ...effects.filter(e => e.missingArguments?.length).map(e => ({
          label: e.text.split(' - ')[0],
          reasons: e.missingArguments.map(a=>a.key + ' — ' + a.reason),
        })),
        ...[...fields, ...(redText ? [redText] : [])]
          .filter(field => field.display === 'Unresolved' || (field.status === 'unresolved' && field.resolution !== 'estimated'))
          .map(field => ({ label: field.label, reasons: field.unresolved || [] })),
      ],
      cardFields: fields.filter(field => !resolvedEffects.has(summaryEffects[field.label])),
      inlineIcons: { ...item.markupIcons, symb_icon: symbiosisGlyph },
      inlineTints: item.markupTints || {},
      redText: redText?.display,
      note: 'Item stats use local game data. Firmware shows the contribution from this item.',
    };
  }

  function wrap(ctx, value, width) {
    const lines = [];
    let line = '';
    for (const word of value.split(/\s+/)) {
      const candidate = line ? `${line} ${word}` : word;
      if (line && ctx.measureText(candidate).width > width) {
        lines.push(line);
        line = word;
      } else line = candidate;
      while (ctx.measureText(line).width > width && line.length > 1) {
        let length = 1;
        while (length < line.length && ctx.measureText(line.slice(0, length + 1)).width <= width) length++;
        lines.push(line.slice(0, length));
        line = line.slice(length);
      }
    }
    if (line) lines.push(line);
    return lines;
  }

  function wrapEffect(ctx, text, width, inlineIcons, rogue) {
    const palette = { rarity_pearl: '#95ffe3', secondary: '#33aed6', rarity_legendary: '#ffe041', shock: '#5180ff',
      corrosive: '#c5ff36', fire: '#ff944b', cryo: '#92edff', radiation: '#f8dc5c' };
    const colors = ['#bacbd0'];
    if (rogue) Object.assign(palette, { primary: '#ff8500', rd_color: '#30c7a3' });
    const lines = [[]];
    let lineWidth = 0;
    let gap = false;
    let unbrokenThrough = -1;
    const tokens = text.match(/\[\/?[a-z_0-9]+\]|[^\s\[]+|\s+|\[/gi) || [];
    const glyphFor = token => Object.hasOwn(inlineIcons, token.slice(1, -1).toLowerCase()) &&
      token.startsWith('[') && token.endsWith(']') ? inlineIcons[token.slice(1, -1).toLowerCase()] : null;
    const widthOf = token => glyphFor(token) ? 23 : ctx.measureText(token).width;
    const spaceWidth = ctx.measureText(' ').width;
    for (const [index, token] of tokens.entries()) {
      const tag = token.match(/^\[(\/?)([a-z_0-9]+)\]$/i);
      const glyph = glyphFor(token);
      if (tag && !glyph) {
        const name = tag[2].toLowerCase();
        if (!tag[1] && name === 'newline') {
          lines.push([]);
          lineWidth = 0;
          gap = false;
          unbrokenThrough = -1;
        }
        if (!tag[1] && name === 'nowrap' && index > unbrokenThrough) {
          const end = tokens.findIndex((value, position) =>
            position > index && /^\[\/(?:nowrap)\]$/i.test(value));
          if (end !== -1) {
            const words = tokens.slice(index + 1, end).filter(value =>
              glyphFor(value) || !/^\[\/?[a-z_0-9]+\]$/i.test(value));
            while (words.length && !words[0].trim()) words.shift();
            while (words.length && !words.at(-1).trim()) words.pop();
            const required = words.reduce((sum, value) => sum + (value.trim() ? widthOf(value) : spaceWidth), 0);
            if (required <= width) {
              unbrokenThrough = end;
              if (lineWidth && lineWidth + (gap ? spaceWidth : 0) + required > width) {
                lines.push([]);
                lineWidth = 0;
                gap = false;
              }
            }
          }
        }
        if (Object.hasOwn(palette, tag[2])) {
          if (tag[1] && colors.length > 1) colors.pop();
          else if (!tag[1]) colors.push(palette[tag[2]]);
        }
        continue;
      }
      if (!token.trim()) {
        gap = true;
        continue;
      }
      const space = gap && lineWidth ? spaceWidth : 0;
      const tokenWidth = widthOf(token);
      let next = index + 1;
      while (/^\[\/[a-z_0-9]+\]$/i.test(tokens[next] || '')) next++;
      const trailingPunctuation = tokens[next]?.match(/^[,.;:!?]+/)?.[0] || '';
      if (index > unbrokenThrough && lineWidth &&
          lineWidth + space + tokenWidth + ctx.measureText(trailingPunctuation).width > width &&
          !/^[,.;:!?]/.test(token)) {
        lines.push([]);
        lineWidth = 0;
      } else {
        lineWidth += space;
      }
      lines.at(-1).push({ text: token, glyph, offset: lineWidth, color: colors.at(-1) });
      lineWidth += tokenWidth;
      gap = false;
    }
    return lines;
  }

  // Ascending UI-stat priorities .5, .6, .7 in the native tertiary row.
  function tertiaryStats(fields) {
    return ['Critical damage', 'Damage radius', 'Ammo per shot']
      .map(label => fields.find(field => field.label === label)).filter(Boolean);
  }

  // Transparent vector signature. Coordinates are in a 147 x 34 design space.
  function signature(ctx, right, middle) {
    const letters = {
      M:'M0 22V0H6L10 10L14 0H20V22H15V10L11 19H9L5 10V22Z',
      A:'M0 22L5 0H15L20 22H14L13 18H7L6 22ZM8 13H12L10 4Z',
      T:'M0 0H20L18 5H12V22H6V5H0Z',
      B:'M0 0H16L19 3V9L16 11L20 14V19L17 22H0ZM6 4V9H13V4ZM6 13V18H14V13Z'
    };
    ctx.save();
    ctx.translate(right - 147, middle - 17);
    ctx.save();
    ctx.fillStyle = '#b4cdd3';
    ctx.transform(.93,0,-.18,1,4,0);
    for (const ch of 'MATTMAB') {
      ctx.fill(new Path2D(letters[ch]), 'evenodd');
      ctx.translate(21.5,0);
    }
    ctx.restore();
    ctx.fillStyle = '#a6bec9';
    ctx.font = '600 11px Industry, sans-serif';
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';
    const line = 'ITEM CARD VISUALIZER';
    ctx.translate(1,35);
    ctx.scale(144 / ctx.measureText(line).width,1);
    ctx.fillText(line,0,0);
    ctx.restore();
  }

  const icons = {
    Damage: 'wpn_dmg', Accuracy: 'wpn_prmry_accuracy', Reload: 'wpn_prmry_reload_time',
    'Fire rate': 'wpn_prmry_fire_rate', Magazine: 'wpn_prmry_mag_size',
    'Critical damage': 'wpn_scndry_crit_hit_dmg',
    'Shots to overheat': 'wpn_prmry_shots_to_break',
    'Damage radius': 'wpn_scndry_dmg_radius',
    'Ammo per shot': 'wpn_scndry_ammo_per_shot',
    Capacity: 'shield_capacity', 'Recharge rate': 'shield_recharge_rate',
    'Recharge delay': 'shield_recharge_delay',
    'Armor segments': 'shield_armor_segments', 'Damage reduction': 'shield_dmg_reduction',
    Cooldown: 'item_cooldown', 'Grenade damage': 'gdgt_grenade_damage',
    'Instant Heal': 'repkit_prmry_health_burst', 'Heal Over Time': 'repkit_prmry_health_over_time',
    Radius: 'gdgt_grenade_radius', Charges: 'gdgt_grenade_charges',
  };
  function statLayout(card) {
    const primary = card.fields.filter(field => icons[field.label] || field.label === 'Shots to overheat');
    const dps = card.fields.find(field => field.label === 'DPS');
    const healing = card.fields.find(field => field.label === 'Healing' && field.display !== 'Unresolved');
    const headline = dps || healing;
    const wideTiles = tertiaryStats(primary);
    const mainTiles = primary.filter(field => !wideTiles.includes(field));
    if (card.identity?.typeLabel === 'Heavy Ordnance') {
      const index = mainTiles.findIndex(field => field.label === 'Cooldown');
      if (index > 0) mainTiles.unshift(...mainTiles.splice(index, 1));
    }
    return { primary, dps, healing, headline, wideTiles, mainTiles };
  }

  scope.Bl4CardView={model};
})(globalThis);

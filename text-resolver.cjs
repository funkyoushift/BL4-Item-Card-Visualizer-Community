const { damageReductionFraction } = require('./modifier-evaluator.cjs');
const { evaluateAttributeCondition } = require('./attribute-condition.cjs');
const { inv_name_strategy: namingStrategies } =
  require('./installed-evidence/naming-strategy-installed/Nexus-Data-inv_name_strategy0.json');
const enhancementNaming = namingStrategies.records.flatMap(group =>
  (group.entries || []).flatMap(entry => Object.values(entry)))
  .find(row => row.inv_name_strategy === 'EnhancementNameStrat')?.namingstrategy;
const classStrategies = new Map(require('./installed-evidence/naming-strategy-installed/Nexus-Data-inv_name_strategy4.json')
  .inv_name_strategy.records.flatMap(group => (group.entries || []).flatMap(entry => Object.values(entry)))
  .filter(row => row.namingstrategy?.structtype?.endsWith(".ClassModNamingStrategy'"))
  .map(row => [row.inv_name_strategy.toLowerCase(), Object.values(row.namingstrategy.bodyandpassivescombinationdata?.pairs || {})]));
const heavyNaming = new Map(require('./installed-evidence/naming-strategy-installed/Nexus-Data-inv_name_strategy4.json')
  .inv_name_strategy.records.flatMap(group => (group.entries || []).flatMap(entry => Object.values(entry)))
  .filter(row => /^HeavyWeaponNameStrat_/i.test(row.inv_name_strategy || ''))
  .map(row => [row.inv_name_strategy.toLowerCase(), row.namingstrategy]));

function makeTextResolver(tables, readAttribute) {
  const records = new Map();
  function index(node) {
    if (!node || typeof node !== 'object') return;
    for (const family of ['inv_name_part', 'ui_stat', 'attribute', 'gbx_ue_data_table', 'firmware']) {
      if (typeof node[family] !== 'string') continue;
      const key = `${family}'${node[family].toLowerCase()}'`;
      const candidates = records.get(key) || new Map();
      candidates.set(JSON.stringify(node), node);
      records.set(key, candidates);
    }
    for (const value of Object.values(node)) index(value);
  }
  index(tables);

  function localized(value) {
    if (typeof value !== 'string') return null;
    return value.match(/^[^,]+,\s*[A-Fa-f0-9]{32},\s*([\s\S]*)$/)?.[1] ?? value;
  }

  function unique(ref) {
    const candidates = records.get(String(ref).toLowerCase());
    return candidates?.size === 1 ? candidates.values().next().value : null;
  }

  function weaponNameInputs(titles, context) {
    const manufacturer = {
      "manufacturer'borg'": 'BOR',
      "manufacturer'daedalus'": 'DAD',
      "manufacturer'jakobs'": 'JAK',
      "manufacturer'maliwan'": 'MAL',
      "manufacturer'order'": 'ORD',
      "manufacturer'tediore'": 'TED',
      "manufacturer'torgue'": 'TOR',
      "manufacturer'vladof'": 'VLA',
    }[context.manufacturer];
    if (!manufacturer) return null;
    const prefixTable = unique(`gbx_ue_data_table'${manufacturer}_Weapon_LicensedPartPrefix_Table'`);
    const statTable = unique(`gbx_ue_data_table'${manufacturer}_Weapon_StatPrefix_Table'`);
    if (!prefixTable || !statTable) return null;
    const licensed = [];
    const licensedFallbacks = [];
    let selectorWord = null, accessoryColumn = null;
    for (const { row_name: row, row_value } of prefixTable.data || []) {
      const columns = Object.fromEntries(Object.entries(row_value || {}).map(([key, value]) =>
        [key.replace(/_\d+_[a-f0-9]{32}$/i, ''), value]));
      const prefix = value => {
        const text = localized(value);
        return [true, 'true'].includes(columns.use_payload_prefix) ? text?.replace(/^-/, '') : text;
      };
      if (row.toLowerCase() === 'default') {
        for (const [column, value] of Object.entries(columns || {})) {
          if (['VLA','BOR','JAK'].includes(manufacturer) && context.normalSelector && column.toLowerCase() === 'tor_mag')
            selectorWord = prefix(value);
          if (context.torMagazineAccessory && column.toLowerCase()==='tor_mag') accessoryColumn=prefix(value);
          if (column === 'default' || context.tags.has(column.toLowerCase())) {
            licensedFallbacks.push({ row, column, text: prefix(value) });
          }
        }
      } else if (context.tags.has(row.toLowerCase()) && columns?.default != null) {
        licensedFallbacks.push({ row, column: 'default', text: prefix(columns.default) });
      }
      if (!context.tags.has(row.toLowerCase())) continue;
      // This selector supplies the Jakobs row's column for naming only.
      if (context.normalSelector && ['TED','ORD'].includes(manufacturer) &&
          row.toLowerCase()==='jak_barrel_acc' && columns.tor_mag!=null && prefix(columns.tor_mag)) {
        licensed.unshift({row,column:'tor_mag',text:prefix(columns.tor_mag)});
        continue;
      }
      for (const [column, value] of Object.entries(columns || {})) {
        if (context.tags.has(column.toLowerCase()) ||
            (context.torMagazineAccessory && (['DAD','VLA','MAL','BOR'].includes(manufacturer) || (manufacturer==='ORD' && titles.length>1 && row.toLowerCase()==='jak_barrel_acc')) && column.toLowerCase() === 'tor_mag')) licensed.push({ row, column, text: prefix(value) });
      }
    }
    const scores = new Map();
    const statAliases = { magazinesize: 'magsize', criticaldamage: 'critdamage' };
    for (const aspect of context.aspects) {
      for (const { stattagname, modifiervalue } of aspect.statmodifiers || []) {
        const tag = stattagname?.toLowerCase().replaceAll('_', '');
        const key = statAliases[tag] || tag;
        const raw = modifiervalue?.constant;
        if (!key || typeof raw !== 'string' || !raw.trim() || !Number.isFinite(Number(raw))) continue;
        scores.set(key, (scores.get(key) || 0) + Number(raw));
      }
    }
    const statPrefixes = [];
    const singleStatPrefixes = [];
    const repeatedStatPrefixes = [];
    for (const { row_name: row, row_value: columns } of statTable.data || []) {
      if (!scores.has(row.toLowerCase())) continue;
      for (const [column, value] of Object.entries(columns || {})) {
        if (column === 'single') {
          singleStatPrefixes.push({ row, text: localized(value) });
        } else if (column === row.toLowerCase()) {
          repeatedStatPrefixes.push({ row, text: localized(value) });
        } else if (scores.has(column)) {
          statPrefixes.push({ row, column, text: localized(value) });
        }
      }
    }
    return { manufacturer, titles, licensed, licensedFallbacks, selectorWord, accessoryColumn, statPrefixes, singleStatPrefixes, repeatedStatPrefixes,
      rawStatPoints: Object.fromEntries(scores) };
  }

  function argument(arg, modifiers, level, readProperty, readAugment, readEffective, readStatDelta, unitText = '') {
    const missing = reason => ({ attribute: arg?.attributedef ?? null, reason });
    // Some placeholders contain a localized literal rather than an attribute.
    if(arg?.structtype?.endsWith(".StringDisplayValue'") && !arg.argsmap && typeof arg.formattext==='string'){
      const literal=arg.formattext.match(/^[^,]+,\s*[a-f0-9]{32},\s*([+-]?\d+(?:\.\d+)?%)$/i);
      if(literal)return {attribute:null,value:null,display:literal[1],source:'Localized literal percentage'};
    }
    if (!arg?.structtype?.endsWith(".NumericDisplayValue'")) return missing('unsupported display argument');
    if (!arg.attributedef) return missing('no attribute reference');
    const mode = Number(arg.attributeindex ?? 0);
    if (![0, 1].includes(mode) || arg.usemodebitmask !== undefined || arg.usemodeindex !== undefined) {
      return missing('Alternate use-mode attribute context is unresolved');
    }
    const speedDelta = [true, 'true'].includes(arg.bshowmodifierdelta) &&
      [true, 'true'].includes(arg.bdisplayasoneminus) &&
      /^attribute'grenade_gadget_homing_turn_speed_scale'$/i.test(arg.attributedef);
    const showDelta = speedDelta || [true, 'true'].includes(arg.bshowstatmodifier);
    const oneMinus = [true, 'true'].includes(arg.bdisplayasoneminus);
    const statDelta = showDelta && mode === 0 ? readStatDelta?.(arg.attributedef) : null;
    if (showDelta ? !Number.isFinite(statDelta) :
      (arg.signstyle && !['Positive', 'Negative', 'OppositeSign'].includes(arg.signstyle))) {
      return missing('Contextual numeric formatting requires evaluation');
    }
    const resolver = unique(arg.attributedef)?.value;
    const augmentIndex = Number(resolver?.augmentindex ?? 0);
    const augmentValue = mode === 0 &&
      resolver?.structtype?.endsWith(".InventoryAugmentAttributeValueResolver'") &&
      Number.isInteger(augmentIndex) ? readAugment?.(resolver.augmenttag, augmentIndex) : null;
    const propertyValue = resolver?.structtype?.endsWith(".PropertyValueResolver'") ||
      (mode === 1 && resolver?.structtype?.endsWith(".BalanceFormulaValueResolver'")) ?
      readProperty?.(arg.attributedef, mode) : null;
    const directTable = resolver?.structtype?.endsWith(".GbxDataTableValueResolver'") &&
      resolver.datatablevalue?.rowname && resolver.datatablevalue.columnname;
    if (mode === 1 && !directTable && !Number.isFinite(propertyValue)) return missing('Alternate use-mode attribute context is unresolved');
    const contextualStat = mode===0 && arg.attributedef.toLowerCase()==="attribute'grenade_damage_amp_duration'" ?
      (readEffective?.(arg.attributedef,'display-duration') ?? readEffective?.(arg.attributedef,'display-count')) : mode === 0 && resolver?.structtype?.endsWith(".InventoryStatsContainerValueResolver'") ?
      readEffective?.(arg.attributedef, 'display-count') : null;
    // Hugger's extracted DPS divisor is recursive. Two independent native
    // cards support one damage tick from the effective pool and installed scale.
    let tick = null;
    if(mode===0 && arg.attributedef.toLowerCase()==="attribute'att_uistat_repkit_bor_hugger_dps'" &&
      resolver?.expression?.formula?.toLowerCase()==='attr(att_damage_repkit_bor_hugger)/attr(att_uistat_repkit_bor_hugger_dps)' &&
      !['att_uistat_repkit_bor_hugger_dps','att_damage_repkit_bor_hugger','att_repkit_bor_hugger_damage_scale'].some(k=>modifiers.has("attribute'"+k+"'"))){
      const pool=readEffective?.("attribute'repair_kit_health'");
      const scale=readAttribute?.("attribute'att_repkit_bor_hugger_damage_scale'",level)?.candidate;
      if(pool>0 && scale>0) tick=pool*scale;
    }
    const repkitValue = tick ?? (mode === 0 &&
      /^attribute'(?:repair_kit_(?:duration|cooldown|health|health_instant_value|health_over_time_value)|calc_ui_repair_kit_health_total)'$/i.test(arg.attributedef) ?
      readEffective?.(arg.attributedef) : null);
    if (!Number.isFinite(statDelta) && !Number.isFinite(propertyValue) && !Number.isFinite(augmentValue) && !Number.isFinite(contextualStat) &&
        !Number.isFinite(repkitValue) && modifiers.has(arg.attributedef.toLowerCase())) {
      return missing('selected part modifies the attribute');
    }
    // Detached cards have no actor skill grade. Only project the matching
    // base table when the optional actor bonus is the known Going Ghost term.
    const timer="attribute'att_calc_ch_cm_l03_invisibilitytimer'";
    const baseRef="attribute'calc_ch_cm_l03_montagemaker_stealthduration'";
    const bonusRef="attribute'att_calc_corpohacker_psv_42_goingghost_stealthduration'";
    const vars=Object.values(resolver?.expression?.variables?.variablevalues?.pairs || {});
    const addr=vars.find(x=>x.key==='Base')?.value?.value?.value;
    const expected=unique(baseRef)?.value?.datatablevalue;
    const detached=mode===0 && arg.attributedef.toLowerCase()===timer && resolver?.expression?.formula==='Base + Bonus' &&
      !modifiers.has(baseRef) && !modifiers.has(bonusRef) && expected && addr &&
      ['datatable','rowname','columnname'].every(k=>addr[k]===expected[k]) &&
      vars.find(x=>x.key==='Bonus')?.value?.value?.value?.toLowerCase?.()===bonusRef ?
      readAttribute?.(baseRef,level)?.candidate:null;
    const contextualFormula = mode === 0 && /\.(?:BalanceFormulaValueResolver|GbxConditionalAttributeValueResolver)'$/
      .test(resolver?.structtype || '') ?
      readEffective?.(arg.attributedef) : null;
    const resolved = Number.isFinite(detached) ? {candidate:detached,source:'Detached base duration without actor skill bonus'} : Number.isFinite(statDelta) ?
      { candidate: statDelta, source: 'Selected grenade stat-point delta' } : Number.isFinite(repkitValue) ?
      { candidate: repkitValue, source: tick!=null?'Hugger damage per tick from effective healing and scale':'Effective Repkit attribute' } : Number.isFinite(contextualStat) ?
      { candidate: contextualStat, source: 'Effective inventory stat' } : Number.isFinite(contextualFormula) ?
      { candidate: contextualFormula, source: 'Effective balance formula' } : Number.isFinite(augmentValue) ?
      { candidate: augmentValue, source: 'Selected shield augment row' } : Number.isFinite(propertyValue) ?
      { candidate: propertyValue, source: mode ? 'Effective alternate card property' :
        'Effective primary card property' } : readAttribute?.(arg.attributedef, level);
    if (Object.keys(resolved?.dependencies || {}).some(ref => modifiers.has(ref))) {
      return missing('Selected part modifies an attribute dependency');
    }
    let value = resolved?.candidate;
    let source = resolved?.source;
    const fallback = resolver?.defaultvalue;
    if (!Number.isFinite(value) &&
        resolver?.structtype === "Asset'/Script/GbxEngine.GbxBlackboardValueResolver'" &&
        Object.keys(resolver).every(key => key === 'structtype' || key === 'defaultvalue') &&
        fallback?.targettype === 'Float' && fallback.value?.type === 'Float' &&
        typeof fallback.value.value === 'string' && fallback.value.value.trim() &&
        Number.isFinite(Number(fallback.value.value))) {
      value = Number(fallback.value.value);
      source = 'Unbound blackboard resolver float default';
    }
    if (!Number.isFinite(value)) {
    if (!resolver?.structtype?.endsWith(".GbxDataTableValueResolver'")) {
      return missing(resolver?.structtype || 'missing or ambiguous attribute definition');
    }
    const lookup = resolver.datatablevalue;
    if (!lookup || typeof lookup.rowname !== 'string' || typeof lookup.columnname !== 'string') return missing('incomplete table address');
    const table = unique(lookup.datatable);
    const rows = (table?.data || []).filter(row => row.row_name?.toLowerCase() === lookup.rowname.toLowerCase());
    if (rows.length !== 1) return missing('missing or ambiguous table row');
    const raw = rows[0].row_value?.[lookup.columnname.toLowerCase()];
    if (typeof raw !== 'string' || !raw.trim() || !Number.isFinite(Number(raw))) return missing('missing or non-numeric value');
    value = Number(raw);
    source = lookup;
    }
    const percent = arg.bdisplayaspercentage === 'true' || arg.bdisplayaspercentage === true;
    const plus = arg.bdisplayplussign === 'true' || arg.bdisplayplussign === true;
    const reductionMath = speedDelta || [true, 'true'].includes(arg.bcalculatewithreductionmath);
    const reduction = reductionMath ? damageReductionFraction(value) : null;
    if (reductionMath && reduction === null) return missing('Unsupported reduction operand');
    const operand = reductionMath ? -reduction : value;
    // The contextual reader already returns a change from baseline.
    const adjusted = oneMinus && !showDelta ? 1 - operand : operand;
    // The native Trigger Happy card displays this operand as a positive bonus.
    const triggerHappyRate = Number.isFinite(augmentValue) &&
      arg.attributedef.toLowerCase() === "attribute'shield_eng_trigger_happy_value_firerate'";
    const magnitude = arg.signstyle === 'Positive' || triggerHappyRate ? Math.abs(adjusted) :
      arg.signstyle === 'Negative' ? -Math.abs(adjusted) :
      arg.signstyle === 'OppositeSign' && !showDelta ? -adjusted : adjusted;
    const rounding = { FloorToInt: Math.floor, CeilToInt: Math.ceil, RoundToInt: Math.round }[arg.roundingmode] ||
      (Number.isFinite(repkitValue) ? Math.round : null);
    const units = percent ? 100 : 1;
    const scaled = magnitude * units;
    const displayValue = rounding ?
      rounding(Number.isFinite(repkitValue) ? Math.fround(scaled) : scaled) / units : magnitude;
    const integerAmount = !percent && (/damage|nova|overshield|_dmg'|classmod_stat_(?:max_health|shield_capacity)'/i.test(arg.attributedef) ||
      /^\s+(?:Overshield|Damage|Health\/s)\b/i.test(unitText));
    const integerStickyPercent = percent &&
      arg.attributedef.toLowerCase() === "attribute'weapon_tor_sticky_stacking_damage_scale'";
    const integerClassModPercent = percent && /^attribute'classmod_stat_/i.test(arg.attributedef);
    const integerEnhancementPercent = percent && /^attribute'enh_stat_/i.test(arg.attributedef);
    // Half-even agrees with both negative half-step cooldown controls.
    const roundCooldown=v=>v-Math.floor(v)===0.5 ? 2*Math.round(v/2) : Math.round(v);
    const cooldownDelta=showDelta && percent && arg.attributedef.toLowerCase()==="attribute'gadget_cooldown'";
    const display = new Intl.NumberFormat('en', {
      style: percent ? 'percent' : 'decimal',
      signDisplay: plus ? 'exceptZero' : 'auto',
      maximumFractionDigits: showDelta || mode === 1 || integerAmount || integerStickyPercent || integerClassModPercent ||
        (percent && Number.isFinite(augmentValue)) ||
        integerEnhancementPercent || reductionMath ||
        /health_(scale|regen)$/i.test(arg.attributedef.slice(0, -1)) || resolver?.augmenttag === 'unv_resistant' ? 0 : 3,
    }).format(cooldownDelta ? roundCooldown(Math.fround(displayValue * units))/units : integerClassModPercent || (showDelta && percent && !/^attribute'grenade_gadget_(damage|radius)'$/i.test(arg.attributedef)) ?
      Math.fround(displayValue * units) / units : (!percent && Number.isInteger(displayValue) && !Number.isSafeInteger(displayValue) ? BigInt(displayValue) : displayValue));
    // The two observed six-digit alternate damage readouts use whole
    // thousands. Keep the operand unrounded for downstream consumers.
    const compact = mode === 1 && !percent && !plus &&
      arg.attributedef.toLowerCase() === "attribute'weapon_damage'" &&
      displayValue >= 100000 && displayValue < 999500;
    return { attribute: arg.attributedef, value,
      display: compact ? Math.round(displayValue / 1000) + 'k' : display, source };
  }

  return function resolve(definitions, grenadeNaming, weaponNaming, level, effectiveAspects = [], readEffective, readProperty, readAugment, shieldNaming, readStatDelta, classModNaming, enhancementContext, heavyContext, repkitContext, foreignDuration = false, classItem = false, mixedKit = null) {
    const titleRefs = new Set(), statRefs = new Set();
    const excludedStats = new Set(effectiveAspects.flatMap(({ value, unresolved }) =>
      unresolved.length || !value.structtype?.endsWith(".UIStatAspect'") ? [] :
        (value.uistatstoexclude || []).map(ref => ref.toLowerCase())));
    const secondaryAugmentStats = new Set(effectiveAspects.flatMap(({ part, value }) =>
      part?.toLowerCase().endsWith('_secondary') ? value.uistatstoinclude || [] : []));
    const firmwareRefs = new Set();
    const modifiers = new Set();
    function collectModifiers(node) {
      if (!node || typeof node !== 'object') return;
      if (typeof node.attributetomodify === 'string') modifiers.add(node.attributetomodify.toLowerCase());
      for (const child of Object.values(node)) collectModifiers(child);
    }
    let disablesPrefixes = false;
    for (const aspect of effectiveAspects) {
      collectModifiers(aspect.value);
      if (!aspect.unresolved?.length && /^firmware'[^']+'$/i.test(aspect.value?.firmware || ''))
        firmwareRefs.add(aspect.value.firmware.toLowerCase());
    }
    for (const definition of definitions) {
      for (const ref of definition.uistats || []) statRefs.add(ref);
      collectModifiers(definition);
      for (const aspect of definition.aspects || []) {
        if (/^firmware'[^']+'$/i.test(aspect.firmware || '')) firmwareRefs.add(aspect.firmware.toLowerCase());
        for (const ref of aspect.titlepartlist || []) titleRefs.add(ref);
        for (const ref of aspect.uistatstoinclude || []) statRefs.add(ref);
        disablesPrefixes ||= aspect.bdisableprefixes === true || aspect.bdisableprefixes === 'true';
      }
    }
    // Manufacturer Repkit title aspects live on the inherited inventory definition.
    // The selected unique title, when present, remains the explicit title candidate.
    if (!titleRefs.size) {
      for (const { value, unresolved } of effectiveAspects) {
        if (unresolved.length) continue;
        for (const ref of value.titlepartlist || []) {
          if (/^inv_name_part'np_repkit_manu_/i.test(ref)) titleRefs.add(ref);
        }
      }
    }
    const titles = [...titleRefs].map(ref => {
      const row = unique(ref);
      return { ref, text: localized(row?.partname),
        priority: row?.priority == null ? null : Number(row.priority) };
    });
    const aspectPriorities = { Default: 0, Low: 1, Medium: 2, High: 3, Ultra: 4, Legendary: 5 };
    const titleAspectRanks = new Map();
    for (const { value } of effectiveAspects) {
      const rank = aspectPriorities[value.selectionpriority ?? 'Default'];
      for (const ref of value.titlepartlist || []) {
        const key = ref.toLowerCase();
        titleAspectRanks.set(key, Math.max(titleAspectRanks.get(key) ?? 0, rank ?? NaN));
      }
    }
    const aspectRank = title => titleAspectRanks.get(title.ref.toLowerCase()) ?? 0;
    // Full names still require independent prefix validation.
    const weaponTitle = titles.length === 1 ? titles[0] :
      titles.every(title => title.text && Number.isFinite(title.priority) && Number.isFinite(aspectRank(title))) ?
        titles.reduce((best, title) => !best || title.priority > best.priority ||
          title.priority === best.priority && aspectRank(title) > aspectRank(best) ? title : best, null) : null;
    const projectedName = estimate => ({label:'Name', display:'≈'+estimate, estimate,
      resolution:'estimated', status:'unresolved', assumption:'Uses ranked titles in part order and category prefix rules. Mixed titles and repeated prefixes may change the result.'});
    let repkitName = null;
    if (repkitContext && titles.length === 1 && titles[0].text && !disablesPrefixes &&
        !effectiveAspects.some(({ value }) => [true, 'true'].includes(value.bdisableprefixes))) {
      const refs = [...new Set(effectiveAspects.flatMap(({ value }) => value.prefixpartlist ?? []))];
      const payloads = refs.filter(ref => /^inv_name_part'np_repkit_payload_/i.test(ref));
      const augments = refs.filter(ref => /^inv_name_part'np_repkit_aug_/i.test(ref));
      const paired = augments.length === 2 && augments.every(ref =>
        unique(ref)?.priority != null && unique(ref).priority === unique(augments[0]).priority);
      if (payloads.length === 1 && (augments.length <= 1 || paired) && refs.length === payloads.length + augments.length) {
        const prefixes = [...payloads, ...augments.slice(-1)].map(ref => localized(unique(ref)?.partname));
        if (prefixes.every(Boolean)) repkitName = { label: 'Name',
          display: [...prefixes, titles[0].text].join(' '),
          source: 'Repkit payload and augment naming aspects' };
      }
    }
    if (!repkitName && (repkitContext || (mixedKit && titles.length>1)) && weaponTitle?.text && !(disablesPrefixes && titles.length === 1)) {
      const refs = effectiveAspects.flatMap(({value}) => value.prefixpartlist ?? []);
      const payload = refs.filter(ref => /^inv_name_part'np_repkit_payload_/i.test(ref));
      const aug = refs.filter(ref => /^inv_name_part'np_repkit_aug_/i.test(ref));
      if (disablesPrefixes) repkitName = projectedName(weaponTitle.text);
      else if (payload.length && refs.length === payload.length + aug.length &&
          payload.every(ref => Number(unique(ref)?.priority) === 3) &&
          aug.every(ref => Number(unique(ref)?.priority) === 2)) {
        // Mixed kits inherit the payload limit. Three slots are provisional without an override.
        const slots=mixedKit?.limit??2;
        const words = [...payload.slice(0,slots), ...(payload.length < slots ? aug.slice(-1) : [])]
          .map(ref => localized(unique(ref)?.partname));
        if (Number.isInteger(slots) && slots>=1 && slots<=3 && words.every(Boolean)) repkitName = projectedName([...words,weaponTitle.text].join(' '));
      }
    }
    let classModName = null;
    // Only collapse duplicate references in the title comparison.
    const bodyRefs = [...new Set(classModNaming?.bodyRefs || [])];
    const projectedBodies = (classModNaming?.bodyRefs?.length || 0)>5 || bodyRefs.length!==classModNaming?.bodyRefs?.length;
    const tiedBodies = !disablesPrefixes && (titles.length > 1 || classModNaming?.bodyRefs?.length>1) && bodyRefs.length === titles.length &&
      titles.every((t,i) => t.text && t.priority === 1 && /^inv_name_part'np_cm_/i.test(t.ref) && t.ref === bodyRefs[i]);
    const rankedClassTitle = !disablesPrefixes && bodyRefs.length === 1 && titles.length>1 &&
      titles.some(t=>t.ref===bodyRefs[0]) && titles.every(t=>t.text && Number.isFinite(t.priority)) ?
      titles.filter(t=>titles.every(other=>t===other || t.priority>other.priority))[0] : null;
    if (classModNaming?.passives && (rankedClassTitle || (titles.length === 1 && classModNaming.bodyRefs.length === 1) || tiedBodies) && titles[0].text) {
      const dataRef = classModNaming.strategy;
      const strategy = dataRef?.match(/^inv_name_strategy'([^']+)'$/i)?.[1]?.toLowerCase();
      const rows = classStrategies.get(strategy)?.filter(pair =>
        (pair.key ?? pair.value?.bodyname)?.toLowerCase() === classModNaming.row);
      const { bonuses, unresolved } = classModNaming.passives;
      if (rows?.length === 1 && !unresolved.length && bonuses.length) {
        const candidates = (rows[0].value?.passives || []).flatMap((entry, column) => {
          const graph = entry?.passive?.progressgraph?.match(/^progress_graph'([^']+)'$/i)?.[1];
          if (!graph || !entry.passive.nodename) return [];
          const key = (graph + ',' + entry.passive.nodename).toLowerCase();
          const index = bonuses.findIndex(b => b.key === key);
          return index < 0 ? [] : [{ column, index, points: bonuses[index].points, text: localized(entry.displayname) }];
        });
        classModNaming.passives.prefixCandidates = candidates;
        // Validate membership by graph and node. The native prefix lookup
        // then takes the first body column matching the node name alone.
        const complete = candidates.length === bonuses.length &&
          new Set(candidates.map(c => c.index)).size === bonuses.length;
        const onePoint = candidates.filter(c => bonuses[c.index].skillNode?.maxProgressPoints === 1 && c.points === 1);
        const cappedThree = candidates.filter(c => c.points === 3 && bonuses[c.index].skillNode?.maxProgressPoints === 3);
        const maxPoints = Math.max(...bonuses.map(b => b.points));
        const firstLeader = bonuses.findIndex(b => b.points === maxPoints);
        // Preserve first occurrence in the serial. A single capped three-point
        // skill outranks a competing four-point skill on complete graph rows.
        // Incomplete rows can still supply text via the first matching node.
        // Body-granted points are visible in the skill tiles. For equal-cap
        // rolls, rank only passive parts and break ties in their serial order.
        const rolled = bonuses.map((b,index) => {
          const parts = b.sourceParts.filter(part => /^passive_/i.test(part));
          return { index, points: parts.length, first: effectiveAspects.findIndex(a=>a.part===parts[0]) };
        });
        const bodyRoll = complete && bonuses.some(b=>b.sourceParts.some(p=>/^leg_body_/i.test(p))) &&
          bonuses.every((b,i)=>b.points===b.sourceParts.length && b.skillNode?.maxProgressPoints===5 &&
            rolled[i].first>=0 && b.sourceParts.every(p=>/^(passive_|leg_body_)/i.test(p)));
        const rolledWinner = bodyRoll ? [...rolled].sort((a,b)=>b.points-a.points || a.first-b.first)[0] : null;
        // Compare partial branch investment against the leading trunk skill.
        // Same-branch comparisons have separate native controls.
        const leader = bonuses[firstLeader];
        const branchLeaders = complete && !onePoint.length && !cappedThree.length &&
          leader.node.startsWith('Trunk -') && leader.skillNode?.maxProgressPoints === 5 ?
          candidates.filter(c => (bonuses[c.index].node.startsWith('Branch -') || (maxPoints===2 && c.points===maxPoints && bonuses[c.index].graph.toLowerCase()===leader.graph.toLowerCase())) &&
            bonuses[c.index].skillNode?.maxProgressPoints === 3 &&
            c.points < 3 && c.points * 5 > leader.points * 3) : [];
        const branchWinner = branchLeaders.length === 1 ? branchLeaders[0] : null;
        // A node label shared across graphs cannot identify a unique body
        // column. Keep the skill bonuses, select the sole unambiguous cap.
        const distinctCaps = cappedThree.filter(c => bonuses.filter(b =>
          b.node.toLowerCase() === bonuses[c.index].node.toLowerCase()).length === 1);
        const distinctWinner = complete && !onePoint.length && maxPoints === 3 &&
          cappedThree.length > 1 && distinctCaps.length === 1 ? distinctCaps[0] : null;
        const winner = rolledWinner ?? branchWinner ?? distinctWinner ?? (onePoint.length === 1 ? onePoint[0] :
          onePoint.length ? null :
          cappedThree.length === 1 && maxPoints <= 4 &&
            (complete || cappedThree[0].index === firstLeader) ? cappedThree[0] :
          !complete && maxPoints === 3 && cappedThree.length === 1 ? {index:firstLeader} :
          cappedThree.length > 1 && complete && maxPoints === 3 &&
            new Set(bonuses.map(b=>b.node.toLowerCase())).size === bonuses.length &&
            cappedThree.some(c=>c.index === firstLeader) ? {index:firstLeader} :
          cappedThree.length ? null : {index:firstLeader});
        const node = winner && bonuses[winner.index].node.toLowerCase();
        let column = node && rows[0].value.passives.findIndex(e => e.passive?.nodename?.toLowerCase() === node);
        const unit = complete && bonuses.every((b,i)=>rolled[i].points===1 && rolled[i].first>=0 &&
          b.points===b.sourceParts.length && b.sourceParts.every(p=>/^(passive_|leg_body_)/i.test(p)));
        if (winner && (column === -1 || unit) && candidates.length && classModNaming.skillNodes) {
          const cols = rows[0].value.passives;
          const ranked = [];
          const pool = unit ? [...rolled].sort((a,b)=>a.first-b.first).map(r=>bonuses[r.index]) : bonuses;
          for (const b of pool) {
            const j = cols.findIndex(e=>e.passive?.nodename?.toLowerCase()===b.node.toLowerCase());
            if (j<0) continue;
            const p = cols[j].passive;
            const graph = /^progress_graph'([^']+)'$/i.exec(p.progressgraph)?.[1];
            const cap = graph && classModNaming.skillNodes.get((graph+','+p.nodename).toLowerCase())?.maxProgressPoints;
            if (!(cap>0)) { ranked.length=0; break; }
            ranked.push({column:j,cap,key:b.key});
          }
          ranked.sort((a,b)=>a.cap-b.cap);
          if (ranked.length) {
            column=ranked[0].column;
            classModNaming.passives.coordinateRanking=ranked;
          }
        }
        let prefix = winner && column >= 0 ? localized(rows[0].value.passives[column].displayname) :
          column === -1 && candidates.length === 1 ? candidates[0].text : null;
        classModNaming.passives.prefixSelection = { complete, node, column, selectedIndex: winner?.index ?? null,
          firstLeader, rolled: bodyRoll ? rolled : undefined, branchWinner: branchWinner?.index,
          cappedThree: cappedThree.map(c=>c.index), lookup: 'first matching body node' };
        const fallback = !prefix && !complete && cappedThree.length===1 && maxPoints>=5 && !onePoint.length;
        if(fallback) prefix=cappedThree[0].text;
        let projected=classModNaming.mixed || rankedClassTitle || fallback;
        if(classModNaming.mixed && candidates.length>1){
          const low=candidates.filter(c=>bonuses[c.index].skillNode?.maxProgressPoints===3 && c.points>=3);
          if(low.length===1 && !candidates.some(c=>bonuses[c.index].skillNode?.maxProgressPoints===1)) prefix=low[0].text;
        }
        if(classModNaming.mixed && candidates.length===1 && candidates[0].points>bonuses[candidates[0].index].skillNode?.maxProgressPoints) prefix=null;
        // An imported graph can share body coordinates without granting that body skill.
        const fullStack=candidates.length===rows[0].value.passives.length && candidates.length>0 &&
          bonuses.length-candidates.length>=2 && candidates.every(c=>c.points<=5);
        if((!prefix || (fullStack && !projected)) && !complete && classModNaming.skillNodes){
          let best=0,first=Infinity;
          const seen=new Set();
          for(const entry of rows[0].value.passives){
            const p=entry.passive, graph=/^progress_graph'([^']+)'$/i.exec(p?.progressgraph)?.[1];
            if(!graph || !p.nodename || seen.has(p.nodename.toLowerCase()))continue;
            seen.add(p.nodename.toLowerCase());
            const cap=classModNaming.skillNodes.get((graph+','+p.nodename).toLowerCase())?.maxProgressPoints;
            if(!(cap>0))continue;
            for(const [order,bonus] of bonuses.entries()){
              if(bonus.node.toLowerCase()!==p.nodename.toLowerCase())continue;
              const score=bonus.points/cap;
              if(score>best || (score===best && order<first)){
                best=score;first=order;projected ||= !prefix;prefix=localized(entry.displayname);
              }
            }
          }
        }
        if(!prefix && !candidates.length && rows[0].value.passives?.length && !classModNaming.mixed &&
           !disablesPrefixes && titles.length===1 && classModNaming.bodyRefs.length===1 && titles[0].ref===bodyRefs[0]){
          const estimate=titles[0].text;
          classModName={label:'Name',display:'≈'+estimate,estimate,status:'unresolved',resolution:'estimated',source:dataRef,
            assumption:'Assumes no skill prefix because none of the selected skills match the body table.'};
        }
        if (prefix) {
          const display=prefix+' '+(tiedBodies ? titles[0].text.trim() : rankedClassTitle?.text ?? titles[0].text);
          classModName={label:'Name',display,source:dataRef};
          if(projected) Object.assign(classModName,{display:'≈'+display,estimate:display,status:'unresolved',resolution:'estimated',assumption:'Uses the first class body skill table and highest priority title. Mixed composition or capped skill precedence is uncertain.'});
          else if(projectedBodies) Object.assign(classModName,{display:'≈'+display,estimate:display,
            status:'unresolved',resolution:'estimated',assumption:'Uses the first class body and its skill prefix table. Repeated or additional bodies can change the prefix.'});
        }
      }
    }
    let shieldName = null;

    if (shieldNaming && disablesPrefixes && titles.length > 1 && weaponTitle?.text)
      shieldName = projectedName(weaponTitle.text);
    if (shieldNaming && !disablesPrefixes && weaponTitle?.text) {
      const table = unique("gbx_ue_data_table'ShieldNameTable'");
      const namingInputs = effectiveAspects.filter(({ value }) =>
        value.structtype?.endsWith(".InventoryNamingAspect'") && value.datatablerowname)
        .map(({ part, value }) => ({
          role: part.toLowerCase().match(/_(primary|secondary)$/)?.[1],
          rowName: value.datatablerowname.toLowerCase(),
        }));
      // Native Heavy Plating rolls omit the prefix when this row is absent.
      const hasFrenzyPrefix = table?.data?.some(row => row.row_name?.toLowerCase() === 'ra_frenzy_armor');
      const resolvedInputs = table && !hasFrenzyPrefix ? namingInputs.filter(input =>
        input.rowName !== 'ra_frenzy_armor') : namingInputs;
      // Pair slots one-for-one on private lists. Removing from the back
      // with a tail swap preserves the native order of surviving primaries.
      const primaries = resolvedInputs.filter(x => x.role === 'primary');
      const secondaries = resolvedInputs.filter(x => x.role === 'secondary');
      const pairs = [];
      for (let i = primaries.length - 1; i >= 0; --i) {
        const j = secondaries.findIndex(s => s.rowName === primaries[i].rowName);
        if (j < 0) continue;
        pairs.push({ role: 'both', rowName: primaries[i].rowName });
        primaries[i] = primaries.at(-1);
        primaries.pop();
        secondaries[j] = secondaries.at(-1);
        secondaries.pop();
      }
      // The native threshold gates each whole group. A group may carry the
      // prefix count past three. Keep duplicate naming inputs independent of UI rows.
      // Explicit imported name parts fill generic prefix slots before shield groups.
      const generic = effectiveAspects.flatMap(({value})=>value.prefixpartlist??[]);
      const words = generic.map(ref=>{
        const row=unique(ref);
        return /^inv_name_part'np_(gren_stat|repkit_aug)_/i.test(ref) && Number(row?.priority)===2 &&
          !row.requiredmanufacturer && !row.excludedbasetags?.length ? localized(row.partname) : null;
      });
      const fullGeneric = titles.length===1 && words.length>=3 && words.every(Boolean);
      const inputs = [...primaries];
      if (inputs.length < 3) inputs.push(...secondaries);
      if (inputs.length < 3) inputs.push(...pairs);
      const foreign=resolvedInputs.filter(x=>!x.role);
      const imported=foreign.length && titles.length>1 && primaries.length>=3 &&
        foreign.every(x=>/^part_(stat_weapon|core)_/i.test(x.rowName));
      if (foreign.length && !imported) inputs.push({ role: null });
      const prefixes = inputs.map(({ role, rowName }) => {
        const rows = table?.data?.filter(row => row.row_name?.toLowerCase() === rowName);
        return role && rows?.length === 1 ? localized(rows[0].row_value?.[role]) : null;
      });
      if(imported && prefixes.every(Boolean)){
        const extras=generic.map(ref=>{
          const row=unique(ref);
          return /^inv_name_part'np_gren_aug_/i.test(ref) && Number(row?.priority)===1.5 ?
            localized(row.partname) : null;
        });
        if(extras.length<3 && extras.every(Boolean))
          shieldName=projectedName([...extras,...prefixes,weaponTitle.text].join(' '));
      } else if (fullGeneric) {
        shieldName = {label:'Name', display:[words[0],words.at(-1),words.at(-2),weaponTitle.text].join(' '),
          source:'Explicit prefix parts before shield augment groups'};
      } else if (prefixes.every(Boolean)) {
        shieldName = titles.length > 1 ? projectedName([...prefixes,weaponTitle.text].join(' ')) : { label: 'Name', display: [...prefixes, titles[0].text].join(' '),
          source: 'ShieldNameTable and ' + titles[0].ref };
      }
    }
    let grenadeName = null;
    const statWords = [], prefixPool = [];
    if (grenadeNaming && !disablesPrefixes) {
      const candidates = new Map();
      for (const aspect of grenadeNaming.aspects) {
        for (const ref of [...aspect.titlepartlist || [], ...aspect.prefixpartlist || []]) {
          const row = unique(ref);
          if (!row?.partname || !Number.isFinite(Number(row.priority))) continue;
          if (row.requiredmanufacturer && row.requiredmanufacturer.toLowerCase() !== grenadeNaming.manufacturer) continue;
          const excluded = (row.excludedbasetags || []).flatMap(Object.keys);
          // A low-priority prefix occupies a slot before eligibility filtering.
          // It cannot be selected in this three-stat estimate.
          if (Number(row.priority)===1 && aspect.prefixpartlist?.includes(ref) && !aspect.titlepartlist?.includes(ref))
            prefixPool.push({word:null,rank:0});
          if (excluded.some(tag => grenadeNaming.tags.has(tag.toLowerCase()))) continue;
          if (aspect.prefixpartlist?.includes(ref) && !aspect.titlepartlist?.includes(ref)) {
            const word=localized(row.partname), rank=Number(row.priority);
            if (rank===2) statWords.push(word);
            if (rank>1) prefixPool.push({word,rank});
          }
          candidates.set(ref, { ref, text: localized(row.partname), priority: Number(row.priority),
            title: (aspect.titlepartlist || []).includes(ref) || Number(row.priority) === 3 });
        }
      }
      const ranked = [...candidates.values()].sort((a, b) => b.priority - a.priority);
      const names = ranked.filter(entry => entry.title);
      const orderedPrefixes = ranked.filter(entry => !entry.title);
      const prefixes = orderedPrefixes.slice(0, 2);
      if (names[0] && names[0].priority !== names[1]?.priority &&
          prefixes.every((entry, i) => entry.priority !== orderedPrefixes[i + 1]?.priority)) {
        const chosen = statWords.length>=3 && statWords.every(word=>word && word===prefixes[0]?.text) ?
          [prefixes[0],prefixes[0],prefixes[0],names[0]] : [...prefixes, names[0]];
        grenadeName = { label: 'Name', display: chosen.map(entry => entry.text).join(' '),
          source: chosen.map(entry => entry.ref).join(', ') };
      } else if (names[0]?.text && statWords.length >= 3 && statWords.every(Boolean)) {
        // Removing the first entry swaps in the tail. Keep repeated prefix sources.
        const preferred = names.reduce((best,t)=>t.priority===best.priority && aspectRank(t)>aspectRank(best) ? t : best);
        // Lower ranked words occupy slots even when they cannot win.
        const chosen=[];
        while(chosen.length<3){
          let best=0;
          for(let i=1;i<prefixPool.length;i++) if(prefixPool[i].rank>prefixPool[best].rank) best=i;
          chosen.push(prefixPool[best].word);
          prefixPool[best]=prefixPool.at(-1);
          prefixPool.pop();
        }
        const estimate = [...chosen, preferred.text].join(' ');
        grenadeName = {label:'Name',display:'≈'+estimate,estimate,resolution:'estimated',
          status:'unresolved',assumption:'Uses title priority, then aspect priority, and three stat prefixes in swap-removal order. Mixed title and prefix priorities are uncertain.'};
      }
    }
    const stats = [...statRefs].map(ref => {
      const row = unique(ref);
      const condition = row?.displaycondition;
      let visibility = !row || condition ? 'unresolved' : 'visible';
      // The Order charge row uses the implicit equality comparator with a target of two.
      const orderCharges = repkitContext && /^ui_stat'uistat_repkit_charges'$/i.test(ref) &&
        /^attribute'repair_kit_max_charges'$/i.test(condition?.attributedef) && Number(condition.comparevalue) === 2;
      const effectiveCondition = orderCharges && condition.comparetype === undefined ?
        { ...condition, comparetype: 'Equal' } : condition;
      const predicate = {original: condition ?? null, effective: effectiveCondition ?? null};
      const conditionResult = evaluateAttributeCondition(effectiveCondition, readEffective, predicate);
      predicate.result = conditionResult;
      if (excludedStats.has(ref.toLowerCase())) visibility = 'hidden';
      else if (weaponNaming?.secondaryBarrelWithoutUnderbarrel &&
          /^ui_stat'uistat_manu_tor_sticky'$/i.test(ref) &&
          condition?.attributedef?.toLowerCase() === "attribute'weapon_part_underbarrel_value'" &&
          Object.keys(condition).length === 1) visibility = 'visible';
      else if (conditionResult !== null) visibility = conditionResult ? 'visible' : 'hidden';
      const value = row?.statvalue;
      const directNumeric = value?.structtype?.endsWith(".NumericDisplayValue'") === true;
      const template = localized(value?.formattext);
      const literal = value?.structtype?.endsWith('.StringDisplayValue\'') === true;
      const dynamic = !!(value?.argsmap || /\{[^}]+\}/.test(template || ''));
      const args = new Map(Object.values(value?.argsmap?.pairs || []).map(pair => [pair.key, pair.value]));
      const foldedArgs = new Map();
      for (const [key, value] of args) {
        if (typeof key !== 'string') continue;
        const folded = key.toLowerCase();
        foldedArgs.set(folded, foldedArgs.has(folded) ? null : value);
      }
      const argumentsByName = new Map();
      const cookedText = template?.replace(/\{([^}]+)\}/g, (placeholder, key, offset) => {
        const arg = args.get(key) ?? foldedArgs.get(key.toLowerCase());
        // Native display evidence only. Never feed this into attribute calculations.
        const displayOnly = foreignDuration && key === 'duration' &&
          /^ui_stat'uistat_repkit_aug_(o_firerate|o_reloadspeed|u_movespeed)'$/i.test(ref) &&
          arg?.attributedef?.toLowerCase() === "attribute'repair_kit_duration'" &&
          template[offset + placeholder.length] === 's';
        const result = displayOnly ? {display:'0',value:null,source:'Armor shield native display only',displayOnly:true} : argument(arg,
          modifiers, level, readProperty, readAugment, readEffective, readStatDelta,
          template.slice(offset + placeholder.length));
        argumentsByName.set(key, result);
        return result.display ?? placeholder;
      });
      const directArgument = directNumeric ?
        argument(value, modifiers, level, readProperty, readAugment, readEffective, readStatDelta) : null;
      if (directArgument) argumentsByName.set('value', directArgument);
      const unresolved = [...argumentsByName.values()].some(result => result.reason);
      const titleOnly = literal && !dynamic && /^\[rarity_legendary\][^[\]]+\[\/rarity_legendary\]$/i.test(template?.trim() || '');
      const textState = !row ? 'missing-reference' : titleOnly ? 'title-only' :
        unresolved ? 'unresolved-arguments' : template && (literal || dynamic) ? 'resolved' :
          directArgument?.display != null ? 'resolved' : template ? 'unsupported-display-value' : 'no-format-text';
      const iconPath = row?.staticon?.match(/^Asset'\/Game\/uiresources\/(_shared\/assets\/[\w/-]+)\.[\w-]+'$/i)?.[1] ||
        row?.staticon?.match(/^Asset'\/Game\/(DLC\/(?:Cowbell\/uiresources\/portrait_icons\/player_class_robodealer|Harmonica\/uiresources\/corpo_hacker_icons\/portrait\/player_class_loveless_tooltip))\.[\w-]+'$/i)?.[1] ||
        row?.staticon?.match(/^Asset'\/Game\/(DLC\/(?:Common\/uiresources\/dlc_rarity_pips\/assets\/ico_misc_pearl|Cello\/uiresources\/pearl_elemental_icons\/pearl_elemental_[a-z]+))\.[\w-]+'$/i)?.[1];
      const sourceParts = [...new Set(effectiveAspects.filter(({ value }) => value.uistatstoinclude?.includes(ref))
        .map(({ part }) => part).filter(Boolean))];
      const sources = [];
      for (const [index, aspect] of effectiveAspects.entries()) {
        const {value, part, unresolved} = aspect;
        for (const rule of ['uistatstoinclude','uistatstoexclude']) {
          for (const id of value[rule] || []) {
            if (id.toLowerCase() !== ref.toLowerCase()) continue;
            sources.push({index, part, rule, id, aspect:value.inv_aspect, type:value.structtype,
              modeMask:value.usemodebitmask, priority:value.selectionpriority, unresolved,
              applied:rule === 'uistatstoexclude' ? !unresolved.length &&
                value.structtype?.endsWith(".UIStatAspect'") === true : undefined});
          }
        }
      }
      const excluded = excludedStats.has(ref.toLowerCase());
      const decision = {sources, predicate, result:visibility, activity:'unknown',
        rule:excluded ? 'explicit-exclusion' : conditionResult !== null ? 'predicate' :
          visibility === 'unresolved' ? 'unresolved' : condition ? 'composition' : 'included',
        reason:excluded ? 'The active composition explicitly excludes this UI stat.' :
          conditionResult === false ? 'The display condition evaluated to false.' :
          visibility === 'unresolved' ? 'Visibility unresolved' : null};
      return { ref, sourceParts, decision, group: row?.displaygroup ?? null, label: localized(row?.statlabel?.formattext),
        template, textState, visibility, condition: condition || null,
        priority: Number(row?.sortingpriority ?? 0),
        slotOrder: shieldNaming && secondaryAugmentStats.has(ref) ? -1 :
          /^ui_stat'uistat_lp_tor_gyro'$/i.test(ref) ? -2 :
            /^ui_stat'uistat_(?:ub_|manu_ted_shooting)/i.test(ref) ? -1 : 0,
        arguments: Object.fromEntries(argumentsByName),
        icon: iconPath ? iconPath.toLowerCase() + '.png' : null,
        display: directArgument?.display != null ?
          ([true, 'true'].includes(value.buseformattext) && template?.includes('$VALUE$') ?
            template.replaceAll('$VALUE$', directArgument.display) : directArgument.display) :
          (literal && !dynamic ? template : null),
        partialText: dynamic && unresolved ? cookedText ?? null : null,
        cookedText: dynamic && !unresolved ? cookedText ?? null : null };
    });
    const redText = stats.filter(row => row.group?.toLowerCase() === "ui_stat_group'redtext'" &&
      row.visibility !== 'hidden');
    const visibleRedText = [...new Set(redText.filter(row => row.visibility === 'visible' && row.display)
      .map(row => row.display))];
    const completeRedText = redText.every(row => row.visibility === 'visible' && row.display);
    let selectedRedText = completeRedText && visibleRedText.length === 1 ? redText[0] : null;
    // Native small-group ties select the second leading minimum. Require the
    // same leading pair before and after gathering unique stat references.
    // Repeated leading sources and larger partitions have counterexamples.
    if (!selectedRedText && !(classItem && redText.some(r=>/^ui_stat'uistat_cm_/i.test(r.ref))) && completeRedText && redText.length >= 2 && redText.length <= 8) {
      const refs = new Set(redText.map(row => row.ref));
      const ordered = effectiveAspects.flatMap(({value}) => value.uistatstoinclude || [])
        .filter(ref => refs.has(ref));
      const minimum = Math.min(...redText.map(row => row.priority));
      if (redText.length === 2 && redText.every(row => Number.isFinite(row.priority)) && redText[0].priority !== redText[1].priority)
        selectedRedText = redText.find(row => row.priority === minimum);
      if (redText.slice(0, 2).every((row, i) => row.priority === minimum && ordered[i] === row.ref) &&
          redText.every(row => ordered.includes(row.ref)) &&
          effectiveAspects.every(aspect => !aspect.unresolved.length)) {
        selectedRedText = redText[1];
      }
    }
    const firmware = [...firmwareRefs].map(ref => {
      const row = unique(ref);
      const label = localized(row?.name);
      const name = label === 'Goojfc' ? 'GOOJFC' : label === 'Bullets To Spare' ? 'Bullets to Spare' : label;
      return { ref, name, tiers: row?.bonusaugmentdefs?.length ?? null, equipped: null };
    });
    const selectedFirmware = firmware.length > 1 && firmware.every(f => f.name) ?
      firmware[firmware.length === 2 ? 0 : Math.floor(firmware.length / 2)] : null;
    const weaponInputs = weaponNaming ? weaponNameInputs(titles, weaponNaming) : null;
    const nameInputs = weaponInputs ? { ...weaponInputs, priorityTitleCandidate: weaponTitle } : null;
    const repkitBaseTitle = titles.length === 1 &&
      /^inv_name_part'np_repkit_manu_/i.test(titles[0].ref) ? titles[0].text : null;
    const resolvedTitle = (weaponNaming || repkitBaseTitle) && weaponTitle?.text &&
      effectiveAspects.every(aspect => !aspect.unresolved.length) &&
      titles.every(title => title === weaponTitle || title.priority < weaponTitle.priority ||
        title.priority === weaponTitle.priority && aspectRank(title) < aspectRank(weaponTitle)) ?
      weaponTitle.text : null;
    const coreRows = effectiveAspects.filter(({ value, unresolved }) =>
      !unresolved.length && /^part_core_/i.test(value.datatablerowname || ''))
      .map(({ value }) => value.datatablerowname.toLowerCase());
    const cores = new Set(coreRows);
    const [core, secondCore] = cores;
    const coreTitles = cores.size === 1 ? enhancementNaming?.singlecorenames.filter(row =>
      row.firstattributename.toLowerCase() === core) : cores.size === 2 ?
      enhancementNaming?.combinationcorenames.filter(row => {
        const first = row.firstattributename.toLowerCase();
        const second = row.secondattributename.toLowerCase();
        return first === core && second === secondCore || first === secondCore && second === core;
      }) : [];
    // Reversed serial controls select the first cooked combination row.
    const enhancementTitle = enhancementContext && cores.size === coreRows.length &&
      (cores.size === 2 || coreTitles?.length === 1) &&
      effectiveAspects.every(aspect => !aspect.unresolved.length) ?
      localized(coreTitles?.[0]?.namepart?.partname) : null;
    let enhancementName = null;
    const statOnly = enhancementContext && enhancementNaming &&
      (!cores.size || coreRows.length > 2 || cores.size !== coreRows.length) && effectiveAspects.every(a => !a.unresolved.length);
    if (enhancementTitle || statOnly) {
      const slots = new Map();
      for (const { part, value } of effectiveAspects) {
        if (/^stat(?:special)?_/i.test(part)) slots.delete(1);
        const key = value.datatablerowname?.toLowerCase();
        if (!key?.startsWith('part_stat_')) continue;
        const match = /^part_stat([23]?)_/i.exec(part);
        if (!match) { slots.clear(); slots.set(1, null); break; }
        slots.set(Number(match[1] || 1), key);
      }
      const statRows = [];
      for (let i = 1; slots.has(i); i++) statRows.push(slots.get(i));
      if (statOnly && !statRows.length && enhancementContext.manufacturer && enhancementContext.typeLabel)
        enhancementName = { label: 'Name', display: enhancementContext.manufacturer + ' ' + enhancementContext.typeLabel,
          source: 'Enhancement manufacturer fallback' };
      if (statRows.length <= 1) {
        const prefix = localized(enhancementNaming.singlestatnames.find(row =>
          row.firstattributename.toLowerCase() === statRows[0])?.namepart?.partname);
        if ((!statOnly && !statRows.length) || prefix) {
          enhancementName = { label: 'Name', display: [prefix, enhancementTitle].filter(Boolean).join(' '),
            source: 'EnhancementNameStrat single stat or core name' };
        }
      }
      if (statRows.length >= 2) {
        for (const row of enhancementNaming.combinationstatnames) {
          const first = statRows.indexOf(row.firstattributename.toLowerCase());
          const second = statRows.findIndex((stat, index) =>
            index !== first && stat === row.secondattributename.toLowerCase());
          if (first < 0 || second < 0) continue;
          const remaining = statRows.find((_, index) => index !== first && index !== second);
          const single = enhancementNaming.singlestatnames.find(entry =>
            entry.firstattributename.toLowerCase() === remaining);
          const pairText = localized(row.namepart?.partname);
          const singleText = localized(single?.namepart?.partname);
          if (pairText && (statRows.length === 2 || singleText)) {
            enhancementName = { label: 'Name',
              display: (statRows.length === 2 ? [pairText, enhancementTitle] :
                [pairText, singleText, enhancementTitle]).filter(Boolean).join(' '),
              source: 'EnhancementNameStrat ordered stat combination and optional core title' };
          }
          break;
        }
      }
    }
    let heavyNameCandidate = null, heavyProjection = false;
    if (heavyContext && !disablesPrefixes && titles.length <= 1) {
      const strategy = heavyNaming.get(heavyContext.strategy?.match(/^inv_name_strategy'([^']+)'$/i)?.[1].toLowerCase());
      const parts = heavyContext.parts.map(part => part.toLowerCase());
      const barrels = parts.filter(part => /^part_barrel_0[12]$/.test(part));
      const uniqueBarrels = effectiveAspects.filter(({part,value}) =>
        /^part_(unique_)?barrel_/i.test(part) && value.titlepartlist?.length);
      const uniqueTitle = titles.length === 1 && titles[0].text && uniqueBarrels.length === 1 &&
        !barrels.length ? titles[0].text : null;
      if (strategy && (uniqueTitle || (!titles.length && barrels.length === 1))) {
        const barrel = barrels[0];
        const accessoryKeys = parts.filter(part => /^part_barrel_0[12]_/.test(part));
        let mods = accessoryKeys.map(part => part.match(new RegExp(`^${barrel}_([a-d])(?:x[a-d])?$`))?.[1]);
        const bodyKeys = parts.filter(part => part.startsWith('part_body_'));
        const body = bodyKeys.map(part => part.match(/^part_body_([a-d])$/)?.[1]).sort();
        const read = (ref, key, column) => {
          const rows = unique(ref)?.data?.filter(row => row.row_name.toLowerCase() === key);
          return rows?.length === 1 ? localized(rows[0].row_value?.[column]) : null;
        };
        let prefix = null;
        if (body.every(Boolean) && new Set(body).size === body.length) {
          heavyProjection = body.length === 4;if (heavyProjection) body.splice(2,1);
          const [a, b, c] = body;
          const row = body.slice(0, c ? 2 : 1).map(mod => `body_mod_${mod}`).join('.');
          prefix = a ? read(strategy.bodyprefixmodnamedatatable, row, c || b ? `mod${c || b}` : 'singleornomod') : '';
        }
        if (!uniqueTitle && accessoryKeys.length>2 && body.every(Boolean) &&
            accessoryKeys.every(k=>/^part_barrel_0[12]_[a-d](?:x[a-d])?$/.test(k))) {
          // Estimate naming slots only. Both accessory families contribute letters.
          const letters=accessoryKeys.map(k=>k.split('_')[3][0]).sort();
          mods=letters[0]===letters.at(-1)?[letters[0]]:[letters[0],letters.at(-1)];
          if(new Set(body).size<body.length)prefix='';
          heavyProjection=true;
        }
        if (uniqueTitle && body.every(Boolean) && new Set(body).size < body.length) {
          heavyProjection = true;
          prefix = '';
        }
        if (uniqueTitle) {
          heavyNameCandidate = {title: uniqueTitle, prefix};
        } else if (mods.every(Boolean) && new Set(mods).size === mods.length && mods.length <= 2) {
          mods.sort();
          const [first, second] = mods;
          const table = barrel.endsWith('1') ? strategy.barrelonemodnamedatatable : strategy.barreltwomodnamedatatable;
          const title = read(table, first ? `barrel_mod_${first}` : 'no_mod', second ? `mod${second}` : 'singleornomod');
          if (title) heavyNameCandidate = { title, prefix };
        }
      }
    }
    // Mixed heavy titles follow the last named barrel in the observed stacks.
    let barrelProjection=false;
    if(heavyContext && heavyNameCandidate?.prefix==null &&
       !(disablesPrefixes && titles.length===1)) {
      const source=effectiveAspects.filter(a=>/^part_(unique_)?barrel_/i.test(a.part)&&a.value.titlepartlist?.length).at(-1);
      const title=source?.value.titlepartlist.length===1 && titles.find(t=>t.ref.toLowerCase()===source.value.titlepartlist[0].toLowerCase())?.text;
      const body=heavyContext.localParts.filter(k=>/^part_body_[a-d]$/i.test(k)).map(k=>k.slice(-1).toLowerCase()).sort();
      let prefix='';
      if(body.length && new Set(body).size===body.length){
        if(body.length===4)body.splice(2,1);
        const strategy=heavyNaming.get(heavyContext.strategy?.match(/^inv_name_strategy'([^']+)'$/i)?.[1].toLowerCase());
        const key='body_mod_'+body[0]+(body.length===3?'.body_mod_'+body[1]:'');
        const rows=strategy && unique(strategy.bodyprefixmodnamedatatable)?.data?.filter(row=>row.row_name.toLowerCase()===key);
        prefix=rows?.length===1 ? localized(rows[0].row_value?.[body.length>1?'mod'+body.at(-1):'singleornomod']) : null;
      }
      if(title && prefix!=null){
        heavyNameCandidate={title:title.trim(),prefix};
        barrelProjection=heavyProjection=true;
      }
    }
    const partialTitle = (tiedBodies ? titles[0].text.trim() : null) || resolvedTitle || enhancementTitle || heavyNameCandidate?.title || null;
    const heavyName = heavyNameCandidate && heavyNameCandidate.prefix !== null ? {
      label: 'Name', display: [heavyNameCandidate.prefix, heavyNameCandidate.title].filter(Boolean).join(' '),
      source: 'Installed heavy ordnance barrel-slot and body-prefix tables',
    } : null;
    if (heavyName && heavyProjection) Object.assign(heavyName, {
      display:'≈'+heavyName.display, estimate:heavyName.display, resolution:'estimated', status:'unresolved',
      assumption:barrelProjection?'Uses the last named barrel and local body modifiers. Repeated modifiers may suppress the prefix.':'Uses sorted body slots and outer accessory letters. Repeated body modifiers may suppress the prefix.'
    });
    const winningTitleAspects = weaponTitle ? effectiveAspects.filter(({ value }) =>
      value.titlepartlist?.some(ref => ref.toLowerCase() === weaponTitle.ref.toLowerCase()) &&
      (aspectPriorities[value.selectionpriority ?? 'Default'] === aspectRank(weaponTitle))) : [];
    const bareWeaponName = weaponNaming && weaponTitle?.text && (!weaponNaming.requireUniqueTitle || titles.length === 1 || resolvedTitle) &&
      effectiveAspects.every(aspect => !aspect.unresolved.length) && winningTitleAspects.length > 0 &&
      (winningTitleAspects.every(({ value }) => [true, 'true'].includes(value.bdisableprefixes)) ||
        (!weaponNaming.requireUniqueTitle && titles.length > 1 && effectiveAspects.some(({value}) =>
          value.titlepartlist?.length && [true,'true'].includes(value.bdisableprefixes)))) ?
      { label: 'Name', display: weaponTitle.text, source: weaponTitle.ref } : null;
    const weaponName = nameInputs?.titles.length === 1 && weaponTitle?.text &&
      nameInputs.licensed.length === 1 && nameInputs.statPrefixes.length === 1 &&
      Object.keys(nameInputs.rawStatPoints).length === 2 &&
      nameInputs.licensed[0].text && !nameInputs.licensed[0].text.startsWith('-') && nameInputs.statPrefixes[0].text ? {
        label: 'Name',
        display: [nameInputs.licensed[0].text, nameInputs.statPrefixes[0].text, weaponTitle.text].join(' '),
        source: nameInputs.manufacturer + ' licensed-part and stat prefix tables',
      } : null;
    return { titles, partialTitle, stats, firmware, nameInputs, ...(heavyNameCandidate ? { heavyNameCandidate } : {}), properties: [
      ...(selectedFirmware ? [{ label:'Firmware', display:'≈'+selectedFirmware.name,
        resolution:'estimated', estimate:selectedFirmware.name, source:selectedFirmware.ref,
        value:null, status:'unresolved', assumption:'Estimated card label from distinct firmware order. Uses the first of two or the middle of a larger group. Equipped bonuses are unknown.' }] : []),
      ...(firmware.length === 1 && firmware[0].name ?
        [{ label: 'Firmware', display: firmware[0].name, source: firmware[0].ref }] : []),
      ...(grenadeName || bareWeaponName || weaponName || shieldName || classModName || enhancementName || heavyName || repkitName ?
        [grenadeName || bareWeaponName || weaponName || shieldName || classModName || enhancementName || heavyName || repkitName] : titles.length === 1 && titles[0].text && disablesPrefixes ?
        [{ label: 'Name', display: titles[0].text, source: titles[0].ref }] : []),
      ...(selectedRedText ? [{ label: 'Red text', display: selectedRedText.display, source: selectedRedText.ref }] :
        redText.length ? [{ label: 'Red text', display: 'Unresolved', status: 'unresolved',
          unresolved: ['Native red-text selection among candidate effects is unresolved'] }] : []),
    ] };
  };
}
module.exports = { makeTextResolver };


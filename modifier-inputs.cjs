// Extract candidate modifier inputs without assuming the engine's evaluation order.
function makeModifierReader(lookupTable) {
  return aspects => aspects.flatMap(({ part, value, unresolved }) =>
    [ { attributeeffects: value.attributeeffects, usemodebitmask: value.usemodebitmask },
      ...value.usemodeattributeeffects || [] ].flatMap(group =>
    (group.attributeeffects || []).map(effect => {
      const explicit = effect.modifiervalue?.datatablevalue;
      const template = value.attributeeffecttemplate?.modifiervalue?.datatablevalue;
      const templateEnabled = value.battributeeffecttemplateset === 'true' ||
        value.battributeeffecttemplateset === true;
      const explicitConstant = explicit?.datatable?.toLowerCase() === "gbx_ue_data_table'none'" &&
        !explicit.columnname && effect.modifiervalue?.constant != null && !effect.modifiervalue.attribute;
      const proposed = explicit && templateEnabled && template && !explicitConstant ?
        { ...explicit, ...template } : explicit;
      const turretProjectile = value.structtype === "Asset'/Script/OakGame.TurretWeaponAttributeEffectAspect'" &&
        effect.attributetomodify?.toLowerCase() === "attribute'weapon_projectile_per_shot'";
      const result = { ...(turretProjectile ? { turretProjectile } : {}), part, attribute: effect.attributetomodify ?? null,
        operation: effect.modifiertype ?? null, explicit: explicit ?? null,
        sourceAttribute: effect.modifiervalue?.attribute ?? null,
        ...(effect.modifiervalue?.postscale !== undefined ?
          { postScale: effect.modifiervalue.postscale } : {}),
        proposed: proposed ?? null, cookedValue: null, reasons: [...unresolved] };
      if (group.usemodebitmask !== undefined) result.useModeMask = Number(group.usemodebitmask);
      if (templateEnabled && template && explicit?.rowname !== proposed?.rowname) {
        result.reasons.push('Template row precedence requires runtime verification');
      }
      if (!result.operation) result.reasons.push('Default operation requires runtime verification');
      if (!proposed?.datatable || !proposed.columnname ||
          proposed.datatable.toLowerCase() === "gbx_ue_data_table'none'") {
        const { attribute, constant } = effect.modifiervalue || {};
        if ((!attribute || attribute.toLowerCase() === "attribute'none'") &&
            typeof constant === 'string' && constant.trim() && Number.isFinite(Number(constant))) {
          result.cookedValue = Number(constant);
          result.valueSource = 'constant';
        }
        if (result.valueSource || !proposed?.datatable ||
            proposed.datatable.toLowerCase() === "gbx_ue_data_table'none'") return result;
      }
      const lookup = lookupTable(proposed);
      const raw = lookup.value;
      if (lookup.status === 'found' && typeof raw === 'string' && raw.trim() && Number.isFinite(Number(raw))) {
        result.cookedValue = Number(raw);
        result.valueSource = 'table';
      } else {
        result.tableCell = lookup.status === 'found' ? 'non-scalar cell' : lookup.status;
        result.reasons.push(`Cooked table lookup: ${result.tableCell}`);
      }
      return result;
    })));
}
module.exports = { makeModifierReader };

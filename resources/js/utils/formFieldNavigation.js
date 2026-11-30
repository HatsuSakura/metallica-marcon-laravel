const inputs='input:not(:disabled):not([type="hidden"]),select:not(:disabled),textarea:not(:disabled)'
const controls=inputs+',button:not(:disabled),[tabindex]:not([tabindex="-1"])'

/** Resolve stable field metadata before names (e.g. ADR means the choice group, not its toggle). */
export function findFormField(root,path){
 if(!root)return null
 const tagged=[...root.querySelectorAll('[data-form-field]')].find(el=>el.dataset.formField===path)
 const named=root.elements?.namedItem(path)
 const candidates=named?(named.nodeType?[named]:Array.from(named)):[]
 const namedControl=candidates.find(el=>!el.matches(':disabled'))||candidates[0]
 const anchor=tagged||namedControl?.closest('.form-control, label')||namedControl
 if(!anchor)return null
 const control=anchor.matches(controls)?anchor:anchor.querySelector(inputs)||anchor.querySelector(controls)
 return {anchor,control:control||null}
}

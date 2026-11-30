// Laravel owns the rules; both missing-field guidance and checklist evaluate this contract.
const blank=value=>value==null || (typeof value==='string' && value.trim()==='')
const matches=(condition,row)=>{
 if(condition.all)return condition.all.every(c=>matches(c,row))
 const value=row[condition.field]
 if(value==null)return false
 return condition.in?condition.in.some(v=>String(v)===String(value)):String(value)===String(condition.value)
}
export function orderDraftRequiredFields(data,rules){
 if(!rules)return []
 const entries=new Map()
 const add=(path,complete)=>entries.set(path,{path,complete})
 for(const field of rules.header||[])add(field,!blank(data[field]))
 if(rules.at_least_one)add(rules.at_least_one[0],rules.at_least_one.some(key=>data[key]?.length>0))
 for(const key of ['items','holders'])for(const [index,row] of (data[key]||[]).entries())for(const rule of rules[key]||[]){
  if(rule.when && !matches(rule.when,row))continue
  for(const field of rule.fields||[])add(`${key}.${index}.${field}`,!blank(row[field]))
  if(rule.any)add(`${key}.${index}.${rule.missing_key}`,rule.any.some(field=>[true,1,'1'].includes(row[field])))
 }
 return [...entries.values()]
}
export const orderDraftMissingFields=(data,rules)=>orderDraftRequiredFields(data,rules).filter(entry=>!entry.complete).map(entry=>entry.path)

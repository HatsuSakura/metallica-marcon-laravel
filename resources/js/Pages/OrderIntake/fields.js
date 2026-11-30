export const headerFields = [
 ['customer_id','Cliente','customers'],['site_id','Sede di carico','sites'],['is_urgent','Urgenza','boolean'],['requested_at','Richiesta','date'],['expected_withdraw_at','Ritiro previsto','date'],['fixed_withdraw_at','Ritiro tassativo','date'],['notes','Note','text'],
]
export const itemFields = [
 ['description','Descrizione','text'],['cer_code_id','CER','cer_codes'],['is_bulk','Sfuso','boolean'],['holder_id','Contenitore','holders'],['holder_quantity','Quantità contenitori','integer'],['weight_declared','Peso dichiarato (kg)','number'],['warehouse_id','Magazzino','warehouses'],['custom_l_cm','Lunghezza (cm)','number'],['custom_w_cm','Larghezza (cm)','number'],['custom_h_cm','Altezza (cm)','number'],['adr_hp','HP','text'],['adr','ADR','boolean'],['adr_un_code','Codice UN','text'],['adr_lot_code','Lotto ADR','text'],['adr_volume','Volume ADR','number'],['is_adr_total','ADR totale','boolean'],['has_adr_total_exemption','Esenzione totale','boolean'],['has_adr_partial_exemption','Esenzione parziale','boolean'],
]
export const holderFields = [['holder_id','Contenitore','holders'],['filled_holders_count','Pieni','integer'],['empty_holders_count','Vuoti','integer'],['total_holders_count','Totale','integer']]
export const fieldLabel = key => [...headerFields,...itemFields,...holderFields].find(f=>f[0]===key)?.[1] || key
export const valueLabel = (key,value,references={}) => {
 if(value===null || value===undefined || value==='')return 'Non indicato'
 if(typeof value==='boolean')return value?'Sì':'No'
 const field=[...headerFields,...itemFields,...holderFields].find(f=>f[0]===key)
 const row=references[field?.[2]]?.find(r=>Number(r.id)===Number(value))
 return row ? (row.company_name || (row.code ? `${row.code} · ${row.description}` : row.name)) : String(value)
}

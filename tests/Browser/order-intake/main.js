import {createApp,h} from 'vue'
import {createInertiaApp} from '@inertiajs/vue3'
import {createStore} from 'vuex'
import Create from '../../../resources/js/Pages/Order/Create.vue'
import Edit from '../../../resources/js/Pages/Order/Edit.vue'
import Draft from '../../../resources/js/Pages/OrderIntake/Draft.vue'
import Submission from '../../../resources/js/Pages/OrderIntake/Submission.vue'
import Index from '../../../resources/js/Pages/OrderIntake/Index.vue'
import FontAwesomeIcon from '../../../resources/js/fontawesome.js'
import '../../../resources/css/tailwind.css'
import '../../../resources/css/theme-overrides.css'
window.route=(name,id)=>'/'+name+'/'+(typeof id==='object'?'':id||'')
window.errors=[];addEventListener('error',e=>window.errors.push(e.message));addEventListener('unhandledrejection',e=>window.errors.push(String(e.reason)))
const references={customers:[{id:1,company_name:'Rossi Recuperi Industriali S.r.l.'}],sites:[{id:1,customer_id:1,name:'Sede di carico'}],cer_codes:[{id:1,code:'170405',description:'Ferro e acciaio',is_active:true}],holders:[{id:2,name:'Bancale'}],warehouses:[{id:1,name:'Magazzino centrale'}]}
const item={client_row_ref:'material-a',description:'Scarti di lavorazione',holder_quantity:3,cer_code_id:null,holder_id:null,weight_declared:null}
if(new URLSearchParams(location.search).get('scenario')==='adr')Object.assign(item,{cer_code_id:1,is_bulk:false,holder_id:2,weight_declared:100,warehouse_id:1,adr:true,adr_hp:null,adr_un_code:null})
const props={references,draft:{id:1,version:1,order_id:null,status:'pending',payload:{customer_id:1,site_id:null,items:[item],holders:[]},validation:{missing_fields:['site_id','items.0.cer_code_id','items.0.weight_declared']},sources:[{source_reference:'source-mail-001',evidence:[{text:'Tre casse di scarti. Chiediamo conferma della data di ritiro.'}]}]},submission:{id:2,version:1,status:'pending',order_id:123,base_version:'base-7',sources:[{source_reference:'source-mail-003',evidence:[{text:'In realtà sono tre casse, e non sei.'}]}],groups:[{id:'a',status:'pending',changes:[{id:'a',operation:'update_item',target:{order_item_id:789},base:{holder_quantity:6},values:{holder_quantity:0},evidence:{text:'Non ritirare più questi barili.'}}]},{id:'b',status:'pending',changes:[{id:'b',operation:'add_item',values:{description:'Scarti',holder_quantity:3,cer_code_id:null,weight_declared:null}}]}]},current:{id:123,version:'current-9',legacy_code:'PMM_2611_0042',items:[{id:789,description:'Barili di rame',holder_quantity:6}]},filters:{tab:'drafts'},counts:{drafts:5,submissions:3},records:{data:[{id:1,customer:'Rossi Recuperi Industriali S.r.l.',status:'pending',missing:3,updated_at:'2026-11-30T12:00:00Z'}],total:1,current_page:1,last_page:1,links:[]}}
props.draft.sources[0].source_received_at='2026-11-25T10:42:00Z'
props.draft.payload.requested_at='2026-11-25 11:42:00'
props.user={id:1,name:'Operatore',surname:'Logistica',role:'logistic'}
props.requirements={header:['customer_id','site_id','is_urgent','requested_at','expected_withdraw_at'],items:[{fields:['cer_code_id','description','is_bulk','weight_declared','warehouse_id']},{when:{field:'is_bulk',value:false},fields:['holder_id','holder_quantity']},{when:{all:[{field:'holder_id',value:1},{field:'is_bulk',value:false}]},fields:['custom_l_cm','custom_w_cm','custom_h_cm']},{when:{field:'cer_code_id',in:[1]},fields:['adr_hp']},{when:{field:'adr',value:true},fields:['adr_un_code'],any:['is_adr_total','has_adr_total_exemption','has_adr_partial_exemption'],missing_key:'adr'}],holders:[{fields:['holder_id','filled_holders_count','empty_holders_count','total_holders_count']}],at_least_one:['items','holders']}
props.site={id:1,customer_id:1,name:'Sede di carico',address:'Via Esempio 10',notes:'Ingresso mezzi dal cancello laterale.',customer:{id:1,company_name:'Rossi Recuperi Industriali S.r.l.',legal_address:'Via Esempio 10',seller:{name:'Commerciale'}},internal_contacts:[],has_adr_consultant:true,timetables:[]}
props.customer=props.site.customer
props.cerList=references.cer_codes
references.cer_codes[0].is_dangerous=true
props.holders=references.holders;props.warehouses=references.warehouses
props.vehicles=[];props.trailers=[];props.drivers=[]
props.order={id:123,is_urgent:false,requested_at:'2026-11-30 10:00:00',expected_withdraw_at:'2026-12-01 10:00:00',fixed_withdraw_at:null,customer_id:1,site_id:1,notes:'Nota di prova'}
props.order_items=[{id:789,cer_code_id:1,holder_id:2,holder_quantity:3,is_bulk:0,description:'Scarti di lavorazione',weight_declared:100,warehouse_id:1,adr:0,adr_hp:'HP4'}]
props.order_holders=[]
const name=new URLSearchParams(location.search).get('page')||'Draft'
window.intakeFixturePage={component:name,props,url:location.pathname,version:null};
createInertiaApp({page:window.intakeFixturePage,resolve:n=>({Draft,Submission,Index,Create,Edit})[n],setup({el,App,props,plugin}){createApp({render:()=>h(App,props)}).use(plugin).use(createStore({actions:{'flash/queueMessage':()=>{}}})).component('font-awesome-icon',FontAwesomeIcon).mixin({methods:{route:window.route}}).mount(el)}})

import {ref,onMounted,onBeforeUnmount} from 'vue'
import axios from 'axios'
export function useIntakeUpdates(url, version) {
 const updated=ref(false);let timer;let running=false;let stopped=false
 async function check(){if(document.hidden||running||stopped)return;running=true;try{const {data}=await axios.get(url,{background:true,headers:{Accept:'application/json'}});const expected=typeof version==='function'?version():{version};if(Object.keys(expected).some(key=>String(data[key])!==String(expected[key])))updated.value=true}catch{/* Keep the form intact on connectivity/session loss. */}finally{running=false}}
 onMounted(()=>{timer=setInterval(check,15000)})
 onBeforeUnmount(()=>{stopped=true;clearInterval(timer)})
 return updated
}

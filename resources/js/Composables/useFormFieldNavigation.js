import {nextTick,onBeforeUnmount} from 'vue'
import {findFormField} from '@/utils/formFieldNavigation'

/** Reveal, focus and highlight a control without mutating its value or reloading the page. */
export function useFormFieldNavigation(root){
 let frame,timer,active,previousTabIndex,temporaryTabIndex=false,generation=0
 const clear=()=>{
  generation++;cancelAnimationFrame(frame);clearTimeout(timer)
  if(active){active.classList.remove('form-field-highlight');if(temporaryTabIndex){previousTabIndex===null?active.removeAttribute('tabindex'):active.setAttribute('tabindex',previousTabIndex)}}
  active=null;temporaryTabIndex=false
 }
 const focusField=async path=>{
  clear();const current=generation
  let field=findFormField(root.value,path)
  if(!field)return false
  for(let parent=field.anchor.parentElement;parent && parent!==root.value;parent=parent.parentElement)if(parent.tagName==='DETAILS')parent.open=true
  field.anchor.dispatchEvent(new Event('reveal-form-field',{bubbles:true}))
  await nextTick()
  if(current!==generation)return false
  field=findFormField(root.value,path)
  if(!field)return false
  active=field.anchor
  const focus=field.control||active
  if(!field.control){previousTabIndex=active.getAttribute('tabindex');temporaryTabIndex=true;active.setAttribute('tabindex','-1')}
  focus.focus({preventScroll:true})
  const reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches
  active.scrollIntoView({block:'center',inline:'nearest',behavior:reduced?'instant':'smooth'})
  const illuminate=()=>{
   if(current!==generation || !active?.isConnected)return
   active.classList.add('form-field-highlight')
   timer=setTimeout(clear,reduced?1400:2200)
  }
  if(reduced)illuminate()
  else {
   let last,stable=0,start
   const settled=time=>{
    if(current!==generation || !active?.isConnected)return
    start??=time;const top=active.getBoundingClientRect().top
    stable=last!==undefined && Math.abs(top-last)<1?stable+1:0;last=top
    if((time-start>120 && stable>=3)||time-start>1000)illuminate()
    else frame=requestAnimationFrame(settled)
   }
   frame=requestAnimationFrame(settled)
  }
  return true
 }
 onBeforeUnmount(clear)
 return {focusField}
}

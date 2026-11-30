import {build} from 'vite'
import vue from '@vitejs/plugin-vue'
import {fileURLToPath} from 'node:url'
const root=fileURLToPath(new URL('../../../',import.meta.url))
await build({configFile:false,root:fileURLToPath(new URL('.',import.meta.url)),plugins:[vue()],resolve:{alias:{'@':root+'resources/js'}},build:{outDir:process.argv[2]||'/tmp/mm-intake-browser-dist',emptyOutDir:true}})

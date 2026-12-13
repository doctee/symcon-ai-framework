'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const mk=()=>({dataset:{},children:[],append(...v){this.children.push(...v)},replaceChildren(){this.children=[]},setAttribute(){},addEventListener(){},contains(){return false}});
const code=fs.readFileSync(require('node:path').join(__dirname, '../shared/saef-active-lights/ActiveLights/lights.js'),'utf8');
const env={window:{},document:{createElement:mk},performance:{now:()=>0},setInterval:()=>1,clearInterval(){},clearTimeout(){}};
vm.runInNewContext(code,env);
const on={quality:'known',available:true,state:true},off={...on,state:false},unknown={...on,quality:'unknown',state:null},stale={...on,maxAgeSeconds:150,freshAt:400},supply='SUPPLY_OFF_V1';
const items=[['on',true,[on]],['group',true,[unknown,on]],['garden',true,[stale,off]],['reading',true,[{...unknown,supplyState:true}],supply],['readingOn',true,[{...on,supplyState:true}],supply],['off',true,[off]],['readonly',false,[on]],['inaccessible',true,[{...on,quality:'unavailable',available:false}]]].map(([key,canOff,members,operation])=>({label:key,key,canOff,members,operation}));
for(const instanceID of [101,102]){
 const model={instanceID,generatedAt:800,items,canOffAll:true},root=mk();
 const view=env.window.ActiveLightsView.mount(root,model,()=>{throw Error('unexpected command')});
 const keys=()=>root.children[0].children.map(b=>b.dataset.key);
 assert.deepEqual(keys(),['all','on','group','readingOn']);
 view.receive({kind:'snapshot',model:{...model,generatedAt:801,items:items.map(it=>({...it,members:[off]}))}});
 assert.deepEqual(keys(),['empty']);view.dispose();
}
console.log('PASS: both sites, ON/OFF/unknown/stale, group, measured supply, unavailable, display-only, refresh; no commands');

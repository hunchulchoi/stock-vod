const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync('wp-content/themes/stock-vod/assets/global.js','utf8').split('// RSS headlines')[1];
let requests=0;const news={dataset:{refresh:'1'},contains:()=>false,innerHTML:'loading'};
const doc={hidden:false,activeElement:null,querySelector:()=>news,addEventListener:(_e,fn)=>fn()};
vm.runInNewContext('// RSS headlines'+source,{document:doc,window:{svSettings:{apiBase:'/sv/v1/'}},setInterval:()=>{},fetch:async()=>{requests++;return {ok:true,json:async()=>({html:'fresh'})}}});
setTimeout(()=>{assert.equal(requests,1,'initial uncached news refresh must run after HTML render');assert.equal(news.innerHTML,'fresh');console.log('PASS initial cache-miss news refresh')},0);

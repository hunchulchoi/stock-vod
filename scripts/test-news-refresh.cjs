/** Execute the production refresh handler with a delayed network response. */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync('wp-content/themes/stock-vod/assets/global.js','utf8').split('// RSS headlines')[1];
(async()=>{
 let refresh,resolveFetch;
 const news={innerHTML:'original',contains:el=>el==='article-link'};
 const document={hidden:false,activeElement:null,querySelector:()=>news,addEventListener:(_event,handler)=>handler()};
 const context={document,window:{svSettings:{apiBase:'/sv/v1/'}},setInterval:fn=>{refresh=fn;},fetch:()=>new Promise(resolve=>{resolveFetch=resolve;})};
 vm.runInNewContext('// RSS headlines'+source,context);
 const pending=refresh();
 document.activeElement='article-link';
 resolveFetch({ok:true,json:async()=>({html:'updated'})});
 await pending;
 assert.equal(news.innerHTML,'original','response must preserve a link focused while request was pending');
 document.activeElement=null;
 const success=refresh();resolveFetch({ok:true,json:async()=>({html:'updated'})});await success;
 assert.equal(news.innerHTML,'updated');
 const failure=refresh();resolveFetch({ok:false});await failure;
 assert.equal(news.innerHTML,'updated','HTTP failure must preserve existing dated headlines');
 const hidden=refresh();document.hidden=true;resolveFetch({ok:true,json:async()=>({html:'background-update'})});await hidden;
 assert.equal(news.innerHTML,'updated','tab hidden while request was pending must not replace content');
 console.log('PASS delayed news response focus, success, HTTP failure, hidden-tab race');
})().catch(e=>{console.error(e);process.exitCode=1;});

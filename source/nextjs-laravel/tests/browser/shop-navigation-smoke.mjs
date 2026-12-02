// Real cancellation APIs and two isolated Chrome contexts; tagged local fixtures only.
import { spawn, spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import assert from 'node:assert/strict';

const base=process.env.FRONTEND_URL||'http://127.0.0.1:3000';
const chrome=process.env.CHROME_PATH||['C:/Program Files/Google/Chrome/Application/chrome.exe','/usr/bin/google-chrome','/usr/bin/chromium'].find(existsSync);
assert(chrome,'Chrome is required');
const docker=process.platform==='win32'?'docker.exe':'docker';
function fixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/discovery-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
fixture('create');
const record=JSON.parse(readFileSync('storage/logs/discovery-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-discovery-'));const port=19339;
const browser=spawn(chrome,['--headless=new','--no-first-run','--disable-background-networking',`--remote-debugging-port=${port}`,`--user-data-dir=${profile}`,'about:blank'],{windowsHide:true,stdio:'ignore'});
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));const clients=[];const tokens=[];
async function connect(id){
  const pages=await(await fetch(`http://127.0.0.1:${port}/json/list`)).json();const page=id==='browser'?await(await fetch(`http://127.0.0.1:${port}/json/version`)).json():pages.find(p=>p.id===id)||(id?null:pages.find(p=>p.type==='page'));assert(page,'Missing Chrome page');
  const socket=new WebSocket(page.webSocketDebuggerUrl);await new Promise((resolve,reject)=>{socket.onopen=resolve;socket.onerror=reject;});let seq=0;const pending=new Map();const errors=[];
  socket.onmessage=event=>{const msg=JSON.parse(event.data);if(msg.method==='Runtime.exceptionThrown')errors.push(msg.params.exceptionDetails);const entry=pending.get(msg.id);if(!entry)return;pending.delete(msg.id);clearTimeout(entry.timer);msg.error?entry.reject(Error(msg.error.message)):entry.resolve(msg.result);};
  const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;const timer=setTimeout(()=>{pending.delete(id);reject(Error('CDP timeout '+method));},20000);pending.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});
  const evaluate=async expression=>{const result=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(result.exceptionDetails)throw Error(result.exceptionDetails.exception?.description||result.exceptionDetails.text);return result.result.value;};
  const wait=async(expression,ms=18000)=>{const until=Date.now()+ms;while(Date.now()<until){if(await evaluate(expression))return;await pause(100);}throw Error('UI timeout '+expression);};
  const client={socket,send,evaluate,wait,errors};clients.push(client);if(id!=='browser'){await send('Page.enable');await send('Runtime.enable');}return client;
}
async function login(name){const res=await fetch(base+'/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify({email:record.users[name].email,password:record.password})});const body=await res.json();assert(res.ok&&body.success);tokens.push(body.data.access_token);return body.data;}
async function openActor(control,name,path){const context=await control.send('Target.createBrowserContext');const target=await control.send('Target.createTarget',{url:'about:blank',browserContextId:context.browserContextId});const c=await connect(target.targetId);const session=await login(name);await c.send('Page.addScriptToEvaluateOnNewDocument',{source:`localStorage.setItem('reloop_access_token',${JSON.stringify(session.access_token)});localStorage.setItem('reloop_user',${JSON.stringify(JSON.stringify(session.user))});`});await c.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});await c.send('Page.navigate',{url:base+path});return {client:c,session};}
const article=id=>`[...document.querySelectorAll('article')].find(e=>e.textContent.includes(${JSON.stringify(id)}))`;
async function api(actor,path,body){const response=await fetch(base+'/api'+path,{method:body?'POST':'GET',headers:{Accept:'application/json','Content-Type':'application/json',Authorization:'Bearer '+actor.session.access_token},...(body?{body:JSON.stringify(body)}:{})});const result=await response.json();assert(response.ok,result.message);return result.data;}
async function fill(client,selector,value){await client.evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});Object.getOwnPropertyDescriptor(e.tagName==='SELECT'?HTMLSelectElement.prototype:e.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:HTMLInputElement.prototype,'value').set.call(e,${JSON.stringify(value)});e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));})()`);}
async function clickText(client,root,text){await client.evaluate(`[...(${root}).querySelectorAll('button')].find(b=>b.textContent.trim()===${JSON.stringify(text)}).click()`);}
try {
 for(let attempt=0;attempt<100;attempt++){try{await fetch('http://127.0.0.1:'+port+'/json/list');break;}catch{await pause(100);}}
 const control=await connect('browser');const buyer=await openActor(control,'buyer','/');const c=buyer.client;
 await c.send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
 await c.wait('document.querySelectorAll(".home-latest .retail-product").length===4&&document.querySelectorAll(".home-story").length===3');
 assert.equal(await c.evaluate('document.querySelectorAll(".store-filter-sidebar").length'),0);
 assert.equal(await c.evaluate('document.querySelectorAll(".primary-navigation>a,.primary-navigation>details").length'),5);
 assert.equal(await c.evaluate('document.querySelectorAll(".home-category-grid>a").length'),6);
 await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(r=>writeFileSync('storage/logs/reloop-home-new-desktop.png',Buffer.from(r.data,'base64')));
 await c.evaluate('document.querySelector(".store-departments summary").click()');await c.wait('document.querySelector(".store-departments").open&&document.querySelectorAll(".shop-mega-brands>div>a").length>0');
 assert(await c.evaluate('(()=>{const e=document.querySelector(".shop-mega-all"),r=e.getBoundingClientRect();return e.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));})()'),'Mega menu covered by another layer');
 await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false}).then(r=>writeFileSync('storage/logs/reloop-mega-menu-desktop.png',Buffer.from(r.data,'base64')));
 await c.evaluate('document.querySelector(".shop-mega-brands>div>a").click()');await c.wait('location.pathname==="/shop"&&location.search.includes("brand=")&&document.querySelectorAll(".retail-product").length>0');
 assert(await c.evaluate('new URLSearchParams(location.search).get("category")==="phone"'));assert(await c.evaluate('!document.querySelector(".store-departments").open'));
 await fill(c,'select[aria-label="Sắp xếp sản phẩm"]','price-asc');await c.wait('location.search.includes("sort=price-asc")');await c.send('Page.reload');await c.wait('document.querySelectorAll(".retail-product").length>0&&[...document.querySelectorAll("select")].find(e=>e.getAttribute("aria-label")==="Sắp xếp sản phẩm").value==="price-asc"');
 let prices=await c.evaluate('[...document.querySelectorAll(".retail-product-price")].map(e=>Number(e.textContent.replace(/[^0-9]/g,"")))');assert.deepEqual(prices,[...prices].sort((a,b)=>a-b));console.log('PASS distinct home/shop, compact five-item nav, functional category/brand mega menu and persisted sorting');
 await c.send('Page.navigate',{url:base+'/shop'});await c.wait('document.querySelectorAll(".retail-product").length>=2');
 await fill(c,'select[aria-label="Lọc mức giá"]','under5');await c.wait('location.search.includes("price=under5")');await c.wait('!!document.querySelector(".store-catalog-empty")||document.querySelectorAll(".retail-product").length>0');
 prices=await c.evaluate('[...document.querySelectorAll(".retail-product-price")].map(e=>Number(e.textContent.replace(/[^0-9]/g,"")))');assert(prices.every(v=>v<5000000));
 await c.send('Page.navigate',{url:base+'/shop?category=phone&brand=Apple&price=from5&sort=price-asc'});await c.wait('document.querySelectorAll(".retail-product").length>=2');
 prices=await c.evaluate('[...document.querySelectorAll(".retail-product-price")].map(e=>Number(e.textContent.replace(/[^0-9]/g,"")))');assert(prices.every(v=>v>=5000000&&v<10000000));assert(await c.evaluate('[...document.querySelectorAll(".retail-product-model")].every(e=>e.textContent.includes("Apple"))'));
 await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(r=>writeFileSync('storage/logs/reloop-shop-new-desktop.png',Buffer.from(r.data,'base64')));
 await fill(c,'#site-search','iPhone');await c.evaluate('document.querySelector(".store-search").requestSubmit()');await c.wait('location.pathname==="/shop"&&location.search.includes("q=iPhone")&&document.querySelectorAll(".retail-product").length>0');
 assert(await c.evaluate('[...document.querySelectorAll(".retail-product h3")].every(e=>e.textContent.toLowerCase().includes("iphone"))'));
 await c.send('Page.navigate',{url:base+'/?category=laptop'});await c.wait('location.pathname==="/shop"&&location.search.includes("category=laptop")&&document.querySelectorAll(".retail-product").length>0');console.log('PASS real price/brand/deep-link filters, header search and legacy category link migration');
 for(const width of [320,390,768,1024]){
  await c.send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<500});
  for(const path of ['/','/shop']){await c.send('Page.navigate',{url:base+path});await c.wait('document.querySelectorAll(".retail-product").length>0');await pause(200);assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Overflow '+path+' '+width);}
  await c.evaluate('document.querySelector(".store-departments summary").click()');await c.wait('document.querySelector(".store-departments").open');assert(await c.evaluate('(()=>{const r=document.querySelector(".shop-mega-panel").getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1&&document.documentElement.scrollWidth<=innerWidth+1;})()'),'Menu overflow '+width);
  await c.evaluate('document.getElementById("shop-tab-laptop").dispatchEvent(new KeyboardEvent("keydown",{key:"ArrowDown",bubbles:true}))');assert(await c.evaluate('document.getElementById("shop-tab-tablet").getAttribute("aria-selected")==="true"'));
  await c.evaluate('document.dispatchEvent(new KeyboardEvent("keydown",{key:"Escape",bubbles:true}))');await c.wait('!document.querySelector(".store-departments").open');
  for(const index of [0,1]){await c.evaluate('[...document.querySelectorAll(".primary-submenu summary")]['+index+'].click()');await c.wait('[...document.querySelectorAll(".primary-submenu")]['+index+'].open');assert(await c.evaluate('(()=>{const r=[...document.querySelectorAll(".primary-submenu>div")]['+index+'].getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;})()'),'Secondary nav overflow '+width);await c.evaluate('document.dispatchEvent(new KeyboardEvent("keydown",{key:"Escape",bubbles:true}))');}
 }
 await c.send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await c.send('Page.navigate',{url:base+'/shop'});await c.wait('document.querySelectorAll(".retail-product").length>=2');
 await c.evaluate('document.querySelector(".store-catalog-mobile-filter summary").click()');await fill(c,'.store-catalog-mobile-filter select[aria-label="Lọc thương hiệu"]','Apple');await c.wait('location.search.includes("brand=Apple")');assert(await c.evaluate('document.querySelector(".store-catalog-mobile-filter").open'));
 await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(r=>writeFileSync('storage/logs/reloop-shop-new-mobile.png',Buffer.from(r.data,'base64')));
 await c.send('Page.navigate',{url:base+'/'});await c.wait('document.querySelectorAll(".home-story").length===3');await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(r=>writeFileSync('storage/logs/reloop-home-new-mobile.png',Buffer.from(r.data,'base64')));
 for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));console.log('PASS mobile/tablet menu geometry, keyboard category navigation, Escape, mobile filters and no browser exceptions');
} finally {
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  try{const list=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const ids=list.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email)).map(message=>message.ID);if(ids.length)await fetch('http://127.0.0.1:8025/api/v1/messages',{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({IDs:ids})});}catch{}
  for(const client of clients)client.socket.close();browser.kill();fixture('cleanup');
}

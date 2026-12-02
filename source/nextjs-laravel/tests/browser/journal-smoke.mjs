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
const profile=mkdtempSync(join(tmpdir(),'reloop-discovery-'));const port=19338;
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
async function newsletterLink(action){
 const mailbox=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();
 const expected=action==='confirm'?'Xác nhận đăng ký':'Chào mừng';
 const message=mailbox.messages.find(m=>m.To.some(t=>t.Address===record.users.buyer.email)&&m.Subject.includes(expected));assert(message,'Expected actual SMTP journal message');
 const full=await(await fetch('http://127.0.0.1:8025/api/v1/message/'+message.ID)).json();const match=(full.HTML||full.Text||'').match(new RegExp('/newsletter/'+action+'\\?token=[a-f0-9]{64}'));assert(match,'Missing journal action link');return match[0];
}
try {
 for(let attempt=0;attempt<100;attempt++){try{await fetch('http://127.0.0.1:'+port+'/json/list');break;}catch{await pause(100);}}
 const control=await connect('browser');const buyer=await openActor(control,'buyer','/advice');const c=buyer.client;
 await c.send('Emulation.setDeviceMetricsOverride',{width:1440,height:1040,deviceScaleFactor:1,mobile:false});
 await c.wait('document.querySelectorAll(".advice-card").length===6');
 assert(await c.evaluate('document.querySelector(".advice-hero img").complete&&document.querySelector(".advice-hero img").naturalWidth>0'));
 assert.equal(await c.evaluate('document.querySelectorAll(".journal-category").length'),4);
 await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(r=>writeFileSync('storage/logs/reloop-journal-desktop.png',Buffer.from(r.data,'base64')));
 await clickText(c,'document','Laptop & máy tính bảng');await c.wait('document.querySelectorAll(".advice-card").length===2');
 await fill(c,'.journal-search input','phụ kiện');await c.wait('document.querySelectorAll(".advice-card").length===1');
 await clickText(c,'document','Xóa bộ lọc ×');await c.wait('document.querySelectorAll(".advice-card").length===6');
 await clickText(c,'document','A – Z');assert(await c.evaluate('location.search.includes("sort=az")'));
 await clickText(c,'document','Xem thêm bài viết (2)');assert.equal(await c.evaluate('document.querySelectorAll(".advice-card").length'),8);
 const titles=await c.evaluate('[...document.querySelectorAll(".advice-card h2")].map(e=>e.textContent)');assert.deepEqual(titles,[...titles].sort((a,b)=>a.localeCompare(b,'vi')));
 await c.evaluate('document.querySelector(".journal-tags button").click()');await c.wait('!!document.querySelector(".journal-active-filters")');assert((await c.evaluate('document.querySelectorAll(".advice-card").length'))>0);
 await clickText(c,'document','Xóa bộ lọc ×');console.log('PASS category tree, article search, tags, A-Z sort, load more and local photos');
 await fill(c,'.journal-quick-signup input',record.users.buyer.email);await clickText(c,'document','Đăng ký email ↓');await c.wait('document.querySelector(".journal-newsletter [name=email]").value==='+JSON.stringify(record.users.buyer.email));await c.evaluate('document.querySelector(".journal-newsletter [name=consent]").click()');await clickText(c,'document','Đăng ký nhận bài');await c.wait('document.querySelector(".journal-newsletter")?.textContent.includes("Kiểm tra email")');
 const admin=await openActor(control,'admin','/admin/newsletter');const a=admin.client;await a.wait('document.querySelector("main")?.textContent.includes("Đăng ký ReLoop Journal")');
 const find=async()=>{const d=await api(admin,'/admin/newsletter?q='+encodeURIComponent(record.users.buyer.email));assert.equal(d.total,1);return d.data[0];};assert.equal((await find()).status,'PENDING');
 const confirm=await newsletterLink('confirm');await c.send('Page.navigate',{url:base+confirm});await c.wait('!![...document.querySelectorAll("button")].find(b=>b.textContent==="Xác nhận đăng ký"&&!b.disabled)');assert.equal((await find()).status,'PENDING');await clickText(c,'document','Xác nhận đăng ký');await c.wait('document.body.innerText.includes("Bạn đã đăng ký thành công")');assert.equal((await find()).status,'ACTIVE');
 const cancel=await newsletterLink('unsubscribe');await c.send('Page.navigate',{url:base+cancel});await c.wait('!![...document.querySelectorAll("button")].find(b=>b.textContent==="Xác nhận hủy đăng ký"&&!b.disabled)');assert.equal((await find()).status,'ACTIVE');await clickText(c,'document','Xác nhận hủy đăng ký');await c.wait('document.querySelector("h1")?.textContent==="Đã hủy đăng ký"');assert.equal((await find()).status,'UNSUBSCRIBED');console.log('PASS actual SMTP confirmation, explicit consent, admin subscriber list and unsubscribe');
 await c.send('Page.navigate',{url:base+'/compare'});await c.wait('document.querySelectorAll(".compare-picker-grid article").length>=2');assert(await c.evaluate('document.querySelector(".compare-empty h2").textContent.includes("phân vân")'));
 await c.evaluate('document.querySelector(".compare-picker-grid article button").click()');await c.wait('document.querySelectorAll(".comparison-table thead th").length===2');assert(await c.evaluate('document.querySelector(".compare-empty h2").textContent.includes("Thêm một máy nữa")'));
 await c.evaluate('[...document.querySelectorAll(".compare-picker-grid article button")].find(b=>!b.disabled).click()');await c.wait('document.querySelectorAll(".comparison-table thead th").length===3');
 await c.evaluate('document.querySelector(".compare-toolbar input[type=checkbox]").click()');await c.wait('document.querySelectorAll(".comparison-table tbody tr.compare-difference").length===1');assert.equal(await c.evaluate('document.querySelectorAll(".comparison-table tbody tr").length'),1);
 await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(r=>writeFileSync('storage/logs/reloop-comparison-desktop.png',Buffer.from(r.data,'base64')));console.log('PASS empty/one/two-device comparison, live catalog picker and differences filter');
 for(const path of ['/advice','/advice/doc-ho-so-may-cu','/compare','/newsletter/confirm']){await c.send('Page.navigate',{url:base+path});await c.wait('!!document.querySelector("main")');await pause(350);for(const width of [320,390]){await c.send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:true});await pause(100);assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Overflow '+path+' '+width);}}
 await c.send('Page.navigate',{url:base+'/advice'});await c.wait('document.querySelectorAll(".advice-card").length===6');await clickText(c,'document','Danh mục & bộ lọc bài viết +');await c.wait('document.querySelector(".journal-sidebar").classList.contains("filters-open")');await clickText(c,'document','Thu gọn danh mục & bộ lọc');await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(r=>writeFileSync('storage/logs/reloop-journal-mobile.png',Buffer.from(r.data,'base64')));
 for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));console.log('PASS 320/390px pages without overflow or uncaught browser exceptions');
} finally {
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  try{const list=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const ids=list.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email)).map(message=>message.ID);if(ids.length)await fetch('http://127.0.0.1:8025/api/v1/messages',{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({IDs:ids})});}catch{}
  for(const client of clients)client.socket.close();browser.kill();fixture('cleanup');
}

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
function fixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/checkout-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
fixture('create');payoutFixture('create');
const record=JSON.parse(readFileSync('storage/logs/checkout-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-checkout-'));const port=19343;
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

function payoutFixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/payout-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
try {
  for(let attempt=0;attempt<100;attempt++){try{await fetch('http://127.0.0.1:'+port+'/json/list');break;}catch{await pause(100);}}
  const control=await connect('browser');const buyer=await openActor(control,'buyer','/trade-in/requests/'+record.payout_trade_id);const c=buyer.client;
  await c.wait('document.body.innerText.includes("Thêm tài khoản nhận tiền")');await clickText(c,'document','Thêm tài khoản nhận tiền');
  await c.wait('document.querySelector("select[name=payout_bank_bin]")?.options.length>1');await fill(c,'select[name=payout_bank_bin]','970436');await fill(c,'input[name=payout_account_number]','1234567890');await fill(c,'input[name=payout_account_name]','TEST SELLER');
  await c.evaluate('document.querySelector("input[name=payout_recipient_confirmed]").click()');await pause(150);await clickText(c,'document','Lưu tài khoản nhận tiền');await c.wait('document.body.innerText.includes("Đã lưu tài khoản nhận tiền bạn xác nhận")');
  await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-seller-bank-details.png',Buffer.from(result.data,'base64')));
  await c.evaluate('[...document.querySelectorAll("button")].find(button=>button.innerText.startsWith("Đồng ý bán với giá")).click()');await clickText(c,'document','Xác nhận bán');await c.wait('document.querySelector(".seller-payout-status")?.innerText.includes("Chờ chi trả")');
  let seller=await api(buyer,'/buyer/trade-in/'+record.payout_trade_id+'/payout');assert.equal(seller.payout.status,'PENDING');const payoutId=seller.payout.payout_id;
  const admin=await openActor(control,'admin','/admin/payouts');const a=admin.client;await a.wait('!![...document.querySelectorAll(".admin-table tbody tr")].find(row=>row.innerText.includes('+JSON.stringify(record.suffix)+'))');
  await a.evaluate('[...document.querySelectorAll(".admin-table tbody tr")].find(row=>row.innerText.includes('+JSON.stringify(record.suffix)+')).querySelector("button").click()');await a.wait('!!document.querySelector("input[name=confirmed]")');
  assert(await a.evaluate('document.querySelector(".admin-drawer").innerText.includes("TEST SELLER")'));await a.evaluate('document.querySelector("input[name=confirmed]").click()');await clickText(a,'document','Khóa người nhận & tạo VietQR');await a.wait('!!document.querySelector(".payout-qr-panel img")');
  const detail=await api(admin,'/admin/payouts/'+payoutId);assert.equal(detail.payout.status,'PROCESSING');assert(detail.qr_code.includes('970436'));assert(detail.qr_code.includes('1234567890'));assert(detail.qr_code.includes('8000000'));assert(detail.qr_code.includes(detail.transfer_reference));
  await c.wait('document.querySelector(".seller-payout-status")?.innerText.includes("đang thực hiện chuyển khoản")');assert(!await c.evaluate('[...document.querySelectorAll("button")].some(button=>button.innerText==="Thay đổi tài khoản nhận tiền")'));
  for(const width of [320,390]){await a.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});await pause(100);assert(await a.evaluate('document.documentElement.scrollWidth<=innerWidth+1 && document.querySelector(".admin-drawer").scrollWidth<=document.querySelector(".admin-drawer").clientWidth+1'));}
  await a.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});await a.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-payout-qr-admin.png',Buffer.from(result.data,'base64')));
  console.log('PASS seller bank form, accepted quote, admin locks payee, correct outgoing VietQR, locked seller edits and mobile drawer');
  // Record a simulated operator confirmation only for this tagged fake trade; no bank transfer is made.
  await fill(a,'input[name=payment_reference]','TEST-PAYOUT-'+record.suffix);await fill(a,'input[name=serial_number]','TEST-C2B-'+record.suffix);await a.evaluate('document.querySelector("input[name=recipient_confirmed]").click();document.querySelector("input[name=transfer_confirmed]").click()');await clickText(a,'document','Ghi nhận chi trả & nhập kho');
  await a.wait('!document.querySelector(".admin-drawer") && document.body.innerText.includes("Đã ghi nhận khoản chi được đối soát")');
  await c.wait('document.querySelector(".seller-payout-status")?.innerText.includes("Đã đối soát chi trả")');seller=await api(buyer,'/buyer/trade-in/'+record.payout_trade_id+'/payout');assert.equal(seller.payout.status,'PAID_OUT');assert.equal(seller.payout.payment_reference,'TEST-PAYOUT-'+record.suffix);
  const paid=await api(admin,'/admin/payouts/'+payoutId);assert(paid.payout.device_unit_id);assert.equal(paid.qr_code,null);
  const mail=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const own=mail.messages.filter(item=>item.To.some(to=>to.Address===record.users.buyer.email));assert.equal(own.length,2,'Accepted offer and payout receipt reach local SMTP');
  for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));
  console.log('PASS tagged simulated reconciliation, inventory once, seller paid status and 2 local emails; no real money transferred');
} finally {
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  try {const list=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const ids=list.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email)).map(message=>message.ID);if(ids.length)await fetch('http://127.0.0.1:8025/api/v1/messages',{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({IDs:ids})});}catch{}
  for(const client of clients)client.socket.close();browser.kill();payoutFixture('cleanup');fixture('cleanup');
}

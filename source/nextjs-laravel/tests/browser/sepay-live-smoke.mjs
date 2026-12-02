// SePay Live UI only: never sends bank transfers or forged Live receipts.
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
fixture('create');
const record=JSON.parse(readFileSync('storage/logs/checkout-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-checkout-'));const port=19341;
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

function auditFixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/sepay-ui-event.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
try {
  for(let attempt=0;attempt<100;attempt++){try{await fetch('http://127.0.0.1:'+port+'/json/list');break;}catch{await pause(100);}}
  const control=await connect('browser');const buyer=await openActor(control,'buyer','/');const c=buyer.client;
  const options=await api(buyer,'/checkout/options');assert(!options.payment_methods.some(m=>m.code==='SANDBOX'));let orderId;
  if(options.payment_methods.some(m=>m.code==='BANKING')) {
  await api(buyer,'/buyer/cart/add',{listing_id:record.listings.qr});
  await c.send('Page.navigate',{url:base+'/checkout?items='+record.listings.qr});await c.wait('!!document.querySelector("input[value=BANKING]")');await c.evaluate('document.querySelector("input[value=STANDARD]").click()');
  assert(!await c.evaluate('!!document.querySelector("input[value=SANDBOX]")'));
  for(const [field,value] of Object.entries({recipient_name:'Người nhận kiểm thử',recipient_phone:'0901234567',contact_email:record.users.buyer.email,province:'Hà Nội',ward:'Ba Đình',street_address:'12 Đường kiểm thử',customer_note:'Kiểm tra QR Live, không chuyển tiền'}))await fill(c,'[name='+field+']',value);
  await c.evaluate('document.querySelector("input[value=BANKING]").click()');await pause(150);
  await c.wait('document.querySelector(".checkout-place-order")?.disabled===false');await clickText(c,'document','Kiểm tra đơn hàng');await c.wait('document.body.innerText.includes("Kiểm tra trước khi đặt hàng")');
  await c.evaluate('document.querySelector("form.checkout-layout").requestSubmit()');
  await c.wait('location.pathname.startsWith("/orders/") && !!document.querySelector(".payment-qr")');
  orderId=await c.evaluate('location.pathname.split("/").pop()');const payment=await api(buyer,'/buyer/orders/'+orderId+'/pay',{});
  assert.equal(payment.is_sandbox,false);assert.equal(payment.automatic_confirmation,true);assert.equal(payment.bank.name,'TPBank');
  assert.equal(payment.bank.bin,'970423');assert(payment.bank.account.endsWith('6421'));assert(payment.bank.account_name);
  assert(payment.qr_code.includes(payment.bank.account));assert(payment.qr_code.includes(payment.transfer_reference));assert(payment.qr_code.includes(String(payment.amount)));
  const text=await c.evaluate('document.body.innerText');assert(text.includes('CHUYỂN KHOẢN THẬT'));assert(text.includes(payment.bank.account_name));assert(text.includes('SePay tự xác nhận'));assert(!text.includes('Mô phỏng thanh toán thành công'));
  assert.equal((await api(buyer,'/buyer/orders/'+orderId)).status,'PENDING_PAYMENT');
  await clickText(c,'document','Sao chép nội dung');await c.wait('document.body.innerText.includes("Đã sao chép nội dung chuyển khoản") || document.body.innerText.includes("Chưa sao chép được")');
  for(const width of [320,390]){await c.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});await pause(100);assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1'));}
  await c.send('Page.bringToFront');await c.send('Network.enable');
  let automaticPolls=0;
  const observe=event=>{const message=JSON.parse(event.data);if(message.method==='Network.requestWillBeSent'&&message.params.request.method==='GET'&&new URL(message.params.request.url).pathname==='/api/buyer/orders/'+orderId)automaticPolls++;};
  c.socket.addEventListener('message',observe);await pause(6500);c.socket.removeEventListener('message',observe);
  assert(automaticPolls>=1,'Pending order must poll backend without clicking refresh');
  assert.equal((await api(buyer,'/buyer/orders/'+orderId)).status,'PENDING_PAYMENT');
  console.log('PASS Live checkout, correct bank QR/amount/memo, automatic payment polling and mobile 320/390; no money transferred');
  } else { assert(options.payment_methods.some(m=>m.code==='COD'));console.log('PASS paused Live checkout hides new bank QR and preserves COD'); }
  const unauthorized=await fetch(base+'/api/admin/payments/sepay',{headers:{Accept:'application/json',Authorization:'Bearer '+buyer.session.access_token}});assert.equal(unauthorized.status,403);
  auditFixture('create');const admin=await openActor(control,'admin','/admin/payments?mode=test&q=TEST-UI-'+record.suffix);const a=admin.client;
  await a.wait('!!document.querySelector(".admin-table tbody tr")');assert(await a.evaluate('document.body.innerText.includes("Sai số tiền")'));
  await clickText(a,'document','Chi tiết');await a.wait('!!document.querySelector("textarea[name=note]")');await fill(a,'textarea[name=note]','Browser Test mode: đã kiểm tra bản ghi giả, không phát sinh tiền thật.');await pause(150);await clickText(a,'document','Ghi nhận đã kiểm tra');
  await a.wait('!document.querySelector("[role=dialog]") && document.body.innerText.includes("Đã kiểm tra")');
  if(orderId)assert.equal((await api(buyer,'/buyer/orders/'+orderId)).status,'PENDING_PAYMENT');
  await a.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-sepay-admin.png',Buffer.from(result.data,'base64')));
  for(const width of [320,390]){await a.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});await pause(100);assert(await a.evaluate('document.documentElement.scrollWidth<=innerWidth+1'));}
  console.log('PASS admin audit search, Test mode review with no payment changes, role protection and mobile 320/390');
  for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));
  console.log('PASS no uncaught browser errors');
} finally {
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  try {const list=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const ids=list.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email)).map(message=>message.ID);if(ids.length)await fetch('http://127.0.0.1:8025/api/v1/messages',{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({IDs:ids})});}catch{}
  for(const client of clients)client.socket.close();browser.kill();auditFixture('cleanup');fixture('cleanup');
}

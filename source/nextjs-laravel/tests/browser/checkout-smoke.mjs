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
fixture('create');
const record=JSON.parse(readFileSync('storage/logs/checkout-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-checkout-'));const port=19336;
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
  for(let attempt=0;attempt<100;attempt++){try{await fetch(`http://127.0.0.1:${port}/json/list`);break;}catch{await pause(100);}}
  const control=await connect('browser'); const buyer=await openActor(control,'buyer','/'); const c=buyer.client;
  await c.wait('!!document.querySelector("#site-search")');
  await fill(c,'#site-search',record.suffix); await c.evaluate('document.querySelector("form[role=search]").requestSubmit()');
  await c.wait('location.pathname === "/search" && document.querySelector(".store-catalog-toolbar")?.textContent.includes("2 sản phẩm")');
  assert(!await c.evaluate('!!document.querySelector(".store-hero")')); console.log('PASS header search navigates to visible results without homepage hero');
  await fill(c,'#site-search','no-matching-device-'+record.suffix); await c.evaluate('document.querySelector("form[role=search]").requestSubmit()');
  await c.wait('document.querySelector(".store-catalog-toolbar")?.textContent.includes("0 sản phẩm")');
  console.log('PASS search handles no results and repeat submissions');
  async function checkout(name,method) {
    await api(buyer,'/buyer/cart/add',{listing_id:record.listings[name]});
    await c.send('Page.navigate',{url:base+'/checkout?items='+record.listings[name]}); await c.wait('!!document.querySelector("input[name=recipient_name]")');await c.evaluate('document.querySelector("input[value=STANDARD]").click()');
    assert.equal(await c.evaluate('document.querySelector("form.checkout-layout").checkValidity()'),false);
    for(const [field,value] of Object.entries({recipient_name:'Người nhận kiểm thử',recipient_phone:'0901234567',contact_email:record.users.buyer.email,province:'Hà Nội',ward:'Ba Đình',street_address:'12 Đường kiểm thử',customer_note:'Gọi trước khi giao máy'})) await fill(c,`[name=${field}]`,value);
    if(method==='SANDBOX') await c.evaluate('document.querySelector("input[value=SANDBOX]").click()');
    if(name==='qr'){await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-checkout-desktop.png',Buffer.from(result.data,'base64')));}
    await c.wait('document.querySelector(".checkout-place-order")?.disabled===false');await clickText(c,'document','Kiểm tra đơn hàng'); await c.wait('document.body.innerText.includes("Kiểm tra trước khi đặt hàng")');
    assert(await c.evaluate('document.body.innerText.includes("12 Đường kiểm thử")'));
    await c.evaluate('document.querySelector("form.checkout-layout").requestSubmit();document.querySelector("form.checkout-layout").requestSubmit()');
    await c.wait('location.pathname.startsWith("/orders/") && document.body.innerText.includes("Mã đơn:")');
    return await c.evaluate('location.pathname.split("/").pop()');
  }
  const qrOrder=await checkout('qr','SANDBOX'); await c.wait('!!document.querySelector(".payment-qr")');
  const order=await api(buyer,'/buyer/orders/'+qrOrder); assert.equal(Number(order.total_amount),8930000);assert.equal(order.shipping_address.ward,'Ba Đình');assert.equal(order.contact_email,record.users.buyer.email);
  const transaction=order.payments[0].transactions[0].transaction_id;
  await c.send('Page.reload');await c.wait('!!document.querySelector(".payment-qr")');
  const resumed=await api(buyer,'/buyer/orders/'+qrOrder);assert.equal(resumed.payments[0].transactions.length,1);assert.equal(resumed.payments[0].transactions[0].transaction_id,transaction);
  console.log('PASS validated address/email, review, server shipping fee, double-submit guard and resumable QR');
  for(const width of [320,390]){await c.send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:true});await pause(200);assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1'));}
  await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-checkout-qr-mobile.png',Buffer.from(result.data,'base64')));
  await clickText(c,'document','Mô phỏng thanh toán thành công');await c.wait('document.body.innerText.includes("Thanh toán đã được xác nhận")');
  assert.equal((await api(buyer,'/buyer/orders')).length,1);
  const mailResponse=await fetch('http://127.0.0.1:8025/api/v1/messages');assert(mailResponse.ok);const mailData=await mailResponse.json();
  const messages=mailData.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email));assert.equal(messages.length,2,'Order confirmation and payment receipt must both reach SMTP mailbox');
  console.log('PASS sandbox payment and actual SMTP delivery of confirmation + payment receipt to local mailbox');
  await c.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});
  const codOrder=await checkout('cod','COD');await c.wait('document.body.innerText.includes("Đã nhận đơn COD")');
  assert.equal((await api(buyer,'/buyer/orders/'+codOrder)).status,'CONFIRMED');
  const admin=await openActor(control,'admin','/admin/orders/'+codOrder);const a=admin.client;await a.wait('!!document.querySelector("input[name=recipient_name]")');
  assert.equal(await a.evaluate('document.querySelector("input[name=recipient_name]").value'),'Người nhận kiểm thử');assert((await a.evaluate('document.querySelector("textarea[name=delivery_address]").value')).includes('Ba Đình'));
  await fill(a,'input[name=carrier]','Đơn vị vận chuyển kiểm thử');await fill(a,'input[name=tracking_code]','TEST-COD-'+record.suffix);await fill(a,'textarea[name=note]','Đã kiểm tra và bàn giao cho đơn vị vận chuyển');await clickText(a,'document','Xác nhận đã bàn giao vận chuyển');
  await a.wait('!!document.querySelector("input[name=cod_reference]")');await fill(a,'input[name=cod_reference]','COD-REF-'+record.suffix);await fill(a,'textarea[name=note]','Đã đối soát khách nhận máy và thu đủ tiền COD');await a.evaluate('document.querySelector("input[name=cod_collected]").click()');await clickText(a,'document','Xác nhận khách đã nhận hàng');
  await a.wait('!document.querySelector("input[name=cod_reference]")');const cod=await api(buyer,'/buyer/orders/'+codOrder);assert.equal(cod.status,'PAID');assert.equal(cod.fulfillment.status,'DELIVERED');
  console.log('PASS COD order, admin address snapshot, shipment, verified cash collection and delivery');
  for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));
  console.log('PASS no uncaught browser errors and mobile 320/390px');
} finally {
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  try {const list=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const ids=list.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email)).map(message=>message.ID);if(ids.length)await fetch('http://127.0.0.1:8025/api/v1/messages',{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({IDs:ids})});}catch{}
  for(const client of clients)client.socket.close();browser.kill();fixture('cleanup');
}

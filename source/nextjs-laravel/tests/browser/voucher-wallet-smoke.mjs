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
fixture('create');benefitsFixture('create');
const record=JSON.parse(readFileSync('storage/logs/checkout-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-checkout-'));const port=19342;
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

function benefitsFixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/benefits-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
try {
  for(let attempt=0;attempt<100;attempt++){try{await fetch('http://127.0.0.1:'+port+'/json/list');break;}catch{await pause(100);}}
  const control=await connect('browser');const buyer=await openActor(control,'buyer','/vouchers');const c=buyer.client;
  await c.wait('document.body.innerText.includes("Kho voucher ReLoop") && !!document.querySelector(".voucher-ticket")');
  assert(await c.evaluate('document.body.innerText.includes("Đã hết hạn")'));
  await api(buyer,'/buyer/cart/add',{listing_id:record.listings.qr});
  await c.send('Page.navigate',{url:base+'/cart'});await c.wait('!!document.querySelector(".voucher-select-trigger")');
  await c.evaluate('document.querySelector(".voucher-select-trigger").click()');await c.wait('document.querySelector("dialog")?.open');
  assert(await c.evaluate('[...document.querySelectorAll(".voucher-ticket input")].some(input=>input.disabled)'));
  await fill(c,'#checkout-voucher-code',record.rewards.wallet.code);await pause(100);await clickText(c,'document.querySelector("dialog")','Áp dụng mã');
  await c.wait('document.querySelector("dialog")?.innerText.includes("Ví ReLoop") && !!document.querySelector("dialog .voucher-condition-error")');
  await c.evaluate('document.querySelector('+JSON.stringify('input[aria-label="Chọn voucher '+record.rewards.large.code+'"]')+').click()');
  await clickText(c,'document.querySelector("dialog")','Áp dụng lựa chọn');await c.wait('!document.querySelector("dialog")?.open && document.body.innerText.includes("Đã chọn · Giảm 30.000")');
  await c.evaluate('document.querySelector(".wallet-checkout-choice input").click()');
  await c.wait('document.querySelector(".checkout-help.mt-3")?.innerText.includes("10.000") && [...document.querySelectorAll("button")].find(b=>b.innerText.includes("Tiến hành đặt hàng"))?.disabled===false');
  await c.evaluate('[...document.querySelectorAll("button")].find(b=>b.innerText.includes("Tiến hành đặt hàng")).click()');
  await c.wait('location.pathname==="/checkout" && !!document.querySelector("input[value=STANDARD]")');await c.evaluate('document.querySelector("input[value=STANDARD]").click()');await c.wait('!!document.querySelector(".voucher-select-trigger")');
  assert(await c.evaluate('document.querySelector(".wallet-checkout-choice input").checked'));assert(await c.evaluate('document.querySelector(".checkout-grand-total").innerText.includes("8.890.000")'));
  await c.evaluate('document.querySelector("input[value=EXPRESS]").click()');await c.wait('document.querySelector(".checkout-grand-total").innerText.includes("8.900.000")');
  await c.evaluate('document.querySelector("input[value=STANDARD]").click()');await c.wait('document.querySelector(".checkout-grand-total").innerText.includes("8.890.000")');
  console.log('PASS voucher warehouse, expired reason, wallet-code explanation, capped shipping discount, cart-to-checkout selection and reprice');
  for(const width of [320,390]){await c.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});await c.evaluate('document.querySelector(".voucher-select-trigger").click()');await c.wait('document.querySelector("dialog").open');assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1 && document.querySelector("dialog").scrollWidth<=document.querySelector("dialog").clientWidth+1'));if(width===390)await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-voucher-picker-mobile.png',Buffer.from(result.data,'base64')));await c.evaluate('document.querySelector("dialog").close()');}
  await c.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});
  await c.evaluate('document.querySelector(".voucher-select-trigger").click()');await c.wait('document.querySelector("dialog").open');await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-voucher-picker-desktop.png',Buffer.from(result.data,'base64')));await c.evaluate('document.querySelector("dialog").close()');
  for(const [field,value]of Object.entries({recipient_name:'Người nhận kiểm thử',recipient_phone:'0901234567',contact_email:record.users.buyer.email,province:'Hà Nội',ward:'Ba Đình',street_address:'12 Đường kiểm thử'}))await fill(c,'[name='+field+']',value);
  await c.evaluate('document.querySelector("input[value=BANKING]").click()');await pause(150);await clickText(c,'document','Kiểm tra đơn hàng');await c.wait('document.body.innerText.includes("Kiểm tra trước khi đặt hàng")');await c.evaluate('document.querySelector("form.checkout-layout").requestSubmit()');
  await c.wait('location.pathname.startsWith("/orders/") && !!document.querySelector(".payment-qr")');const id=await c.evaluate('location.pathname.split("/").pop()');
  const order=await api(buyer,'/buyer/orders/'+id);assert.equal(Number(order.wallet_applied),10000);assert.equal(Number(order.shipping_discount),30000);assert.equal(Number(order.total_amount),8890000);
  const payment=await api(buyer,'/buyer/orders/'+id+'/pay',{});assert.equal(Number(payment.amount),8890000);assert(payment.qr_code.includes('8890000'));
  let wallet=await api(buyer,'/buyer/wallet');assert.equal(Number(wallet.balance),0);assert.equal(wallet.entries.filter(e=>e.type==='CHECKOUT_DEBIT').length,1);
  await api(buyer,'/buyer/orders/'+id+'/cancel',{reason:'CHANGE_MIND',confirmed:true});wallet=await api(buyer,'/buyer/wallet');assert.equal(Number(wallet.balance),10000);assert.equal(wallet.entries.filter(e=>e.type==='CHECKOUT_REFUND').length,1);
  const rewards=await api(buyer,'/buyer/learning');assert.equal(rewards.rewards.find(r=>r.id===record.rewards.large.id).status,'ISSUED');
  await c.send('Page.navigate',{url:base+'/wallet'});await c.wait('document.body.innerText.includes("Hoàn số dư đơn hàng")');assert(await c.evaluate('document.body.innerText.includes("−10.000")'));
  for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));
  console.log('PASS net amount in real bank QR, wallet debit once, cancellation restores wallet/voucher, ledger signs and no browser errors; no money transferred');
} finally {
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  try {const list=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const ids=list.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email)).map(message=>message.ID);if(ids.length)await fetch('http://127.0.0.1:8025/api/v1/messages',{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({IDs:ids})});}catch{}
  for(const client of clients)client.socket.close();browser.kill();benefitsFixture('cleanup');fixture('cleanup');
}

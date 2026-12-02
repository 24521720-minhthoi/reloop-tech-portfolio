// Real GHN STAGING APIs, isolated test accounts and Chrome contexts. Never use a live carrier host.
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
assert(!existsSync('storage/logs/checkout-fixture.json'),'Finish any existing checkout fixture before this test');
fixture('create');
ghnFixture();
afterSalesFixture('create');
const record=JSON.parse(readFileSync('storage/logs/checkout-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-checkout-'));const port=19348;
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
async function api(actor,path,body,method=body?'POST':'GET'){const response=await fetch(base+'/api'+path,{method,headers:{Accept:'application/json','Content-Type':'application/json',Authorization:'Bearer '+actor.session.access_token},...(body?{body:JSON.stringify(body)}:{})});const result=await response.json();assert(response.ok,result.message);return result.data;}
async function fill(client,selector,value){await client.evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});Object.getOwnPropertyDescriptor(e.tagName==='SELECT'?HTMLSelectElement.prototype:e.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:HTMLInputElement.prototype,'value').set.call(e,${JSON.stringify(value)});e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));})()`);}
async function clickText(client,root,text){await client.wait(`!!(${root})&&[...(${root}).querySelectorAll('button')].some(b=>b.textContent.trim()===${JSON.stringify(text)}&&!b.disabled)`,35000);await client.evaluate(`[...(${root}).querySelectorAll('button')].find(b=>b.textContent.trim()===${JSON.stringify(text)}).click()`);}

function ghnFixture(){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/ghn-staging-fixture.php','prepare'],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
function afterSalesFixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/after-sales-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
const shippingRoot=`document.querySelector('[aria-label="GHN nhận hàng hoàn"]')`;
const refundRoot='document.querySelector(".refund-panel")';
let adminActor; let parcel;
try{
  for(let i=0;i<100;i++){try{await fetch('http://127.0.0.1:'+port+'/json/list');break;}catch{await pause(100);}}
  const control=await connect('browser'); const rma=record.after_sales.qr.return_id; const refundId=record.after_sales.cod.return_id;
  const buyer=await openActor(control,'buyer','/returns/'+rma); const c=buyer.client;
  await c.wait(`[...document.querySelectorAll('button')].some(b=>b.textContent==='Đăng ký GHN lấy hàng tại nhà')`); await clickText(c,shippingRoot,'Đăng ký GHN lấy hàng tại nhà');
  for(const [name,value] of Object.entries({return_contact_name:record.ghn_address.name,return_contact_phone:record.ghn_address.phone,return_street:record.ghn_address.address})) await fill(c,'[name='+name+']',value);
  await c.wait('document.querySelector("select[name=province]")?.options.length>1'); await fill(c,'select[name=province]',String(record.ghn_address.province_id));
  await c.wait('document.querySelector("select[name=ward]")?.options.length>1'); await fill(c,'select[name=ward]',String(record.ghn_address.ward_id));
  await c.evaluate(`(${shippingRoot}).querySelector('input[type=checkbox]').click()`); await clickText(c,shippingRoot,'Xác nhận địa chỉ lấy hàng');
  await c.wait('!document.querySelector("input[name=return_street]")');
  adminActor=await openActor(control,'admin','/admin/returns/'+rma); const a=adminActor.client;
  await a.wait('!!'+shippingRoot); await clickText(a,shippingRoot,'Tính cước hàng hoàn GHN');
  await a.wait(`[...(${shippingRoot}).querySelectorAll('button')].some(b=>b.textContent==='Tạo vận đơn hàng hoàn GHN')`,35000);
  await a.evaluate(`(${shippingRoot}).querySelector('input[type=checkbox]').click()`); await clickText(a,shippingRoot,'Tạo vận đơn hàng hoàn GHN');
  await a.wait(`(${shippingRoot})?.innerText.includes('Mã GHN chiều khách')`,35000);
  let room=await api(adminActor,'/return-shipping/'+rma); parcel=room.shipments[0]; assert(parcel.carrier_code); assert.equal(parcel.cod_amount,0); assert(parcel.partner_reference.startsWith('RLTRMA-'));
  const label=await api(buyer,'/shipping/shipments/'+parcel.id+'/label-url',{}); assert(label.url.startsWith('https://dev-online-gateway.ghn.vn/'));
  const until=Date.now()+120000; let hook;
  while(Date.now()<until){room=await api(adminActor,'/return-shipping/'+rma);hook=room.shipments[0].webhook_received_at;if(hook)break;await pause(3000);}
  assert(hook,'Missing authenticated GHN RMA webhook');
  for(const width of [320,390]){await a.send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:true}); assert(await a.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Admin RMA overflows');}
  await a.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1100,deviceScaleFactor:1,mobile:false});
  await a.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(s=>writeFileSync('storage/logs/reloop-rma-ghn.png',Buffer.from(s.data,'base64')));
  await api(adminActor,'/admin/shipments/'+parcel.id+'/cancel',{confirmed:true});
  console.log('PASS real GHN staging reverse address, fee, create, private label, authenticated webhook, zero COD and confirmed cancellation');
  await c.send('Page.navigate',{url:base+'/returns/'+refundId}); await c.wait('!!document.querySelector(".refund-panel")'); await clickText(c,refundRoot,'Thêm tài khoản nhận tiền hoàn');
  await c.wait('document.querySelector("select[name=bank_bin]")?.options.length>1');
  for(const [name,value] of Object.entries({bank_bin:'970436',account_number:'123456789012',account_name:'NGUYEN VAN TEST'}))await fill(c,'[name='+name+']',value);
  await c.evaluate(`(${refundRoot}).querySelector('input[type=checkbox]').click()`); await clickText(c,refundRoot,'Lưu tài khoản nhận tiền');
  await c.wait(`(${refundRoot})?.innerText.includes('9012')`); assert(!(await c.evaluate(`(${refundRoot}).innerText`)).includes('123456789012'));
  await a.send('Page.navigate',{url:base+'/admin/returns/'+refundId}); await a.wait(`[...document.querySelectorAll('.refund-panel button')].some(b=>b.textContent==='Khóa thông tin & tạo QR hoàn tiền')`);
  await a.evaluate(`(${refundRoot}).querySelector('input[type=checkbox]').click()`); await clickText(a,refundRoot,'Khóa thông tin & tạo QR hoàn tiền'); await a.wait('!!document.querySelector(".refund-qr img")');
  assert((await a.evaluate(`(${refundRoot}).innerText`)).includes('123456789012'));
  for(const width of [320,390]){await a.send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:true});assert(await a.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Refund form overflows');}
  await a.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1100,deviceScaleFactor:1,mobile:false}); await a.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(s=>writeFileSync('storage/logs/reloop-refund-bank.png',Buffer.from(s.data,'base64')));
  await fill(a,'.refund-panel input[name=bank_reference]','SYNTHETIC-NO-TRANSFER-'+record.suffix); await fill(a,'.refund-panel form textarea[name=note]','SYNTHETIC TEST ONLY - no real bank transfer was made.');
  await a.evaluate(`document.querySelector('.refund-panel input[name=bank_reference]').closest('form').querySelector('input[type=checkbox]').click()`); await clickText(a,refundRoot,'Xác nhận đối soát hoàn tiền');
  await a.wait(`(${refundRoot})?.innerText.includes('Đã đối soát hoàn tiền')`); assert.equal((await api(buyer,'/returns/'+refundId)).status,'REFUNDED');
  await c.send('Page.navigate',{url:base+'/returns/'+refundId}); await c.wait(`document.querySelector('.after-sales-status')?.innerText==='Đã hoàn tiền'`);
  for(const width of [320,390]){await c.send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:true});assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Customer RMA overflows');}
  for(const client of clients) assert.equal(client.errors.length,0,'Uncaught browser exceptions');
  console.log('PASS customer bank form, masked details, admin QR locking, synthetic refund completion, customer timeline and mobile at 320/390px; NO BANK TRANSFER MADE');
} finally {
  let safe=!adminActor;
  if(adminActor){try{let room=await api(adminActor,'/return-shipping/'+record.after_sales.qr.return_id);for(const s of room.shipments)if(s.status!=='CANCELLED')await api(adminActor,'/admin/shipments/'+s.id+'/cancel',{confirmed:true});room=await api(adminActor,'/return-shipping/'+record.after_sales.qr.return_id);safe=room.shipments.every(s=>s.status==='CANCELLED');}catch{safe=false;}}
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  for(const client of clients)client.socket.close();browser.kill();
  if(safe){afterSalesFixture('cleanup');fixture('cleanup');}else console.log('Preserved tagged fixture. Reconcile uncertain staging parcels before cleanup.');
}

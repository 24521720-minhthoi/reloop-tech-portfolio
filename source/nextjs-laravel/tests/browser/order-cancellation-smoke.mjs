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
function fixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/order-cancellation-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
fixture('create');
const record=JSON.parse(readFileSync('storage/logs/cancellation-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-cancellation-'));const port=19335;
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
try{
  for(let attempt=0;attempt<100;attempt++){try{await fetch(`http://127.0.0.1:${port}/json/list`);break;}catch{await pause(100);}}
  const control=await connect('browser'); const buyer=await openActor(control,'buyer','/orders');
  const unpaid=record.orders.unpaid,paid=record.orders.paid,shipped=record.orders.shipped;
  await buyer.client.wait(`!!(${article(unpaid.order_id)})`);
  await clickText(buyer.client,article(unpaid.order_id),'Hủy đơn hàng');await buyer.client.wait('!!document.querySelector(".order-cancel-form")');
  await clickText(buyer.client,'document','Giữ lại đơn hàng');assert.equal((await api(buyer,'/buyer/orders')).find(o=>o.order_id===unpaid.order_id).status,'PENDING_PAYMENT');
  await clickText(buyer.client,article(unpaid.order_id),'Hủy đơn hàng');await buyer.client.wait('!!document.querySelector(".order-cancel-form")');
  await fill(buyer.client,'.order-cancel-form select','WRONG_ITEM');await fill(buyer.client,'.order-cancel-form textarea','Đặt nhầm thiết bị trong bài kiểm tra local.');
  await buyer.client.evaluate('document.querySelector(".order-cancel-form input[type=checkbox]").click()');
  for(const width of [320,390]){await buyer.client.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});assert(await buyer.client.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Cancellation form overflows');}
  await buyer.client.evaluate('document.querySelector(".order-cancel-form").scrollIntoView()');const shot=await buyer.client.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-cancel-customer.png',Buffer.from(shot.data,'base64'));
  await buyer.client.evaluate('document.querySelector(".order-cancel-form").requestSubmit()');await buyer.client.wait(`(${article(unpaid.order_id)})?.textContent.includes('Đã chấp thuận hủy đơn')`);
  assert.equal((await api(buyer,'/buyer/orders')).find(o=>o.order_id===unpaid.order_id).status,'CANCELLED');assert.equal((await api(buyer,'/catalog/listings/'+unpaid.listing_id)).status,'ACTIVE');
  console.log('PASS unpaid cancellation confirmation, keep-order action and immediate stock release');
  await clickText(buyer.client,article(paid.order_id),'Yêu cầu hủy đơn');await buyer.client.wait('!!document.querySelector(".order-cancel-form")');
  await buyer.client.evaluate('document.querySelector(".order-cancel-form input[type=checkbox]").click();document.querySelector(".order-cancel-form").requestSubmit()');
  await buyer.client.wait(`(${article(paid.order_id)})?.textContent.includes('Đang chờ xử lý yêu cầu hủy')`);
  assert.equal((await api(buyer,'/buyer/orders')).find(o=>o.order_id===paid.order_id).status,'PAID');
  const admin=await openActor(control,'admin','/admin/orders/'+paid.order_id);await admin.client.wait('!!document.querySelector(".order-cancel-review")');
  await fill(admin.client,'.order-cancel-review textarea','Đã xác minh hàng còn trong kho, đồng ý hủy đơn thử.');await admin.client.evaluate('document.querySelector(".order-cancel-review").requestSubmit()');
  await admin.client.wait('!!document.querySelector(".refund-panel")');assert.equal((await api(buyer,'/catalog/listings/'+paid.listing_id)).status,'ACTIVE');
  async function refund(actor,order){
    const path='/refunds/cancellation/'+order.order_id; const data=await api(buyer,path);
    const response=await fetch(base+'/api'+path+'/beneficiary',{method:'PUT',headers:{'Content-Type':'application/json',Accept:'application/json',Authorization:'Bearer '+buyer.session.access_token},body:JSON.stringify({bank_bin:'970436',account_number:'123456789012',account_name:'NGUYEN VAN TEST',expected_version:data.refund.details_version,confirmed:true})});assert(response.ok);
    await actor.client.send('Page.navigate',{url:base+'/admin/orders/'+order.order_id});
    await actor.client.wait('[...document.querySelectorAll(".refund-panel button")].some(b=>b.textContent==="Khóa thông tin & tạo QR hoàn tiền")');
    await actor.client.evaluate('document.querySelector(".refund-panel input[type=checkbox]").click()');await clickText(actor.client,'document.querySelector(".refund-panel")','Khóa thông tin & tạo QR hoàn tiền');
    await actor.client.wait('!!document.querySelector(".refund-panel input[name=bank_reference]")');
    await fill(actor.client,'.refund-panel input[name=bank_reference]','TEST-REFUND-'+order.order_id);await fill(actor.client,'.refund-panel textarea[name=note]','SYNTHETIC TEST ONLY - no actual bank transfer.');
    await actor.client.evaluate('document.querySelector(".refund-panel input[name=bank_reference]").closest("form").querySelector("input[type=checkbox]").click()');await clickText(actor.client,'document.querySelector(".refund-panel")','Xác nhận đối soát hoàn tiền');
    await actor.client.wait('document.querySelector(".order-cancellation-summary")?.textContent.includes("Đã đối soát hoàn")');
  }

  await refund(admin,paid);assert.equal((await api(buyer,'/buyer/orders')).find(o=>o.order_id===paid.order_id).cancellation.refund_status,'REFUNDED');
  console.log('PASS paid cancellation requires admin approval and records the verified full refund');
  await clickText(buyer.client,article(shipped.order_id),'Yêu cầu hủy đơn');await buyer.client.wait('!!document.querySelector(".order-cancel-form")');await buyer.client.evaluate('document.querySelector(".order-cancel-form input[type=checkbox]").click();document.querySelector(".order-cancel-form").requestSubmit()');
  await buyer.client.wait(`(${article(shipped.order_id)})?.textContent.includes('Đang chờ xử lý yêu cầu hủy')`);
  await admin.client.send('Page.navigate',{url:base+'/admin/orders/'+shipped.order_id});await admin.client.wait('!!document.querySelector(".order-cancel-review")');
  await fill(admin.client,'.order-cancel-review textarea','Đã liên hệ nhà vận chuyển cho hồ sơ giả lập.');await admin.client.evaluate('document.querySelector(".order-cancel-review").requestSubmit()');
  await admin.client.wait('document.body.textContent.includes("Cần xác nhận thực tế")');
  await fill(admin.client,'.order-cancel-review input[name=carrier_reference]','TEST-CARRIER-STOP');await admin.client.evaluate('document.querySelector(".order-cancel-review input[type=checkbox]").click();document.querySelector(".order-cancel-review").requestSubmit()');
  await admin.client.wait('!!document.querySelector(".order-cancel-received")');
  assert.equal((await fetch(base+'/api/catalog/listings/'+shipped.listing_id)).status,404);
  for(const width of [320,390]){await admin.client.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});assert(await admin.client.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Admin cancellation overflows');}
  await admin.client.evaluate('document.querySelector(".order-cancel-received").scrollIntoView()');const adminShot=await admin.client.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-cancel-admin.png',Buffer.from(adminShot.data,'base64'));
  await fill(admin.client,'.order-cancel-received input[name=receipt_reference]','TEST-WAREHOUSE-RECEIPT');await fill(admin.client,'.order-cancel-received textarea','Đối chiếu serial, nhận đủ hàng và kiểm tra thiết bị trong fixture.');await admin.client.evaluate('document.querySelector(".order-cancel-received input[type=checkbox]").click();document.querySelector(".order-cancel-received").requestSubmit()');
  await admin.client.wait('!!document.querySelector(".refund-panel")');assert.equal((await api(buyer,'/catalog/listings/'+shipped.listing_id)).status,'ACTIVE');await refund(admin,shipped);
  console.log('PASS carrier confirmation, warehouse inspection before restock and shipping cancellation refund');
  fixture('late-payment');
  await admin.client.send('Page.navigate',{url:base+'/admin/orders/'+unpaid.order_id});await admin.client.wait('!!document.querySelector(".refund-panel")');await refund(admin,unpaid);
  assert.equal((await api(buyer,'/buyer/orders')).find(o=>o.order_id===unpaid.order_id).status,'CANCELLED');
  console.log('PASS payment arriving after cancellation stays cancelled and enters refund reconciliation');
  for(const c of clients)assert.equal(c.errors.length,0,JSON.stringify(c.errors));console.log('PASS no uncaught errors; customer/admin mobile layouts at 320/390px');
}finally{
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Accept:'application/json',Authorization:'Bearer '+token}});}catch{}}
  for(const c of clients)c.socket.close();browser.kill();fixture('cleanup');
}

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
if (!existsSync('storage/logs/checkout-fixture.json')) fixture('create');
ghnFixture();
const record=JSON.parse(readFileSync('storage/logs/checkout-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-checkout-'));const port=19345;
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

function ghnFixture(){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/ghn-staging-fixture.php','prepare'],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
let adminActor;let orderId;let shipmentId;let carrierCancelled=false;
try {
  for(let attempt=0;attempt<100;attempt++){try{await fetch('http://127.0.0.1:'+port+'/json/list');break;}catch{await pause(100);}}
  const control=await connect('browser');const buyer=await openActor(control,'buyer','/cart');const c=buyer.client;
  const options=await api(buyer,'/checkout/options');assert.equal(options.carrier.mode,'ghn_staging');assert.equal(options.carrier.ready,true);
  await api(buyer,'/buyer/cart/add',{listing_id:record.listings.cod});
  await c.send('Page.navigate',{url:base+'/checkout?items='+record.listings.cod});await c.wait('document.querySelector("input[value=CARRIER]")?.checked');
  for(const [name,value] of Object.entries({recipient_name:record.ghn_address.name,recipient_phone:record.ghn_address.phone,contact_email:record.users.buyer.email,street_address:record.ghn_address.address}))await fill(c,'[name='+name+']',value);
  await c.wait('document.querySelector("select[name=province]")?.options.length>1');await fill(c,'select[name=province]',String(record.ghn_address.province_id));
  await c.wait('document.querySelector("select[name=ward]")?.options.length>1');await fill(c,'select[name=ward]',String(record.ghn_address.ward_id));
  await clickText(c,'document','Tính phí GHN');await c.wait('document.querySelector(".ghn-quote")?.innerText.includes("Báo phí có hiệu lực")',35000);
  await c.wait('!document.querySelector(".checkout-place-order").disabled');assert(!await c.evaluate('document.querySelector("input[value=BANKING]")?.checked'));
  await fill(c,'[name=street_address]',record.ghn_address.address+' A');await c.wait('document.querySelector(".checkout-place-order").disabled');await clickText(c,'document','Tính phí GHN');await c.wait('!document.querySelector(".checkout-place-order").disabled',35000);
  for(const width of [320,390]){await c.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1'));}
  await c.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-ghn-checkout.png',Buffer.from(result.data,'base64')));
  await clickText(c,'document','Kiểm tra đơn hàng');await c.wait('document.body.innerText.includes("Kiểm tra trước khi đặt hàng")');await clickText(c,'document','Xác nhận đặt hàng');
  await c.wait('location.pathname.startsWith("/orders/")',30000);orderId=await c.evaluate('location.pathname.split("/").pop()');
  const order=await api(buyer,'/buyer/orders/'+orderId);assert.equal(order.shipping_method,'CARRIER');assert.equal(order.payment_method,'COD');assert.equal(order.status,'CONFIRMED');
  console.log('PASS real GHN staging address catalog, preview fee, invalidated address quote, mobile checkout and COD order; no money transferred');
  adminActor=await openActor(control,'admin','/admin/orders/'+orderId);const a=adminActor.client;await a.wait('!!document.querySelector(".carrier-parcel-form")');
  await a.evaluate('document.querySelector("input[name=parcel_confirmed]").click()');await clickText(a,'document','Tạo vận đơn GHN thử nghiệm');
  await a.wait('!document.querySelector(".carrier-parcel-form") && document.querySelector(".carrier-panel")?.innerText.includes("Mã GHN staging")',35000);
  const created=await api(adminActor,'/admin/orders/'+orderId+'/shipment');assert.equal(created.shipment.mode,'ghn_staging');assert(created.shipment.carrier_code);shipmentId=created.shipment.id;
  assert.equal(Number(created.shipment.cod_amount),Number(order.total_amount));
  await api(adminActor,'/admin/orders/'+orderId+'/shipment',{weight_g:700,length_cm:30,width_cm:20,height_cm:10,confirmed:true});
  const same=await api(adminActor,'/admin/orders/'+orderId+'/shipment');assert.equal(same.shipment.id,shipmentId);
  const label=await api(adminActor,'/shipping/shipments/'+shipmentId+'/label-url',{});assert(label.url.startsWith('https://dev-online-gateway.ghn.vn/a5/public-api/printA5?token='));
  await clickText(a,'document','Đồng bộ từ GHN');await a.wait('document.body.innerText.includes("Đã đối chiếu với API GHN staging")',35000);
  await c.wait('[...document.querySelectorAll(".carrier-panel button")].some(b=>b.innerText.includes("Cập nhật vận đơn"))');await c.evaluate('[...document.querySelectorAll(".carrier-panel button")].find(b=>b.innerText.includes("Cập nhật vận đơn")).click()');await c.wait('document.querySelector(".carrier-panel")?.innerText.includes('+JSON.stringify(created.shipment.carrier_code)+')');
  for(const width of [320,390]){await a.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});assert(await a.evaluate('document.documentElement.scrollWidth<=innerWidth+1'));}
  await a.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});await a.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-ghn-admin.png',Buffer.from(result.data,'base64')));
  await a.evaluate('document.querySelector(".carrier-cancel input").click()');await clickText(a,'document','Yêu cầu hủy vận đơn GHN');
  await a.wait('document.querySelector(".carrier-facts")?.innerText.includes("Đã hủy vận đơn")',35000);carrierCancelled=true;
  if(process.env.REQUIRE_GHN_WEBHOOK==='1'){
    let received;const until=Date.now()+120000;
    while(Date.now()<until){const current=await api(adminActor,'/admin/orders/'+orderId+'/shipment');received=current.shipment?.webhook_received_at;if(received)break;await pause(3000);}
    assert(received,'No authenticated GHN callback received for this staging shipment within 120 seconds.');
    console.log('PASS actual authenticated GHN webhook reached ReLoop through the public tunnel at '+received+'; no manually forged callback was sent');
  }
  for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));
  console.log('PASS real GHN staging create once, exact COD, staging label, API sync, buyer tracking, mobile admin and carrier-confirmed cancellation; no real pickup');
} catch(error) {
  for(const client of clients) if(client.errors.length) console.log(JSON.stringify(client.errors.map(row=>({text:row.text,description:row.exception?.description}))));
  for(const client of clients){try{await client.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-ghn-failure.png',Buffer.from(result.data,'base64')));}catch{}}
  throw error;
} finally {
  // Do not delete the reference while an external staging create/cancel result is uncertain.
  let cleanupSafe=!orderId;
  if(orderId&&adminActor){
    try{let result=await api(adminActor,'/admin/orders/'+orderId+'/shipment');
      if(result.shipment&&!carrierCancelled){await api(adminActor,'/admin/shipments/'+result.shipment.id+'/sync',{});result=await api(adminActor,'/admin/orders/'+orderId+'/shipment');
        if(['CREATED','ACCEPTED','PICKING_UP'].includes(result.shipment.status))await api(adminActor,'/admin/shipments/'+result.shipment.id+'/cancel',{confirmed:true});
        result=await api(adminActor,'/admin/orders/'+orderId+'/shipment');}
      cleanupSafe=!result.shipment||result.shipment.status==='CANCELLED';
    }catch{console.log('Staging shipment needs manual reconciliation; preserved tagged fixture and reference.');}
  }
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  try{const mail=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const ids=mail.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email)).map(message=>message.ID);if(ids.length)await fetch('http://127.0.0.1:8025/api/v1/messages',{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({IDs:ids})});}catch{}
  for(const client of clients)client.socket.close();browser.kill();if(cleanupSafe)fixture('cleanup');
}

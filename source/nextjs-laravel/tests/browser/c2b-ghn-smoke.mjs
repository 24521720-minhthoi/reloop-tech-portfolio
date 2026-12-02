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
payoutFixture('create');
c2bFixture('create');
const record=JSON.parse(readFileSync('storage/logs/checkout-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-checkout-'));const port=19346;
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
function payoutFixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/payout-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
function c2bFixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/c2b-ghn-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
const root=direction=>`.c2b-shipping-leg[data-direction="${direction}"]`;
async function saveAddress(actor,direction){const c=actor.client;const selector=root(direction);await c.wait('!!document.querySelector('+JSON.stringify(selector)+')');
  await clickText(c,'document.querySelector('+JSON.stringify(selector)+')',direction==='INBOUND'?'Thêm địa chỉ lấy máy':'Xác nhận địa chỉ nhận lại máy');
  await c.wait('!!document.querySelector('+JSON.stringify(selector+' .c2b-address-form')+')');
  for(const [name,value] of Object.entries({c2b_contact_name:record.ghn_address.name,c2b_contact_phone:record.ghn_address.phone,c2b_street:record.ghn_address.address}))await fill(c,selector+' [name='+name+']',value);
  await c.wait('document.querySelector('+JSON.stringify(selector+' select[name=province]')+')?.options.length>1');await fill(c,selector+' select[name=province]',String(record.ghn_address.province_id));
  await c.wait('document.querySelector('+JSON.stringify(selector+' select[name=ward]')+')?.options.length>1');await fill(c,selector+' select[name=ward]',String(record.ghn_address.ward_id));
  await c.evaluate('document.querySelector('+JSON.stringify(selector+' input[name=c2b_address_confirmed]')+').click()');
  await c.evaluate('document.querySelector('+JSON.stringify(selector+' .c2b-address-form')+').requestSubmit()');await c.wait('!document.querySelector('+JSON.stringify(selector+' .c2b-address-form')+')');
}
async function createShipment(actor,trade,direction){const a=actor.client;const selector=root(direction);
  await a.send('Page.navigate',{url:base+'/operations/trade-in?request='+trade});await a.wait('!!document.querySelector('+JSON.stringify(selector+' .c2b-parcel-form')+')');
  await clickText(a,'document.querySelector('+JSON.stringify(selector)+')','Tính phí GHN thu mua');await a.wait('!!document.querySelector('+JSON.stringify(selector+' .c2b-create-form')+')',35000);
  await a.evaluate('document.querySelector('+JSON.stringify(selector+' input[name=c2b_shipment_confirmed]')+').click()');
  await clickText(a,'document.querySelector('+JSON.stringify(selector)+')','Tạo vận đơn thu mua thử nghiệm');await a.wait('!!document.querySelector('+JSON.stringify(selector+' .carrier-facts')+')',35000);
  const room=await api(actor,'/trade-in-shipping/'+trade);const shipment=room.shipments.find(row=>row.direction===direction);assert(shipment?.carrier_code);assert.equal(shipment.cod_amount,0);return shipment;
}
let adminActor;let inbound;let outbound;
try{
  for(let attempt=0;attempt<100;attempt++){try{await fetch('http://127.0.0.1:'+port+'/json/list');break;}catch{await pause(100);}}
  const control=await connect('browser');const buyer=await openActor(control,'buyer','/trade-in/requests/'+record.c2b_trade_id);const c=buyer.client;
  await saveAddress(buyer,'INBOUND');adminActor=await openActor(control,'admin','/operations/trade-in?request='+record.c2b_trade_id);const a=adminActor.client;
  inbound=await createShipment(adminActor,record.c2b_trade_id,'INBOUND');assert(inbound.partner_reference.startsWith('RLTC2B-I-'));
  const label=await api(buyer,'/shipping/shipments/'+inbound.id+'/label-url',{});assert(label.url.startsWith('https://dev-online-gateway.ghn.vn/'));
  for(const width of [320,390]){await a.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});assert(await a.evaluate('document.documentElement.scrollWidth<=innerWidth+1'));}
  await a.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});await a.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-c2b-ghn-inbound.png',Buffer.from(result.data,'base64')));
  await api(adminActor,'/admin/shipments/'+inbound.id+'/cancel',{confirmed:true});
  console.log('PASS real staging inbound C2B address, fee, customer-to-warehouse shipment, zero COD, private label, mobile operations and cancellation');
  await c.send('Page.navigate',{url:base+'/trade-in/requests/'+record.payout_trade_id});await c.wait('[...document.querySelectorAll("button")].some(b=>b.innerText.includes("Từ chối & nhận lại máy"))');
  await clickText(c,'document','Từ chối & nhận lại máy');await c.wait('!!document.querySelector(".quote-decision-form")');
  await fill(c,'.quote-decision-form input:not([type=tel])',record.ghn_address.name);await fill(c,'.quote-decision-form input[type=tel]',record.ghn_address.phone);await fill(c,'.quote-decision-form label:nth-of-type(4) textarea',record.ghn_address.address);
  await clickText(c,'document','Xác nhận nhận lại máy');await c.wait('document.querySelector(".quote-customer")?.innerText.includes("Bạn đã chọn nhận lại thiết bị")');
  await saveAddress(buyer,'RETURN');outbound=await createShipment(adminActor,record.payout_trade_id,'RETURN');assert(outbound.partner_reference.startsWith('RLTC2B-R-'));assert.notEqual(inbound.carrier_code,outbound.carrier_code);
  const until=Date.now()+120000;let received;
  while(Date.now()<until){const room=await api(adminActor,'/trade-in-shipping/'+record.payout_trade_id);received=room.shipments.find(row=>row.id===outbound.id)?.webhook_received_at;if(received)break;await pause(3000);}
  assert(received,'No authenticated C2B GHN webhook received within 120 seconds');
  await c.send('Page.navigate',{url:base+'/trade-in/requests/'+record.payout_trade_id});await c.wait('document.querySelector('+JSON.stringify(root('RETURN'))+')?.innerText.includes('+JSON.stringify(outbound.carrier_code)+')');
  for(const width of [320,390]){await c.send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1'));}
  await c.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-c2b-ghn-return.png',Buffer.from(result.data,'base64')));
  await api(adminActor,'/admin/shipments/'+outbound.id+'/cancel',{confirmed:true});c2bFixture('check');
  for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));
  console.log('PASS rejected offer, confirmed return address, distinct warehouse-to-customer GHN staging shipment, authenticated webhook, zero payouts/COD and cancellation');
}catch(error){for(const client of clients){try{await client.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-c2b-ghn-failure.png',Buffer.from(result.data,'base64')));}catch{}}throw error;
}finally{
  let safe=!!adminActor;
  if(adminActor)for(const id of [record.c2b_trade_id,record.payout_trade_id]){
    try{let room=await api(adminActor,'/trade-in-shipping/'+id);for(const s of room.shipments){if(s.status==='CANCELLED')continue;if(['CREATED','PICKING_UP','ACCEPTED'].includes(s.status))await api(adminActor,'/admin/shipments/'+s.id+'/cancel',{confirmed:true});else await api(adminActor,'/admin/shipments/'+s.id+'/sync',{});}room=await api(adminActor,'/trade-in-shipping/'+id);if(room.shipments.some(s=>s.status!=='CANCELLED'))safe=false;}catch{safe=false;}
  }
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  for(const client of clients)client.socket.close();browser.kill();
  if(safe){c2bFixture('cleanup');payoutFixture('cleanup');fixture('cleanup');}else console.log('Preserved tagged C2B fixture; reconcile any uncertain staging shipment before cleanup.');
}

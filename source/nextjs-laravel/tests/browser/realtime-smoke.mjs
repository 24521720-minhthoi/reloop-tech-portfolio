// Real API + Reverb, two isolated Chrome contexts. Only tagged local fixtures.
import { spawn, spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import assert from 'node:assert/strict';

const base=process.env.FRONTEND_URL||'http://127.0.0.1:3000';
const chrome=process.env.CHROME_PATH||['C:/Program Files/Google/Chrome/Application/chrome.exe','/usr/bin/google-chrome','/usr/bin/chromium'].find(existsSync);
assert(chrome,'Chrome is required');
const docker=process.platform==='win32'?'docker.exe':'docker';
function fixture(action){const result=spawnSync(docker,['compose','exec','-T','app','php','tests/helpers/realtime-fixture.php',action],{encoding:'utf8',windowsHide:true});assert.equal(result.status,0,result.stderr||result.stdout);console.log(result.stdout.trim());}
fixture('create');
const record=JSON.parse(readFileSync('storage/logs/realtime-fixture.json','utf8'));
const profile=mkdtempSync(join(tmpdir(),'reloop-live-chat-'));const port=19334;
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
try{
  for(let attempt=0;attempt<100;attempt++){try{await fetch(`http://127.0.0.1:${port}/json/list`);break;}catch{await pause(100);}}
  const control=await connect('browser');
  const buyer=await openActor(control,'buyer','/trade-in/requests/'+record.request_id);
  const inspector=await openActor(control,'inspector','/operations/trade-in?request='+record.request_id);
  await buyer.client.wait('!!document.querySelector(".inspection-chat-toggle")');await buyer.client.evaluate('document.querySelector(".inspection-chat-toggle").click()');
  await buyer.client.wait('!!document.querySelector(".support-connection.is-connected")');
  await buyer.client.wait('document.querySelector(".support-chat-waiting")?.textContent.includes("chờ phân công")');
  assert.equal(await buyer.client.evaluate('document.querySelectorAll(".support-composer textarea").length'),0);
  await buyer.client.send('Emulation.setDeviceMetricsOverride',{width:320,height:780,deviceScaleFactor:1,mobile:true});
  assert(await buyer.client.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Waiting chat overflows on mobile');
  await buyer.client.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});
  await inspector.client.wait('[...document.querySelectorAll("button")].some(b=>b.textContent.includes("Bắt đầu kiểm định & mở chat")&&!b.disabled)');
  await inspector.client.evaluate('[...document.querySelectorAll("button")].find(b=>b.textContent.includes("Bắt đầu kiểm định & mở chat")).closest("form").requestSubmit()');
  await buyer.client.wait('!!document.querySelector(".support-composer textarea")',6000);
  assert.equal(await buyer.client.evaluate('document.querySelectorAll(".support-chat-waiting").length'),0);
  await inspector.client.wait('!!document.querySelector(".inspection-chat-toggle")');await inspector.client.evaluate('document.querySelector(".inspection-chat-toggle").click()');await inspector.client.wait('!!document.querySelector(".support-connection.is-connected")');await inspector.client.wait('!!document.querySelector(".support-composer textarea")');
  console.log('PASS waiting chat opens live after inspector assignment through the operations form');
  const started=performance.now();
  await buyer.client.evaluate(`(()=>{const e=document.querySelector('.support-composer textarea');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(e,'Realtime test: please verify battery health.');e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));})()`);
  await buyer.client.evaluate('document.querySelector(".support-composer").requestSubmit()');
  await inspector.client.wait('document.querySelector(".support-message-history")?.innerText.includes("Realtime test: please verify battery health.")',6000);
  assert(performance.now()-started<6000,'Message arrived only through polling');console.log('PASS buyer to inspector through authenticated Reverb channel');
  const form=new FormData();form.set('client_id',crypto.randomUUID());form.set('body','Realtime test: inspection photograph attached.');form.set('attachments[]',new Blob([Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64')],{type:'image/png'}),'inspection-proof.png');
  const sent=await fetch(base+'/api/inspection-chat/'+record.request_id+'/messages',{method:'POST',headers:{Accept:'application/json',Authorization:'Bearer '+inspector.session.access_token},body:form});assert.equal(sent.status,201);
  await buyer.client.wait('document.querySelector(".support-message-history")?.innerText.includes("inspection photograph attached")',6000);
  await buyer.client.evaluate('document.querySelector(".support-message-history").scrollTop=99999');await buyer.client.wait('!![...document.querySelectorAll(".support-media-item img")].find(i=>i.naturalWidth>0)');
  await buyer.client.evaluate('document.querySelector(".support-media-item > button").click()');await buyer.client.wait('!!document.querySelector("dialog[open] img")');await buyer.client.evaluate('document.querySelector("dialog[open]").close()');
  console.log('PASS inspector photo is delivered live and opens with authenticated media');
  const headersFor=actor=>({Accept:'application/json','Content-Type':'application/json',Authorization:'Bearer '+actor.session.access_token});
  const operations=await(await fetch(base+'/api/operations/trade-in',{headers:headersFor(inspector)})).json();
  const inspectionId=operations.data.find(row=>row.request_id===record.request_id).inspections[0].inspection_id;
  const firstResponse=await fetch(base+'/api/inspector/inspections/'+inspectionId+'/valuation',{method:'POST',headers:headersFor(inspector),body:JSON.stringify({final_price:8000000})});
  const firstQuote=(await firstResponse.json()).data;assert.equal(firstResponse.status,201);
  await buyer.client.wait('document.querySelector(".quote-customer .quote-current-price")?.textContent.includes("8.000.000")',6000);
  await buyer.client.evaluate('[...document.querySelectorAll(".quote-customer button")].find(b=>b.textContent.includes("Đồng ý bán với giá")).click()');
  await buyer.client.wait('!!document.querySelector(".quote-decision-form")');
  const quoteAdmin=await openActor(control,'admin','/operations/trade-in?request='+record.request_id);
  await quoteAdmin.client.wait('[...document.querySelectorAll("button")].some(b=>b.textContent.includes("Điều chỉnh & phát hành"))');
  await quoteAdmin.client.evaluate('[...document.querySelectorAll("button")].find(b=>b.textContent.includes("Điều chỉnh & phát hành")).click()');
  await quoteAdmin.client.wait('!!document.querySelector(".quote-revision-form")');
  await quoteAdmin.client.evaluate(`(()=>{for(const [selector,value] of [['input[name=final_price]','8500000'],['textarea[name=reason]','Đã đối chiếu lại phụ kiện và điều chỉnh giá thu mua sau trao đổi với khách.']]){const e=document.querySelector('.quote-revision-form '+selector);Object.getOwnPropertyDescriptor(e.tagName==='INPUT'?HTMLInputElement.prototype:HTMLTextAreaElement.prototype,'value').set.call(e,value);e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));}document.querySelector('.quote-revision-form input[type=checkbox]').click();})()`);
  await quoteAdmin.client.evaluate('document.querySelector(".quote-revision-form").requestSubmit()');
  await buyer.client.wait('document.querySelector(".quote-customer .quote-current-price")?.textContent.includes("8.500.000")',6000);
  await buyer.client.wait('!document.querySelector(".quote-decision-form")');
  assert(await buyer.client.evaluate('document.querySelector(".quote-customer")?.textContent.includes("điều chỉnh")'));
  const stale=await fetch(base+'/api/v1/trade-in/'+record.request_id+'/respond',{method:'POST',headers:headersFor(buyer),body:JSON.stringify({decision:'ACCEPT',valuation_id:firstQuote.valuation_id})});assert.equal(stale.status,422);
  const quoteRoom=await(await fetch(base+'/api/trade-in-quotes/'+record.request_id,{headers:headersFor(buyer)})).json();assert.equal(quoteRoom.data.history.length,2);assert.equal(quoteRoom.data.history[1].status,'SUPERSEDED');
  await buyer.client.evaluate('document.querySelector(".quote-customer .quote-history").open=true;document.querySelector(".quote-customer").scrollIntoView()');
  const quoteShot=await buyer.client.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-quote-customer.png',Buffer.from(quoteShot.data,'base64'));
  for(const actor of [buyer,quoteAdmin])for(const width of [320,390]){await actor.client.send('Emulation.setDeviceMetricsOverride',{width,height:850,deviceScaleFactor:1,mobile:true});assert(await actor.client.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Quote UI overflows on mobile');}
  await buyer.client.evaluate('document.querySelector(".quote-customer").scrollIntoView()');
  const mobileQuote=await buyer.client.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-quote-mobile.png',Buffer.from(mobileQuote.data,'base64'));
  for(const actor of [buyer,quoteAdmin])await actor.client.send('Emulation.setDeviceMetricsOverride',{width:1160,height:1000,deviceScaleFactor:1,mobile:false});
  await buyer.client.evaluate('[...document.querySelectorAll(".quote-customer button")].find(b=>b.textContent.includes("Đồng ý bán với giá")).click()');
  await buyer.client.wait('!!document.querySelector(".quote-decision-form")');await buyer.client.evaluate('document.querySelector(".quote-decision-form").requestSubmit()');
  await buyer.client.wait('document.querySelector(".quote-customer")?.textContent.includes("Bạn đã đồng ý bán")');
  await quoteAdmin.client.wait('!document.querySelector(".quote-revision-form")&&!([...document.querySelectorAll(".trade-in-quote-manager button")].some(b=>b.textContent.includes("Điều chỉnh & phát hành")))',6000);
  const payouts=await(await fetch(base+'/api/admin/payouts?status=PENDING',{headers:headersFor(quoteAdmin)})).json();
  const ownPayouts=payouts.data.filter(p=>p.acquisition?.valuation?.valuation_id===quoteRoom.data.current.valuation_id);assert.equal(ownPayouts.length,1);assert.equal(Number(ownPayouts[0].amount),8500000);
  console.log('PASS admin revision updates customer live, invalidates old confirmation and preserves quote history');
  console.log('PASS explicit latest-quote acceptance creates exactly one payout at the revised amount; desktop/mobile layouts pass');
  const stranger=await login('stranger');const denied=await fetch(base+'/api/inspection-chat/'+record.request_id,{headers:{Accept:'application/json',Authorization:'Bearer '+stranger.access_token}});assert.equal(denied.status,403);
  const screenshot=await buyer.client.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-live-chat.png',Buffer.from(screenshot.data,'base64'));
  fixture('close');
  await buyer.client.wait('document.querySelector(".support-chat-closed")?.textContent.includes("đã kết thúc")',6000);
  await inspector.client.wait('document.querySelector(".support-chat-closed")?.textContent.includes("đã kết thúc")',6000);
  assert.equal(await buyer.client.evaluate('document.querySelectorAll(".support-composer textarea").length'),0);
  console.log('PASS terminal status locks both browsers live; unrelated account cannot read chat');
  const created=await fetch(base+'/api/buyer/disputes',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json',Authorization:'Bearer '+buyer.session.access_token},body:JSON.stringify({kind:'C2B',request_id:record.request_id,reason:'OTHER',title:'Realtime test support coordination',description:'This isolated test case checks three-party realtime support communication.'})});
  const caseBody=await created.json();assert.equal(created.status,201);const disputeId=caseBody.data.dispute_id;
  const admin=await openActor(control,'admin','/admin/disputes/'+disputeId);
  await buyer.client.send('Page.navigate',{url:base+'/support/cases/'+disputeId});await inspector.client.send('Page.navigate',{url:base+'/operations/disputes/'+disputeId});
  for(const actor of [buyer,inspector,admin]){await actor.client.wait('!!document.querySelector(".support-case-thread .support-connection.is-connected")');await actor.client.wait('!!document.querySelector(".support-composer textarea")');}
  async function speak(actor,text){await actor.client.evaluate(`(()=>{const e=document.querySelector('.support-composer textarea');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(e,${JSON.stringify(text)});e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));})()`);await actor.client.evaluate('document.querySelector(".support-composer").requestSubmit()');}
  await speak(buyer,'Three-party test: customer supplied case details.');
  for(const actor of [admin,inspector])await actor.client.wait('document.querySelector(".support-message-history")?.innerText.includes("customer supplied case details")',6000);
  await speak(admin,'Three-party test: ReLoop support is reviewing the case.');
  for(const actor of [buyer,inspector])await actor.client.wait('document.querySelector(".support-message-history")?.innerText.includes("support is reviewing the case")',6000);
  await speak(inspector,'Three-party test: original inspection result verified.');
  for(const actor of [buyer,admin])await actor.client.wait('document.querySelector(".support-message-history")?.innerText.includes("original inspection result verified")',6000);
  const caseScreenshot=await admin.client.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-live-dispute.png',Buffer.from(caseScreenshot.data,'base64'));
  console.log('PASS customer, support admin and assigned inspector exchange dispute messages live');
  await admin.client.evaluate(`(()=>{const e=document.querySelector('form[id^="resolution-"] textarea[name=note]');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(e,'Resolved isolated test case after verifying all three participants.');e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));document.querySelector('form[id^="resolution-"] input[type=checkbox]').click();document.querySelector('form[id^="resolution-"]').requestSubmit();})()`);
  for(const actor of [buyer,inspector])await actor.client.wait('!!document.querySelector(".support-chat-closed") && !document.querySelector(".support-composer textarea")',6000);
  console.log('PASS dispute resolution locks customer and inspector conversations live');
  for(const c of clients)assert.equal(c.errors.length,0,JSON.stringify(c.errors));console.log('PASS no uncaught realtime browser errors');
}finally{
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Accept:'application/json',Authorization:'Bearer '+token}});}catch{}}
  for(const c of clients)c.socket.close();browser.kill();fixture('cleanup');
}

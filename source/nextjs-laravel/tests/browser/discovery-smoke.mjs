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
const profile=mkdtempSync(join(tmpdir(),'reloop-discovery-'));const port=19337;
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
  const control=await connect('browser');const buyer=await openActor(control,'buyer','/products/'+record.listings.qr);const c=buyer.client;
  await c.wait('document.querySelectorAll(".gear-selector>a").length>=2');
  assert(await c.evaluate('document.body.innerText.includes("Cách ReLoop phân hạng")'));
  await clickText(c,'document','Thêm vào so sánh');await c.send('Page.navigate',{url:base+'/compare?add='+record.listings.cod});await c.wait('document.querySelectorAll(".comparison-table thead th").length===3');
  console.log('PASS real same-model grade options and two-device comparison');
  await c.send('Page.navigate',{url:base+'/buying-guide'});await c.wait('!!document.querySelector(".discovery-help")');
  assert(await c.evaluate('document.body.innerText.includes("Chọn máy")||document.body.innerText.includes("Gợi ý")||document.body.innerText.includes("Phù hợp")'));
  await c.send('Page.navigate',{url:base+'/advice'});await c.wait('document.querySelectorAll(".advice-card").length>=5');await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-advice-library.png',Buffer.from(result.data,'base64')));
  await c.send('Page.navigate',{url:base+'/advice/doc-ho-so-may-cu'});await c.wait('!!document.querySelector(".advice-article")');assert(await c.evaluate('!!document.querySelector(".advice-article a[href*=support]")'));
  console.log('PASS Vietnamese buying guide, published article library and source links');
  await c.send('Page.navigate',{url:base+'/help/chat?listing='+record.listings.qr});await c.wait('!![...document.querySelectorAll("button")].find(b=>b.textContent==="Mở tư vấn cho nhu cầu này")');await clickText(c,'document','Mở tư vấn cho nhu cầu này');await c.wait('!!document.querySelector(".advice-compose textarea")');
  await fill(c,'.advice-compose textarea','Xin tư vấn pin và phụ kiện máy này');await clickText(c,'document','Gửi tin nhắn');await c.wait('document.querySelector(".advice-messages")?.textContent.includes("Xin tư vấn pin")');
  const admin=await openActor(control,'admin','/admin/advice');const a=admin.client;await a.wait('!!document.querySelector(".advice-thread-list button")');await a.evaluate('document.querySelector(".advice-thread-list button").click()');await a.wait('!!document.querySelector(".advice-compose textarea")');await fill(a,'.advice-compose textarea','Nhân viên đã tiếp nhận; sẽ xác nhận kết quả kiểm định và phụ kiện.');await clickText(a,'document','Gửi tin nhắn');await c.wait('document.querySelector(".advice-messages")?.textContent.includes("Nhân viên đã tiếp nhận")',25000);
  await a.wait('!![...document.querySelectorAll("button")].find(b=>b.textContent==="Kết thúc tư vấn"&&!b.disabled)');await clickText(a,'document','Kết thúc tư vấn');await c.wait('document.body.innerText.includes("Phiên tư vấn đã kết thúc")',25000);console.log('PASS private customer/staff conversation, live reply and closed session');
  await a.send('Page.navigate',{url:base+'/admin/articles'});await a.wait('!!document.querySelector("input[name=slug]")');
  for(const [name,value] of Object.entries({title:'Bài tư vấn kiểm thử '+record.suffix,slug:'discovery-'+record.suffix,category:'Điện thoại',summary:'Bài kiểm thử luồng biên tập có nguồn',body:'Đây là nội dung kiểm thử riêng của bài kiểm tra trình duyệt. Chỉ thông tin đã được kiểm định mới được dùng để tư vấn tình trạng thiết bị. Không suy đoán khi thiếu nguồn.',sources:'https://support.apple.com/vi-vn/104999'}))await fill(a,`[name=${name}]`,value);
  await a.evaluate('document.querySelector("input[name=published]").click()');await clickText(a,'document','Lưu bài viết');await a.wait('document.body.innerText.includes("Đã lưu bài viết")');
  await c.send('Page.navigate',{url:base+'/advice/discovery-'+record.suffix});await c.wait('document.querySelector(".advice-article h1")?.textContent.includes('+JSON.stringify(record.suffix)+')');console.log('PASS admin authors and publishes article visible to customer');
  await c.send('Page.navigate',{url:base+'/learn'});await c.wait('!![...document.querySelectorAll("button")].find(b=>b.textContent==="Bắt đầu 5 câu hỏi")');await clickText(c,'document','Bắt đầu 5 câu hỏi');await c.wait('document.querySelectorAll(".quiz-question").length===5');
  assert.equal(await c.evaluate('document.querySelectorAll(".quiz-explanation").length'),0);
  for(const [key,index] of Object.entries(record.answers)){await c.evaluate(`document.querySelector(${JSON.stringify(`input[name="${key}"][value="${index}"]`)})?.click()`);}
  await clickText(c,'document','Nộp bài & xem lời giải');await c.wait('document.querySelector(".quiz-result")?.textContent.includes("5/5")');await clickText(c,'document','Quay một lượt miễn phí');await c.wait('document.body.innerText.includes("Đã quay hôm nay")');
  const game=await api(buyer,'/buyer/learning');assert.equal(game.rewards.length,2);assert.equal(game.attempt.spun,true);
  await api(buyer,'/buyer/learning/'+game.attempt.id+'/spin',{});assert.equal((await api(buyer,'/buyer/learning')).rewards.length,2);
  await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-learning-desktop.png',Buffer.from(result.data,'base64')));console.log('PASS server-graded quiz, one daily spin, persisted prize and idempotent retry');
  await api(buyer,'/buyer/cart/add',{listing_id:record.listings.qr});await c.send('Page.navigate',{url:base+'/checkout?items='+record.listings.qr});await c.wait('!!document.querySelector('+JSON.stringify('select[aria-label="Voucher kiến thức"] option[value="'+record.rewardCode+'"]')+')');
  await fill(c,'select[aria-label="Voucher kiến thức"]',record.rewardCode);await c.wait('document.querySelector(".checkout-grand-total")?.textContent.includes("8.925.000")');
  for(const [field,value] of Object.entries({recipient_name:'Người nhận kiểm thử',recipient_phone:'0901234567',contact_email:record.users.buyer.email,province:'Hà Nội',ward:'Ba Đình',street_address:'12 Đường kiểm thử'}))await fill(c,`[name=${field}]`,value);
  await clickText(c,'document','Kiểm tra đơn hàng');await c.wait('document.body.innerText.includes("Kiểm tra trước khi đặt hàng")');await clickText(c,'document','Xác nhận đặt hàng');await c.wait('location.pathname.startsWith("/orders/")&&document.body.innerText.includes("Đã nhận đơn COD")');
  const orders=await api(buyer,'/buyer/orders');assert.equal(Number(orders[0].total_amount),8925000);assert.equal(orders[0].shipping_discount,5000);
  await api(buyer,'/buyer/orders/'+orders[0].order_id+'/cancel',{reason:'CHANGE_MIND',confirmed:true});
  const restored=(await api(buyer,'/buyer/learning')).rewards.find(reward=>reward.code===record.rewardCode);assert.equal(restored.status,'ISSUED');await api(buyer,'/buyer/learning/rewards/'+restored.id+'/redeem',{});await api(buyer,'/buyer/learning/rewards/'+restored.id+'/redeem',{});
  const wallet=await api(buyer,'/buyer/wallet');assert.equal(wallet.entries.filter(entry=>entry.type==='LEARNING_REWARD').length,game.rewards.some(reward=>reward.kind==='WALLET')?2:1);console.log('PASS voucher reduces actual checkout, cancellation restores it and wallet conversion occurs once');
  for(const path of ['/learn','/advice','/compare','/products/'+record.listings.cod,'/help/chat']){await c.send('Page.navigate',{url:base+path});await c.wait('!!document.querySelector("main")');await pause(300);for(const width of [320,390]){await c.send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:true});await pause(150);assert(await c.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Overflow at '+path+' '+width);}}
  await c.send('Page.navigate',{url:base+'/learn'});await c.wait('!!document.querySelector(".learning-wheel")');await c.send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}).then(result=>writeFileSync('storage/logs/reloop-learning-mobile.png',Buffer.from(result.data,'base64')));
  for(const client of clients)assert.equal(client.errors.length,0,JSON.stringify(client.errors));console.log('PASS mobile 320/390px and no uncaught browser errors');
} finally {
  for(const token of tokens){try{await fetch(base+'/api/auth/logout',{method:'POST',headers:{Authorization:'Bearer '+token}});}catch{}}
  try{const list=await(await fetch('http://127.0.0.1:8025/api/v1/messages')).json();const ids=list.messages.filter(message=>message.To.some(to=>to.Address===record.users.buyer.email)).map(message=>message.ID);if(ids.length)await fetch('http://127.0.0.1:8025/api/v1/messages',{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({IDs:ids})});}catch{}
  for(const client of clients)client.socket.close();browser.kill();fixture('cleanup');
}

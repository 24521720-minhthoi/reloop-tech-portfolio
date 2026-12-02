// Run against a running Next.js server: node tests/browser/storefront-smoke.mjs
// Uses an isolated headless Chrome profile and in-browser API fixtures; PHP tests verify persistence.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import assert from 'node:assert/strict';

const base = process.env.FRONTEND_URL || 'http://127.0.0.1:3000';
const chrome = process.env.CHROME_PATH || ['C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'].find(existsSync);
assert(chrome, 'Set CHROME_PATH to your Chrome executable');
const port = 19333;
const profile = mkdtempSync(join(tmpdir(), 'reloop-browser-'));
const evidencePath=join(profile,'condition.png');
writeFileSync(evidencePath,Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64'));
const browser = spawn(chrome, ['--headless=new', '--no-first-run', '--no-default-browser-check', '--disable-background-networking', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, 'about:blank'], { windowsHide: true, stdio: 'ignore' });
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
let seq = 0;
const pending = new Map();
const exceptions = [];
function send(method, params = {}) {
  const id = ++seq;
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => { pending.delete(id); reject(Error(`CDP timeout: ${method}`)); }, 20000);
    pending.set(id, { resolve, reject, timer });
    socket.send(JSON.stringify({ id, method, params }));
  });
}
async function evaluate(expression) {
  const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  if (result.exceptionDetails) throw Error(result.exceptionDetails.text + ': ' + result.exceptionDetails.exception?.description);
  return result.result.value;
}
async function waitFor(expression, label = expression) {
  const end = Date.now() + 20000;
  while (Date.now() < end) {
    if (await evaluate(expression)) return;
    await pause(150);
  }
  throw Error('UI timeout: ' + label);
}
async function navigate(path) {
  await send('Page.navigate', { url: base + path });
  await waitFor('document.readyState === "complete"');
}
async function fill(selector,value) {
  await evaluate(`(() => { const e=document.querySelector(${JSON.stringify(selector)}); if(!e) throw Error('Missing field'); const prototype=e.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:e.tagName==='SELECT'?HTMLSelectElement.prototype:HTMLInputElement.prototype; Object.getOwnPropertyDescriptor(prototype,'value').set.call(e,${JSON.stringify(value)}); e.dispatchEvent(new Event('input',{bubbles:true})); e.dispatchEvent(new Event('change',{bubbles:true})); })()`);
}
async function fillLabel(text,value) {
  const selector=await evaluate(`(() => { const label=[...document.querySelectorAll('main label')].find(e=>e.textContent.trim().startsWith(${JSON.stringify(text)})); const e=label?.querySelector('input:not([type=radio]),textarea,select'); if(!e) throw Error('Missing label '+${JSON.stringify(text)}); e.dataset.smokeField='active'; return '[data-smoke-field="active"]'; })()`);
  await fill(selector,value);await evaluate('document.querySelector("[data-smoke-field]").removeAttribute("data-smoke-field")');
}
async function click(text) {
  const result = await evaluate(`(() => { const element = [...document.querySelectorAll('button,a')].find(e => e.textContent.includes(${JSON.stringify(text)})); if (!element || element.disabled) return false; element.click(); return true; })()`);
  assert(result, 'Missing enabled button/link: ' + text);
}

try {
  let target;
  for (let i = 0; i < 100; i++) {
    try {
      const pages = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
      target = pages.find(page => page.type === 'page');
      if (target) break;
    } catch {}
    await pause(100);
  }
  assert(target, 'Chrome did not start');
  socket = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
  socket.onmessage = event => {
    const message = JSON.parse(event.data);
    if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails);
    const entry = pending.get(message.id);
    if (!entry) return;
    clearTimeout(entry.timer); pending.delete(message.id);
    if (message.error) entry.reject(Error(message.error.message)); else entry.resolve(message.result);
  };
  await send('Page.enable'); await send('Runtime.enable');
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1080,deviceScaleFactor:1,mobile:false});
  await send('Page.addScriptToEvaluateOnNewDocument',{source:`(()=>{
    const nativeFetch=window.fetch.bind(window);const now=new Date().toISOString();
    const order='77777777-7777-4777-8777-777777777777',listing='11111111-1111-4111-8111-111111111111',item='22222222-2222-4222-8222-222222222222',trade='33333333-3333-4333-8333-333333333333',user='55555555-5555-4555-8555-555555555555';
    const initial={reviews:[],cases:[],requests:[],balance:0,entries:[],vouchers:[]};
    if(!localStorage.getItem('reloop_access_token')){localStorage.setItem('reloop_access_token','smoke-token');localStorage.setItem('reloop_user',JSON.stringify({user_id:user,full_name:'Khách kiểm thử',roles:['BUYER']}));}
    window.fetch=async(input,options={})=>{
      const url=new URL(typeof input==='string'?input:input.url,location.href);if(!url.pathname.startsWith('/api/'))return nativeFetch(input,options);
      const path=url.pathname.slice(4);if(path.includes('/media/')||path.includes('/evidence/')||path.includes('/files/'))return nativeFetch('/images/editorial/phone.jpg');
      const state=JSON.parse(sessionStorage.getItem('community-smoke')||JSON.stringify(initial));const body=options.body instanceof FormData?Object.fromEntries([...options.body.entries()].map(([k,v])=>[k,v instanceof File?v.name:v])):options.body?JSON.parse(options.body):{};
      state.requests.push({path,body});let data=null,status=200,message='OK';const roles=JSON.parse(localStorage.getItem('reloop_user')||'{}').roles||['BUYER'];
      const page=rows=>({data:rows,current_page:1,last_page:1,total:rows.length,from:rows.length?1:null,to:rows.length,per_page:20});
      const approved=state.reviews.filter(r=>r.status==='APPROVED');const summary={total:approved.length,average:approved.length?approved.reduce((n,r)=>n+r.rating,0)/approved.length:0,positive_percent:approved.length?100:0,ratings:approved.length?[{rating:4,total:1}]:[],pending:state.reviews.filter(r=>r.status==='PENDING').length,submitted:state.reviews.length};
      if(path==='/auth/profile')data={user_id:user,full_name:roles.includes('ADMIN')?'Admin kiểm thử':'Khách kiểm thử',roles,email:'fixture@example.test'};
      else if(path==='/auth/logout')data=null;
      else if(path==='/buyer/cart')data={items:[]};
      else if(path==='/store/settings')data={store_name:'ReLoop',support_email:'',support_phone:'',drop_off_address:'',packing_instructions:''};
      else if(path==='/realtime/config')data={key:'isolated-fixture',host:'127.0.0.1',port:19335,tls:false};
      else if(path==='/broadcasting/auth')return new Response(JSON.stringify({auth:'fixture'}),{headers:{'Content-Type':'application/json'}});
      else if(path==='/buyer/reviews'){
        if(options.method==='POST'){const review={review_id:'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',listing_id:listing,order_item_id:item,order_id:order,rating:Number(body.rating),title:body.title,body:body.body,status:'PENDING',customer_name:'Khách kiểm thử',customer_email:'fixture@example.test',verified_purchase:true,product_name:'iPhone 13 kiểm thử',created_at:now,media:[{index:0,name:'Ảnh máy thực tế',mime:'image/jpeg',url:'/reviews/aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa/media/0'}]};state.reviews.push(review);data=review;}
        else data={reviews:state.reviews,eligible_items:state.reviews.length?[]:[{order_item_id:item,order_id:order,listing_id:listing,product_name:'iPhone 13 kiểm thử',unit_price:9000000}]};
      }
      else if(path==='/admin/reviews')data={page:page(state.reviews),summary};
      else if(path.startsWith('/admin/reviews/')&&path.endsWith('/moderate')){Object.assign(state.reviews[0],{status:body.status,moderation_note:body.note||null});data=state.reviews[0];}
      else if(path.startsWith('/admin/reviews/')&&path.endsWith('/reply')){state.reviews[0].official_reply=body.reply;state.reviews[0].replied_at=now;data=state.reviews[0];}
      else if(path.startsWith('/reviews/listing/'))data={page:page(approved),summary};
      else if(path.startsWith('/catalog/listings/'))data={listing_id:listing,title:'iPhone 13 kiểm thử',price:9000000,status:'ACTIVE',grade_code:'GRADE_A_PLUS',grade_label_vn:'99% Like New',image_url:'/images/editorial/phone.jpg',device_unit:{product_model:{model_name:'iPhone 13',brand:{name:'Apple'}}},device_passport_tab:{passport_code:'PASS-TEST',grade_badge:{criteria:'Đã kiểm tra'},checklist:[]}};
      else if(path==='/buyer/disputes/choices')data={orders:[{order_id:order,items:[{listing_id:listing,product_name:'iPhone 13 kiểm thử'}]}],trade_ins:[{request_id:trade,tracking_code:'RLT-SP-TEST',model_name:'iPhone 13 kiểm thử',status:'RETURNED'}]};
      else if(path==='/operations/inspectors')data=[{user_id:'66666666-6666-4666-8666-666666666666',full_name:'Kỹ thuật viên kiểm thử'}];
      else if(path==='/buyer/disputes'&&options.method==='POST'){
        const id='d0000000-0000-4000-8000-'+String(state.cases.length+1).padStart(12,'0');const record={dispute_id:id,case_code:'RLT-CASE-TEST-'+(state.cases.length+1),kind:body.kind,title:body.title,description:body.description,reason:body.reason,priority:'MEDIUM',status:'OPEN',device_value:9000000,customer_name:'Khách kiểm thử',product_name:'iPhone 13 kiểm thử',request_id:body.request_id||null,order_id:body.order_id||null,listing_id:body.listing_id||null,created_at:now,evidence:[{index:0,name:'Bằng chứng thiết bị',mime:'image/jpeg',url:'/disputes/'+id+'/evidence/0'}],inspection_evidence:[],messages:[{id:1,client_id:'initial',sender_id:user,sender_name:'Khách kiểm thử',sender_role:'BUYER',body:body.description,created_at:now,attachments:[]}],viewer_id:user,writable:true,channel:'dispute.'+id,participants:[],inspector:{full_name:'KTV kiểm thử'}};state.cases.push(record);data=record;
      }
      else if(['/buyer/disputes','/admin/disputes','/operations/disputes'].includes(path))data=page(state.cases);
      else if(path.startsWith('/disputes/')&&path.endsWith('/messages')&&options.method==='POST'){const row=state.cases.find(c=>c.dispute_id===path.split('/')[2]);const msg={id:row.messages.length+1,client_id:body.client_id,sender_id:user,sender_name:roles.includes('ADMIN')?'Admin kiểm thử':'Khách kiểm thử',sender_role:roles.includes('ADMIN')?'ADMIN':'BUYER',body:body.body,created_at:now,attachments:[]};row.messages.push(msg);data=msg;}
      else if(path.startsWith('/disputes/'))data=state.cases.find(c=>c.dispute_id===path.split('/')[2]);
      else if(path.startsWith('/admin/disputes/')){
        const row=state.cases.find(c=>c.dispute_id===path.split('/')[3]);
        if(path.endsWith('/review')){row.priority=body.priority;row.status='IN_REVIEW';}
        else if(path.endsWith('/resolve')){
          row.resolution_type=body.resolution;row.resolution_note=body.note;row.status=body.resolution==='REJECT'?'REJECTED':['RETURN_REFUND','REFUND_ONLY'].includes(body.resolution)?'IN_REVIEW':'RESOLVED';row.writable=row.status==='IN_REVIEW';
          if(body.resolution==='WALLET_CREDIT'){state.balance+=Number(body.amount);state.entries.push({entry_id:'ENTRY-'+state.entries.length,amount:Number(body.amount),balance_after:state.balance,type:'DISPUTE_COMPENSATION',note:body.note,case_code:row.case_code,created_at:now});}
          if(body.resolution==='VOUCHER'){const voucher={voucher_id:'VOUCHER-1',code:'RL-TEST-VOUCHER',amount:Number(body.amount),status:'ISSUED',expires_at:new Date(Date.now()+86400000*90).toISOString()};state.vouchers.push(voucher);row.voucher=voucher;}
          if(['RETURN_REFUND','REFUND_ONLY'].includes(body.resolution))row.order_return_id='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
          row.messages.push({id:row.messages.length+1,client_id:'resolution',sender_id:user,sender_name:'ReLoop',sender_role:'ADMIN',body:body.note,created_at:now,attachments:[]});
        }
        data=row;
      }
      else if(path==='/buyer/wallet')data={balance:state.balance,entries:state.entries,vouchers:state.vouchers};
      else if(path==='/buyer/wallet/redeem'){const voucher=state.vouchers.find(v=>v.code===body.code);voucher.status='REDEEMED';state.balance+=voucher.amount;state.entries.push({entry_id:'ENTRY-V',amount:voucher.amount,balance_after:state.balance,type:'VOUCHER_REDEEMED',note:'Quy đổi voucher',case_code:'RLT-CASE-TEST',created_at:now});data={balance_after:state.balance};}
      else{status=404;message='Unexpected community API '+path;}
      sessionStorage.setItem('community-smoke',JSON.stringify(state));return new Response(JSON.stringify({success:status<400,message,data,errors:null}),{status,headers:{'Content-Type':'application/json'}});
    };
  })();`});

  await navigate('/reviews');await waitFor('document.body.innerText.includes("Thiết bị có thể đánh giá")');await click('Viết đánh giá');await evaluate('document.querySelectorAll(".review-star-picker button")[3].click()');await fill('input[name=title]','Máy sử dụng đúng tình trạng mô tả');await fill('textarea[name=body]','Thiết bị nhận đúng hồ sơ, pin và màn hình sử dụng ổn định.');
  let doc=await send('DOM.getDocument');let field=await send('DOM.querySelector',{nodeId:doc.root.nodeId,selector:'input[type=file]'});await send('DOM.setFileInputFiles',{nodeId:field.nodeId,files:[evidencePath]});await click('Gửi đánh giá');await waitFor('document.body.innerText.includes("Đã gửi đánh giá")');
  assert.equal(await evaluate('JSON.parse(sessionStorage.getItem("community-smoke")).reviews[0].rating'),4);
  console.log('PASS verified-order review form, stars and media submission');

  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["ADMIN"]}))');await navigate('/admin/reviews');await waitFor('!!document.querySelector(".admin-table tbody tr")');await click('Kiểm duyệt / phản hồi');await click('Lưu kiểm duyệt');await waitFor('JSON.parse(sessionStorage.getItem("community-smoke")).reviews[0].status === "APPROVED"');await fill('textarea[name=reply]','Cảm ơn bạn đã chia sẻ trải nghiệm thực tế tại ReLoop.');await click('Lưu phản hồi cửa hàng');await waitFor('document.querySelector(".review-official-reply")?.textContent.includes("Cảm ơn")');
  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["BUYER"]}))');await navigate('/products/11111111-1111-4111-8111-111111111111');await waitFor('document.querySelector(".listing-reviews .review-card")?.textContent.includes("Cảm ơn")');assert(await evaluate('document.querySelector(".review-verified")?.textContent.includes("Đã mua hàng")'));
  console.log('PASS admin approval/reply and public verified review');

  async function createCase(kind,title){
    await navigate('/support/cases/new?kind='+kind);await waitFor('!!document.querySelector("select[name=target]")');await fill('select[name=target]',kind==='C2B'?'33333333-3333-4333-8333-333333333333':'77777777-7777-4777-8777-777777777777:11111111-1111-4111-8111-111111111111');await fill('input[name=title]',title);await fill('textarea[name=description]','Tôi cần ReLoop đối chiếu hồ sơ và xác nhận phương án hỗ trợ cho thiết bị.');await click('Gửi yêu cầu hỗ trợ');await waitFor('location.pathname.startsWith("/support/cases/d000")');return evaluate('location.pathname.split("/").pop()');
  }
  const firstCase=await createCase('C2B','Nhờ kiểm tra tiến trình chi trả thu mua');await waitFor('!!document.querySelector(".support-composer textarea")');await fill('.support-composer textarea','Nhờ kỹ thuật viên và ReLoop xác minh giúp tôi.');await click('Gửi');await waitFor('document.querySelector(".support-message-history")?.textContent.includes("xác minh giúp tôi")');
  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["ADMIN"]}))');await navigate('/admin/disputes/'+firstCase);await waitFor('!!document.querySelector("form[id^=resolution-] select")');assert.equal(await evaluate('!!document.querySelector("form[id^=resolution-] select option[value=RETURN_REFUND]")'),false);
  let screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-dispute-admin-fixture.png',Buffer.from(screenshot.data,'base64'));
  await fill('select[aria-label="Phương án xử lý khiếu nại"]','WALLET_CREDIT');await fill('input[name=amount]','500000');await fill('form[id^="resolution-"] textarea[name=note]','Đã xác minh hồ sơ và ghi nhận bồi thường theo kết quả xử lý.');await evaluate('document.querySelector("form[id^=resolution-] input[type=checkbox]").click()');await click('Xác nhận phương án xử lý');await waitFor('JSON.parse(sessionStorage.getItem("community-smoke")).balance === 500000');
  console.log('PASS C2B dispute, conversation and admin wallet resolution');

  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["BUYER"]}))');await navigate('/wallet');await waitFor('document.querySelector(".support-wallet-balance")?.textContent.includes("500.000")');
  const secondCase=await createCase('C2B','Yêu cầu kiểm tra và cấp voucher bồi thường');await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["ADMIN"]}))');await navigate('/admin/disputes/'+secondCase);await waitFor('!!document.querySelector("form[id^=resolution-] select")');await fill('select[aria-label="Phương án xử lý khiếu nại"]','VOUCHER');await fill('input[name=amount]','100000');await fill('form[id^="resolution-"] textarea[name=note]','Đã xác minh và cấp voucher riêng cho khách hàng trong hồ sơ.');await evaluate('document.querySelector("form[id^=resolution-] input[type=checkbox]").click()');await click('Xác nhận phương án xử lý');await waitFor('document.body.innerText.includes("RL-TEST-VOUCHER")');
  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["BUYER"]}))');await navigate('/wallet');await waitFor('document.body.innerText.includes("RL-TEST-VOUCHER")');await fill('input[aria-label="Mã voucher"]','RL-TEST-VOUCHER');await click('Quy đổi vào số dư');await waitFor('document.querySelector(".support-wallet-balance")?.textContent.includes("600.000")');
  console.log('PASS issued voucher, redemption and wallet history');

  const thirdCase=await createCase('B2C','Yêu cầu hoàn hàng qua hồ sơ khiếu nại');await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["ADMIN"]}))');await navigate('/admin/disputes/'+thirdCase);await waitFor('!!document.querySelector("form[id^=resolution-] select")');await fill('select[aria-label="Phương án xử lý khiếu nại"]','RETURN_REFUND');await fill('form[id^="resolution-"] textarea[name=note]','Đã duyệt gửi trả thiết bị và liên kết với quy trình hoàn hàng hiện có.');await evaluate('document.querySelector("form[id^=resolution-] input[type=checkbox]").click()');await click('Xác nhận phương án xử lý');await waitFor('[...document.querySelectorAll("a")].some(a=>a.getAttribute("href")==="/admin/returns/bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb")');
  assert.equal(await evaluate('document.querySelectorAll("form[id^=resolution-]").length'),0);
  console.log('PASS B2C dispute transitions into linked return workflow');

  await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await pause(200);assert(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'Dispute mobile overflow');
  screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-dispute-mobile.png',Buffer.from(screenshot.data,'base64'));
  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["BUYER"]}))');for(const path of ['/reviews','/wallet','/support/cases','/support/cases/new']){await navigate(path);await waitFor('!!document.querySelector("main h1") && !document.querySelector(".admin-loading")');assert(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'Mobile overflow '+path);}
  await send('Emulation.setDeviceMetricsOverride',{width:320,height:740,deviceScaleFactor:1,mobile:true});await navigate('/support/cases/'+firstCase);await waitFor('!!document.querySelector(".support-case-thread")');assert(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'320px dispute overflow');
  console.log('PASS customer/admin support layouts at 320px and 390px');
  assert.equal(exceptions.length,0,JSON.stringify(exceptions));console.log('PASS no uncaught community browser errors');
}finally{
  if(socket?.readyState===WebSocket.OPEN){try{await send('Browser.close');}catch{}socket.close();}browser.kill();
}

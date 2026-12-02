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
  await waitFor(`[...document.querySelectorAll('button,a')].some(e=>e.textContent.includes(${JSON.stringify(text)})&&!e.disabled)`);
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
  await send('Page.addScriptToEvaluateOnNewDocument', { source: `(() => {
    const ids = ['11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222'];
    const products = ids.map((id, index) => ({ listing_id: id, title: index ? 'Galaxy S23 test' : 'iPhone 13 test', price: index ? 7000000 : 9000000, status: 'ACTIVE', image_url: '/images/editorial/phone.jpg', grade_code: 'GRADE_A_PLUS', grade_label_vn: '99% Like New', device_unit: {product_model:{model_name:index?'Galaxy S23':'iPhone 13',brand:{name:index?'Samsung':'Apple'}}}, device_passport_tab: { passport_code:'PASS-TEST-'+index, grade_badge:{criteria:'Kiểm định đạt chuẩn'}, checklist:[{component_name:'Pin',status:'PASS',note:'Đã kiểm tra'}] } }));
    const nativeFetch = window.fetch.bind(window);
    window.fetch = async (input, options = {}) => {
      const url = new URL(typeof input === 'string' ? input : input.url, location.href);
      if (!url.pathname.startsWith('/api/')) return nativeFetch(input, options);
      const state = JSON.parse(sessionStorage.getItem('smoke-state') || '{"cart":[],"orders":[],"requests":[]}');
      const body = options.body instanceof FormData ? Object.fromEntries([...options.body.entries()].map(([key,value])=>[key,value instanceof File?value.name:value])) : options.body ? JSON.parse(options.body) : {};
      const path = url.pathname.slice(4);
      state.requests.push({ path, body });
      let data = null, status = 200, message = 'OK';
      const protectedPath = !path.startsWith('/catalog/') && !path.startsWith('/auth/');
      const token = new Headers(options.headers).get('Authorization');
      if (protectedPath && token !== 'Bearer smoke-token') { status=401; message='Vui lòng đăng nhập.'; }
      else if (path === '/catalog/listings') data = state.empty ? [] : products;
      else if (path.startsWith('/catalog/listings/')) { data=products.find(p=>p.listing_id===path.split('/').pop()); if(!data) status=404; }
      else if ((path === '/auth/login' || path === '/auth/register')) data={access_token:'smoke-token',user:{full_name:'Smoke buyer',email:'smoke@example.invalid',roles:['BUYER']}};
      else if (path.startsWith('/reviews/listing/')) data={page:{data:[],current_page:1,last_page:1,total:0,from:null,to:null},summary:{total:0,average:0,positive_percent:0,ratings:[]}};
      else if (path === '/auth/profile') data={user_id:'55555555-5555-4555-8555-555555555555',full_name:'Smoke user',email:'smoke@example.invalid',roles:JSON.parse(localStorage.getItem('reloop_user')||'{}').roles||['BUYER']};
      else if (path === '/auth/logout') data=null;
      else if (path === '/checkout/options') data={shipping:[{code:'STANDARD',name:'Tiêu chuẩn',fee:0,estimate:'2–5 ngày'}],payment_methods:[{code:'COD',name:'Thanh toán khi nhận hàng',description:'COD'}]};
      else if (path.startsWith('/buyer/orders/')) data=state.orders.find(order=>order.order_id===path.split('/')[3]);
      else if(path === '/buyer/checkout/benefits'){const subtotal=products.filter(p=>(body.listing_ids||[]).includes(p.listing_id)).reduce((sum,p)=>sum+p.price,0);data={subtotal,shipping_fee:0,shipping_discount:0,wallet_balance:0,wallet_applied:0,total_amount:subtotal,minimum_order:0,selected_code:'',selected_error:null,recommended_code:null,vouchers:[]};}
      else if (path === '/buyer/cart') data={items:state.cart.map(id=>({item_id:id,listing_id:id,listing:products.find(p=>p.listing_id===id)}))};
      else if (path === '/buyer/cart/add') { if(!ids.includes(body.listing_id)) {status=422;message='Sai mã sản phẩm';} else if(!state.cart.includes(body.listing_id)) state.cart.push(body.listing_id); }
      else if (path === '/buyer/cart/remove') state.cart=state.cart.filter(id=>id!==body.listing_id);
      else if (path === '/buyer/checkout') {
        if(state.failOrder) { status=409;message='Thiết bị đã được người khác đặt mua.'; }
        else { const chosen=products.filter(p=>body.listing_ids.includes(p.listing_id)); data={order_id:'ORDER-SMOKE-001',created_at:new Date().toISOString(),status:'PENDING_PAYMENT',total_amount:chosen.reduce((sum,p)=>sum+p.price,0),items:chosen.map(p=>({listing_id:p.listing_id,product_name:p.title,unit_price:p.price}))}; state.orders.push(data); state.cart=state.cart.filter(id=>!body.listing_ids.includes(id)); }
      } else if (path === '/buyer/orders') data=state.orders;
      else if(path==='/catalog/models') data=[{model_id:17,model_name:'iPhone 13 test'}];
      else if(path==='/v1/trade-in/estimate') data={preliminary_price:5000000,quote_expires_at:new Date(Date.now()+172800000).toISOString()};
      else if(path==='/v1/trade-in/submit') { data={...body,request_id:'33333333-3333-4333-8333-333333333333',status:'SUBMITTED',logistics_status:'PICKUP_SCHEDULED',preliminary_price:5000000,created_at:new Date().toISOString(),product_model:{model_name:'iPhone 13 test'},tracking_code:'RLT-SP-TEST',tracking_timeline:[{title:'Đã tiếp nhận yêu cầu',description:'Chờ xác nhận giao nhận',event_time:new Date().toISOString()}]};state.tradeRequest=data; }
      else if(path==='/v1/trade-in') data=state.tradeRequest?[state.tradeRequest]:[];
      else if(path.startsWith('/v1/trade-in/')&&path.endsWith('/respond')) { state.tradeRequest.status=body.decision==='REJECT'?'REJECTED':'ACCEPTED';state.tradeRequest.final_offer.status=body.decision==='REJECT'?'REJECTED':'ACCEPTED';if(body.decision==='REJECT'){state.tradeRequest.logistics_status='RETURN_PENDING';state.tradeRequest.reverse_shipment={tracking_code:'RLT-REV-TEST',status:'RETURN_PENDING',return_address:body.return_address,recipient_name:body.return_contact_name,recipient_phone:body.return_contact_phone,rejection_reason:body.rejection_reason};}data={decision:body.decision}; }
      else if(path.startsWith('/v1/trade-in/')) data=state.tradeRequest;
      else if(path==='/buyer/returns') {
        if(options.method==='POST'){state.returnCase={return_id:'44444444-4444-4444-8444-444444444444',order_id:body.order_id,listing_id:body.listing_id,reason:body.reason,description:body.description,requested_resolution:body.requested_resolution,status:'REQUESTED',refund_amount:9000000,product_name:'iPhone 13 test',created_at:new Date().toISOString(),evidence:[{index:0,name:body['evidence_files[]']||'condition.png',mime:'image/png'}],timeline:[{event_id:'1',status:'REQUESTED',note:'Đã tiếp nhận yêu cầu',created_at:new Date().toISOString()}]};data=state.returnCase;} else data=state.returnCase?[state.returnCase]:[];
      }
      else if(path.startsWith('/return-shipping/')) data={connection:{mode:'demo'},editable:true,shipments:[],version:0,fee_policy:'Mô phỏng UI'};
      else if(path.startsWith('/refunds/')) data={refund:null,message:'Tiền hoàn được kiểm tra bằng test:after-sales với API thật.'};
      else if(path==='/admin/returns') data=state.returnCase?[state.returnCase]:[];
      else if(path.startsWith('/returns/')) data=state.returnCase;
      else if(path.startsWith('/admin/returns/')&&path.endsWith('/review')) {state.returnCase.status=body.decision==='APPROVE_RETURN'?'APPROVED':body.decision==='REFUND_ONLY'?'REFUND_PENDING':'REJECTED';state.returnCase.approved_resolution=body.decision==='APPROVE_RETURN'?'RETURN_REFUND':'REFUND_ONLY';state.returnCase.review_note=body.note;state.returnCase.timeline.push({event_id:String(state.returnCase.timeline.length+1),status:state.returnCase.status,note:body.note,created_at:new Date().toISOString()});data=state.returnCase;}
      else if(path.startsWith('/buyer/returns/')&&path.endsWith('/shipment')){Object.assign(state.returnCase,body,{status:'AWAITING_SHIPMENT',tracking_code:'RLT-RTN-TEST'});state.returnCase.timeline.push({event_id:'3',status:'AWAITING_SHIPMENT',note:'Chờ bàn giao hàng',created_at:new Date().toISOString()});data=state.returnCase;}
      else if(path.startsWith('/admin/returns/')&&path.endsWith('/inspection')){state.returnCase.inspection=body;state.returnCase.status='REFUND_PENDING';data=state.returnCase;}
      else if(path.startsWith('/admin/returns/')&&path.endsWith('/status')){state.returnCase.status=body.status;if(body.refund_reference)state.returnCase.refund_reference=body.refund_reference;state.returnCase.timeline.push({event_id:String(state.returnCase.timeline.length+1),status:body.status,note:body.note,created_at:new Date().toISOString()});data=state.returnCase;}
      else {status=404;message='Unexpected API request: '+path;}
      sessionStorage.setItem('smoke-state',JSON.stringify(state));
      return new Response(JSON.stringify({success:status<400,message,data,errors:null}),{status,headers:{'Content-Type':'application/json'}});
    };
  })();` });

  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await navigate('/cart');
  await waitFor('location.pathname === "/login" && !!document.querySelector("form")');
  // Submit the rendered React form after hydration.
  await pause(600);
  await fill('#email','buyer@reloop.vn');await fill('#password','12345678');
  await evaluate('document.querySelector("form").requestSubmit()');
  await waitFor('location.pathname === "/cart" && document.body.innerText.includes("Giỏ hàng của bạn đang trống")');
  console.log('PASS guest redirect and login return path');

  await navigate('/');await waitFor('!!document.querySelector(".store-account summary") && document.querySelectorAll(".retail-product").length === 2');
  await evaluate('document.fonts.ready');assert(await evaluate('document.fonts.check(\'400 16px "Be Vietnam Pro"\')'),'Vietnamese font did not load');
  const contrast=await evaluate(`(()=>{const luminance=rgb=>rgb.slice(0,3).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);return ['.store-hero-description','.store-kicker','.retail-product-model','.store-hero .btn-primary'].map(selector=>{const e=document.querySelector(selector);let p=e;let bg;while(p){bg=getComputedStyle(p).backgroundColor.match(/[\\d.]+/g).map(Number);if(bg.length===3||bg[3]===1)break;p=p.parentElement;}const fg=getComputedStyle(e).color.match(/[\\d.]+/g).map(Number);const a=luminance(fg),b=luminance(bg||[255,255,255]);return {selector,ratio:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};});})()`);
  for(const item of contrast)assert(item.ratio>=4.5,`Low text contrast ${item.selector}: ${item.ratio}`);
  await evaluate('document.querySelector(".store-account summary").click()');await waitFor('document.querySelector(".store-account")?.open');
  assert(await evaluate(`(()=>{const links=[...document.querySelectorAll('.store-account-menu a')];return links.every(link=>{const r=link.getBoundingClientRect();return link.contains(document.elementFromPoint(r.left+r.width/2,r.top+r.height/2));});})()`),'Account menu is covered by the navigation');
  let menuShot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-account-menu.png',Buffer.from(menuShot.data,'base64'));
  await evaluate('document.querySelector(".store-account summary").dispatchEvent(new KeyboardEvent("keydown",{key:"Escape",code:"Escape",bubbles:true}))');
  await waitFor('!document.querySelector(".store-account").open && document.activeElement===document.querySelector(".store-account summary")','Escape closes menu and restores focus');
  await evaluate('document.querySelector(".store-account summary").click();document.querySelector(".store-departments summary").click()');await waitFor('document.querySelector(".store-departments").open && !document.querySelector(".store-account").open');
  await evaluate('document.body.dispatchEvent(new PointerEvent("pointerdown",{bubbles:true}))');
  await waitFor('!document.querySelector("header details[open]")','Outside click closes header menus');
  console.log('PASS Vietnamese font, 4.5:1 body/caption contrast, menu stacking, Escape and outside-click behavior');

  for(const width of [768,1024]){await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});await pause(150);assert(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'Tablet header/body overflow '+width);}
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});


  await navigate('/products/11111111-1111-4111-8111-111111111111');
  await waitFor('document.querySelector("h1")?.textContent === "iPhone 13 test"');
  await click('Thêm vào giỏ');
  await waitFor('document.body.innerText.includes("Đã thêm vào giỏ")');
  await navigate('/');
  await waitFor('document.querySelectorAll("article button").length === 2');
  await evaluate('document.querySelectorAll("article button")[1].click()');
  await waitFor('JSON.parse(sessionStorage.getItem("smoke-state")).cart.length === 2');
  await navigate('/cart');
  await waitFor('document.querySelectorAll("article input").length === 2');
  await evaluate('document.querySelectorAll("article input")[1].click()');
  await click('Tiến hành đặt hàng');
  await waitFor('location.pathname === "/checkout" && !![...document.querySelectorAll("button")].find(e=>e.textContent.includes("Kiểm tra đơn hàng"))');
  assert.equal(await evaluate('new URLSearchParams(location.search).get("items")'), '11111111-1111-4111-8111-111111111111');
  console.log('PASS product detail, add to cart, selected checkout');

  await evaluate('(() => {const state=JSON.parse(sessionStorage.getItem("smoke-state"));state.failOrder=true;sessionStorage.setItem("smoke-state",JSON.stringify(state));})()');
  await fillLabel('Họ tên người nhận','Người mua kiểm thử'); await fillLabel('Số điện thoại','0901234567'); await fillLabel('Email nhận thông báo','buyer@example.invalid'); await fillLabel('Tỉnh / Thành phố','Hà Nội'); await fillLabel('Phường / Xã','Ba Đình'); await fillLabel('Số nhà, tên đường, tòa nhà','12 Đường kiểm thử'); await click('Kiểm tra đơn hàng');
  await waitFor('document.body.innerText.includes("Kiểm tra trước khi đặt hàng")');
  await click('Xác nhận đặt hàng');
  await waitFor('document.querySelector("[role=alert]")?.textContent.includes("Thiết bị đã")');
  assert.equal(await evaluate('JSON.parse(sessionStorage.getItem("smoke-state")).orders.length'),0);
  await evaluate('(() => {const state=JSON.parse(sessionStorage.getItem("smoke-state"));state.failOrder=false;sessionStorage.setItem("smoke-state",JSON.stringify(state));})()');
  await click('Kiểm tra đơn hàng');
  await click('Xác nhận đặt hàng');
  await waitFor('document.body.innerText.includes("ORDER-SMOKE-001")');
  assert.equal(await evaluate('JSON.parse(sessionStorage.getItem("smoke-state")).orders[0].total_amount'),9000000);
  console.log('PASS failed checkout stays on form; success uses API order and total');

  await navigate('/orders');
  await waitFor('document.querySelector("article")?.textContent.includes("ORDER-SMOKE-001")');
  assert(!await evaluate('document.querySelector("article").textContent.includes("Galaxy S23 test")'));
  await navigate('/cart');
  await waitFor('document.querySelectorAll("article input[type=checkbox]").length === 1');
  await evaluate('document.querySelector("article button").click()');
  await waitFor('document.body.innerText.includes("Giỏ hàng của bạn đang trống")');
  console.log('PASS order history and persisted cart removal');

  await evaluate('localStorage.setItem("reloop_access_token","expired-token")');
  await navigate('/cart');
  await waitFor('!!document.querySelector("[role=alert] a")');
  assert.equal(await evaluate('localStorage.getItem("reloop_access_token")'),null);
  await evaluate('(() => {const state=JSON.parse(sessionStorage.getItem("smoke-state"));state.empty=true;sessionStorage.setItem("smoke-state",JSON.stringify(state));})()');
  await navigate('/shop');
  await waitFor('document.body.innerText.includes("Chưa có sản phẩm đang bán")');
  assert.equal(await evaluate('document.querySelectorAll("article").length'),0);
  console.log('PASS expired session and empty catalog');
  await navigate('/register?next=%2Fcart');
  await waitFor('!!document.querySelector("#confirmation")');
  await fill('#full_name','Người mua mới');await fill('#email','new-buyer@example.test');await fill('#password','secure-pass-123');await fill('#confirmation','different-pass');
  await click('Tạo tài khoản');await waitFor('document.querySelector("[role=alert]")?.textContent.includes("chưa khớp")');
  await fill('#confirmation','secure-pass-123');await click('Tạo tài khoản');
  await waitFor('location.pathname === "/cart" && document.body.innerText.includes("Giỏ hàng của bạn đang trống")');
  assert.equal(await evaluate('localStorage.getItem("reloop_access_token")'),'smoke-token');
  console.log('PASS registration validation, session and return path');

  await navigate('/trade-in');await waitFor('document.querySelector("select")?.value === "17"');
  await click('Tiếp tục: Nhập thông tin');await fillLabel('Họ và tên','Người gửi máy');await fillLabel('Số điện thoại','0901234567');await click('Xem báo giá sơ bộ');
  await waitFor('document.body.innerText.includes("5.000.000")');await click('Chọn cách gửi máy');await fillLabel('Địa chỉ lấy máy','10 Nguyễn Trãi, Hà Nội');await click('Tạo yêu cầu thu mua');
  await waitFor('location.pathname.includes("/trade-in/requests/3333") && document.body.innerText.includes("RLT-SP-TEST")');
  await evaluate('(() => {const state=JSON.parse(sessionStorage.getItem("smoke-state"));state.tradeRequest.final_offer={valuation_id:"77777777-7777-4777-8777-777777777777",revision_number:1,created_at:new Date().toISOString(),final_price:4800000,status:"PENDING",expired_at:new Date(Date.now()+172800000).toISOString()};state.tradeRequest.logistics_status="FINAL_QUOTE_PENDING";sessionStorage.setItem("smoke-state",JSON.stringify(state));})()');
  await navigate('/trade-in/requests/33333333-3333-4333-8333-333333333333');await waitFor('document.body.innerText.includes("4.800.000")');await click('Từ chối & nhận lại máy');await fillLabel('Địa chỉ nhận lại thiết bị','20 Nguyễn Huệ, TP.HCM');await click('Xác nhận nhận lại máy');
  await waitFor('document.body.innerText.includes("RLT-REV-TEST")');assert(await evaluate('document.body.innerText.includes("20 Nguyễn Huệ, TP.HCM")'));
  console.log('PASS trade-in estimate, submission, final offer rejection and reverse shipment');

  await evaluate('(() => {const state=JSON.parse(sessionStorage.getItem("smoke-state"));state.orders[0].status="PAID";state.orders[0].fulfillment={status:"DELIVERED"};state.orders[0].return_policy={can_return:true,can_report_missing:false,request_days:15,ship_days:6};sessionStorage.setItem("smoke-state",JSON.stringify(state));})()');
  await navigate('/returns/new?order=ORDER-SMOKE-001');await waitFor('!!document.querySelector("input[type=file]")');
  await fillLabel('Mô tả chi tiết','Màn hình bị hư hỏng khi mở kiện, đã giữ lại đầy đủ phụ kiện.');
  const doc=await send('DOM.getDocument');const input=await send('DOM.querySelector',{nodeId:doc.root.nodeId,selector:'input[type=file]'});await send('DOM.setFileInputFiles',{nodeId:input.nodeId,files:[evidencePath]});
  await waitFor('document.body.innerText.includes("condition.png")');await click('Gửi yêu cầu hỗ trợ');await waitFor('location.pathname.includes("/returns/4444") && document.body.innerText.includes("Đang xét duyệt")');
  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["ADMIN"]}))');await navigate('/admin/returns/44444444-4444-4444-8444-444444444444');await waitFor('document.body.innerText.includes("Xét duyệt yêu cầu")');
  await fillLabel('Phản hồi và hướng dẫn','Đã duyệt bằng chứng. Bộ phận vận hành xác nhận địa chỉ nhận trước khi gửi.');await click('Lưu kết quả xét duyệt');await waitFor('document.body.innerText.includes("Được chấp nhận gửi trả")');
  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["BUYER"]}))');await navigate('/returns/44444444-4444-4444-8444-444444444444');await waitFor('document.body.innerText.includes("Tôi muốn tự gửi")');
  await evaluate('[...document.querySelectorAll("summary")].find(e=>e.textContent.includes("Tôi muốn tự gửi")).click()');
  await fillLabel('Người bàn giao','Người mua');await fillLabel('Số điện thoại','0901234567');await fillLabel('Hãng vận chuyển','Hãng thử nghiệm');await fillLabel('Mã vận đơn đã được cấp','RMA-TEST-001');await click('Ghi nhận kiện tự gửi');await waitFor('document.body.innerText.includes("RMA-TEST-001")');
  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["ADMIN"]}))');await navigate('/admin/returns/44444444-4444-4444-8444-444444444444');
  for(const text of ['Xác nhận hãng đã lấy kiện tự gửi','Xác nhận kho đã nhận kiện']){await waitFor('!!document.querySelector("textarea")');await fillLabel('Biên nhận, niêm phong và tình trạng kiện','Đã xác minh tình trạng giao nhận thực tế.');await evaluate('document.querySelector("textarea").closest("form").querySelector("input[type=checkbox]").click()');await click(text);}
  await waitFor('document.body.innerText.includes("Kiểm tra thiết bị hoàn trả")');await fillLabel('Serial / IMEI trên máy nhận lại','SERIAL-TEST-001');await fillLabel('Phụ kiện nhận lại','Đầy đủ phụ kiện');await fillLabel('Tình trạng đối chiếu hồ sơ bán','Đã đối chiếu đúng thiết bị');await fillLabel('Ghi chú kết luận','Máy đúng tình trạng, chấp nhận hoàn tiền.');await evaluate('document.querySelector("input[name=serial_reference]").closest("form").querySelector("input[type=checkbox]").click()');await click('Lưu biên bản kiểm tra');await waitFor('document.body.innerText.includes("Đang xử lý hoàn tiền")');
  console.log('PASS return evidence, review, tracked self-shipment and serial inspection UI; bank refund verified separately by test:after-sales');


  await evaluate('(() => {const state=JSON.parse(sessionStorage.getItem("smoke-state"));state.empty=false;sessionStorage.setItem("smoke-state",JSON.stringify(state));localStorage.removeItem("reloop_access_token");localStorage.removeItem("reloop_user");})()');
  await navigate('/shop');await waitFor('document.querySelectorAll("article button").length === 2');
  await fill('select[aria-label="Sắp xếp sản phẩm"]','price-asc');
  await waitFor('document.querySelector("article h3")?.textContent === "Galaxy S23 test"');
  await fill('select[aria-label="Lọc mức giá"]','under5');await waitFor('document.querySelectorAll("article").length === 0');
  await fill('select[aria-label="Lọc mức giá"]','all');await waitFor('document.querySelectorAll("article").length === 2');
  await fill('select[aria-label="Lọc thương hiệu"]','Apple');await waitFor('document.querySelectorAll("article").length === 1');
  await fill('select[aria-label="Lọc thương hiệu"]','all');await waitFor('document.querySelectorAll("article").length === 2');
  await evaluate('document.querySelector(".store-departments summary").click()');await waitFor('document.querySelector(".store-departments").open');
  await evaluate('document.getElementById("shop-tab-phone").click()');await click('Tất cả điện thoại');await waitFor('location.search.includes("category=phone")');
  assert.equal(await evaluate('document.querySelector(".store-departments").open'),false);
  await navigate('/?q=iPhone');await waitFor('document.querySelectorAll("article").length === 1');
  await navigate('/');await waitFor('document.querySelectorAll("article button").length === 2');
  console.log('PASS retail sorting, price/brand filters, departments and search');
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await waitFor('document.querySelector(".store-hero-photo img")?.naturalWidth > 0');
  let screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-desktop.png',Buffer.from(screenshot.data,'base64'));
  await navigate('/shop');await waitFor('document.querySelectorAll(".retail-product").length===2');await evaluate('document.querySelector("#featured-products").scrollIntoView()');await pause(200);
  screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-catalog.png',Buffer.from(screenshot.data,'base64'));
  await navigate('/products/11111111-1111-4111-8111-111111111111');await waitFor('document.querySelector("main h1")?.textContent === "iPhone 13 test"');
  await waitFor('document.querySelector(".product-detail-gallery img")?.naturalWidth > 0');
  screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-product.png',Buffer.from(screenshot.data,'base64'));
  await evaluate('document.querySelector(".product-detail-gallery img").dispatchEvent(new Event("error"))');
  await waitFor('!!document.querySelector(".product-photo-placeholder")');
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
  await pause(200);assert(await evaluate('document.documentElement.scrollWidth <= innerWidth'),'Mobile product layout overflows');
  await navigate('/');await waitFor('document.querySelector(".store-hero-photo img")?.naturalWidth > 0');
  await pause(300);assert(await evaluate('document.documentElement.scrollWidth <= innerWidth'),'Mobile layout overflows');
  screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-mobile.png',Buffer.from(screenshot.data,'base64'));
  await navigate('/shop');await waitFor('document.querySelectorAll(".retail-product").length===2');await evaluate('document.querySelector(".store-catalog-mobile-filter summary").click()');
  await fill('.store-catalog-mobile-filter select[aria-label="Lọc thương hiệu"]','Apple');await waitFor('document.querySelectorAll("article").length === 1');
  await send('Emulation.setDeviceMetricsOverride',{width:320,height:740,deviceScaleFactor:1,mobile:true});await pause(200);
  assert(await evaluate('document.documentElement.scrollWidth <= innerWidth'),'Small mobile layout overflows');
  await evaluate('localStorage.setItem("reloop_access_token","smoke-token");localStorage.setItem("reloop_user",JSON.stringify({roles:["BUYER"]}));window.dispatchEvent(new Event("reloop:auth"));scrollTo(0,0)');
  await waitFor('!!document.querySelector(".store-account summary")');
  await evaluate('document.querySelector(".store-account summary").click()');await waitFor('document.querySelector(".store-account").open');
  assert(await evaluate('(()=>{const r=document.querySelector(".store-account-menu").getBoundingClientRect();return r.left>=0&&r.right<=innerWidth;})()'),'Mobile account menu leaves viewport');
  console.log('PASS product image fallback, desktop/mobile layouts (320px and 390px), mobile filters; screenshots saved');
  assert.equal(exceptions.length,0,JSON.stringify(exceptions));
  console.log('PASS no uncaught browser exceptions');
} finally {
  if (socket?.readyState === WebSocket.OPEN) {
    try { await send('Browser.close'); } catch {}
    socket.close();
  }
  browser.kill();
}
